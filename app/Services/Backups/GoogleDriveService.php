<?php

namespace App\Services\Backups;

use App\Models\DriveAccount;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class GoogleDriveService
{
    protected const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    protected const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    protected const DRIVE_API = 'https://www.googleapis.com/drive/v3';
    protected const DRIVE_UPLOAD_API = 'https://www.googleapis.com/upload/drive/v3/files';

    /**
     * Build the Google OAuth 2.0 authorization URL for any Google account.
     */
    public function getAuthorizationUrl(DriveAccount $account, string $redirectUri, string $state): string
    {
        $params = [
            'client_id' => trim((string) $account->client_id),
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/drive https://www.googleapis.com/auth/userinfo.email',
            'access_type' => 'offline',
            'prompt' => 'consent select_account',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ];

        return self::AUTH_URL . '?' . http_build_query($params);
    }

    /**
     * Exchange OAuth authorization code for access + refresh tokens and persist them.
     *
     * @return array{google_email: ?string, has_refresh_token: bool}
     */
    public function exchangeCodeForTokens(DriveAccount $account, string $code, string $redirectUri): array
    {
        $response = Http::asForm()
            ->timeout(30)
            ->post(self::TOKEN_URL, [
                'code' => $code,
                'client_id' => trim((string) $account->client_id),
                'client_secret' => trim((string) $account->client_secret),
                'redirect_uri' => $redirectUri,
                'grant_type' => 'authorization_code',
            ]);

        if ($response->failed()) {
            $body = $response->json();
            $errDesc = $body['error_description'] ?? $body['error'] ?? $response->body();
            throw new RuntimeException("Error de Google OAuth al intercambiar el código: {$errDesc}");
        }

        $data = $response->json();
        $accessToken = $data['access_token'] ?? null;
        $refreshToken = $data['refresh_token'] ?? $account->refresh_token;
        $expiresIn = (int) ($data['expires_in'] ?? 3500);

        if (!$accessToken) {
            throw new RuntimeException('Google no devolvió un access_token válido.');
        }

        if (!$refreshToken) {
            throw new RuntimeException(
                'Google no devolvió un refresh_token. Revoque el acceso de la app en myaccount.google.com/permissions y vuelva a autorizar.'
            );
        }

        $account->access_token = $accessToken;
        $account->refresh_token = $refreshToken;
        $account->token_expires_at = now()->addSeconds(max(60, $expiresIn - 120));

        // Detect connected Google email
        $email = $this->fetchAccountEmail($accessToken);
        if ($email) {
            $account->google_email = $email;
        }

        $account->status = 'activo';
        $account->last_tested_at = now();
        $account->last_test_status = 'ok';
        $account->last_test_message = $email
            ? "Cuenta autorizada correctamente ({$email})."
            : 'Cuenta autorizada correctamente mediante OAuth 2.0.';
        $account->save();

        return [
            'google_email' => $email,
            'has_refresh_token' => filled($account->refresh_token),
        ];
    }

    /**
     * Get a valid access token, automatically refreshing via refresh_token when needed.
     */
    public function getValidAccessToken(DriveAccount $account, bool $forceRefresh = false): string
    {
        if (
            !$forceRefresh
            && filled($account->access_token)
            && $account->token_expires_at
            && $account->token_expires_at->isFuture()
        ) {
            return (string) $account->access_token;
        }

        if (!filled($account->refresh_token)) {
            throw new RuntimeException(
                "La cuenta de Google Drive «{$account->name}» aún no ha sido autorizada (falta Refresh Token). Haga clic en «Conectar con Google»."
            );
        }

        $response = Http::asForm()
            ->timeout(30)
            ->post(self::TOKEN_URL, [
                'client_id' => trim((string) $account->client_id),
                'client_secret' => trim((string) $account->client_secret),
                'refresh_token' => trim((string) $account->refresh_token),
                'grant_type' => 'refresh_token',
            ]);

        if ($response->failed()) {
            $body = $response->json();
            $errCode = $body['error'] ?? '';
            $errDesc = $body['error_description'] ?? $response->body();

            $hint = match ($errCode) {
                'invalid_grant' => 'El token de acceso fue revocado o expiró (si la app en Google Cloud está en modo "Testing", los tokens expiran cada 7 días). Vuelva a conectar la cuenta.',
                'invalid_client' => 'Client ID o Client Secret inválidos. Revise sus credenciales OAuth en Google Cloud Console.',
                default => "Error al renovar token de Google Drive: {$errDesc}",
            };

            throw new RuntimeException($hint);
        }

        $data = $response->json();
        $accessToken = $data['access_token'] ?? null;
        if (!$accessToken) {
            throw new RuntimeException('No se pudo obtener un access_token al refrescar la sesión de Google Drive.');
        }

        $expiresIn = (int) ($data['expires_in'] ?? 3500);
        $account->access_token = $accessToken;
        $account->token_expires_at = now()->addSeconds(max(60, $expiresIn - 120));
        $account->save();

        return $accessToken;
    }

    /**
     * Test Google Drive authentication, storage quota, and optional target folder accessibility.
     *
     * @return array<string, mixed>
     */
    public function testConnection(DriveAccount $account, ?string $folderId = null): array
    {
        $steps = [];

        try {
            $accessToken = $this->getValidAccessToken($account, true);
            $steps[] = [
                'step' => 1,
                'title' => 'Autenticación OAuth 2.0 de Google',
                'status' => 'ok',
                'message' => 'Token de acceso renovado correctamente.',
                'details' => null,
                'suggestion' => null,
            ];
        } catch (Throwable $e) {
            $steps[] = [
                'step' => 1,
                'title' => 'Autenticación OAuth 2.0 de Google',
                'status' => 'error',
                'message' => 'Falló la autenticación con Google Drive.',
                'details' => $e->getMessage(),
                'suggestion' => 'Verifique el Client ID, Client Secret y vuelva a pulsar «Conectar con Google» para generar un nuevo token.',
            ];

            $account->update([
                'status' => 'error',
                'last_tested_at' => now(),
                'last_test_status' => 'error',
                'last_test_message' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'summary' => 'No se pudo autenticar con la cuenta de Google Drive.',
                'steps' => $steps,
            ];
        }

        // Step 2: Check Drive About (email & quota)
        $aboutResponse = Http::withToken($accessToken)
            ->timeout(20)
            ->get(self::DRIVE_API . '/about', [
                'fields' => 'user(displayName,emailAddress),storageQuota(limit,usage)',
            ]);

        if ($aboutResponse->failed()) {
            $errMsg = $this->extractGoogleApiError($aboutResponse->json(), $aboutResponse->body());
            $steps[] = [
                'step' => 2,
                'title' => 'Acceso a Google Drive API',
                'status' => 'error',
                'message' => 'Google Drive API rechazó la consulta.',
                'details' => $errMsg,
                'suggestion' => 'Asegúrese de tener habilitada la "Google Drive API" en su proyecto de Google Cloud Console.',
            ];

            $account->update([
                'status' => 'error',
                'last_tested_at' => now(),
                'last_test_status' => 'error',
                'last_test_message' => $errMsg,
            ]);

            return [
                'success' => false,
                'summary' => 'Error al comunicarse con Google Drive API.',
                'steps' => $steps,
            ];
        }

        $about = $aboutResponse->json();
        $email = $about['user']['emailAddress'] ?? $account->google_email;
        $usage = (int) ($about['storageQuota']['usage'] ?? 0);
        $limit = (int) ($about['storageQuota']['limit'] ?? 0);
        $quotaStr = $limit > 0
            ? sprintf('%s usados de %s', $this->formatBytes($usage), $this->formatBytes($limit))
            : sprintf('%s usados (almacenamiento ilimitado)', $this->formatBytes($usage));

        $steps[] = [
            'step' => 2,
            'title' => 'Acceso a Google Drive API',
            'status' => 'ok',
            'message' => "Conectado a la cuenta {$email}.",
            'details' => "Cuota de almacenamiento: {$quotaStr}",
            'suggestion' => null,
        ];

        // Step 3: Validate folder ID, URL, or path (e.g. BackupsServidor/inversiones_kombi)
        $targetFolderInput = trim((string) ($folderId ?: $account->default_folder_id));
        $folderName = null;
        $resolvedFolderId = null;

        if ($targetFolderInput !== '') {
            $folderCheck = $this->resolveFolderTarget($accessToken, $targetFolderInput, false);
            if (!$folderCheck['ok']) {
                $steps[] = [
                    'step' => 3,
                    'title' => 'Carpeta destino en Google Drive',
                    'status' => 'error',
                    'message' => $folderCheck['message'],
                    'details' => $folderCheck['details'],
                    'suggestion' => $folderCheck['suggestion'],
                ];

                $account->update([
                    'google_email' => $email,
                    'status' => 'error',
                    'last_tested_at' => now(),
                    'last_test_status' => 'error',
                    'last_test_message' => $folderCheck['message'],
                ]);

                return [
                    'success' => false,
                    'summary' => $folderCheck['message'],
                    'steps' => $steps,
                ];
            }

            $folderName = $folderCheck['name'];
            $resolvedFolderId = $folderCheck['id'];
            $steps[] = [
                'step' => 3,
                'title' => 'Carpeta destino en Google Drive',
                'status' => 'ok',
                'message' => "Carpeta verificada: «{$folderName}».",
                'details' => "ID resuelto: {$resolvedFolderId}",
                'suggestion' => null,
            ];
        } else {
            $steps[] = [
                'step' => 3,
                'title' => 'Carpeta destino en Google Drive',
                'status' => 'ok',
                'message' => 'Se utilizará la raíz de Mi Unidad (puede asignar una carpeta específica por proyecto).',
                'details' => null,
                'suggestion' => null,
            ];
        }

        $updateData = [
            'google_email' => $email,
            'status' => 'activo',
            'last_tested_at' => now(),
            'last_test_status' => 'ok',
            'last_test_message' => "Conexión verificada ({$email}). {$quotaStr}",
        ];
        if (!$folderId && $folderName) {
            $updateData['default_folder_name'] = $folderName;
            if ($resolvedFolderId) {
                $updateData['default_folder_id'] = $resolvedFolderId;
            }
        }
        $account->update($updateData);

        return [
            'success' => true,
            'summary' => "Cuenta de Google Drive ({$email}) verificada correctamente.",
            'steps' => $steps,
            'meta' => [
                'email' => $email,
                'quota' => $quotaStr,
                'folder_id' => $resolvedFolderId,
                'folder_name' => $folderName,
            ],
        ];
    }

    /**
     * List folders inside a Drive account so the user can choose destination folders visually.
     *
     * @return array<int, array{id: string, name: string, webViewLink: ?string}>
     */
    public function listFolders(DriveAccount $account, ?string $parentId = null, ?string $search = null): array
    {
        $accessToken = $this->getValidAccessToken($account);

        $clauses = [
            "mimeType = 'application/vnd.google-apps.folder'",
            'trashed = false',
        ];

        if (filled($parentId)) {
            $safeParent = str_replace("'", "\\'", trim($parentId));
            $clauses[] = "'{$safeParent}' in parents";
        } elseif (!filled($search)) {
            $clauses[] = "'root' in parents";
        }

        if (filled($search)) {
            $safeSearch = str_replace("'", "\\'", trim($search));
            $clauses[] = "name contains '{$safeSearch}'";
        }

        $response = Http::withToken($accessToken)
            ->timeout(20)
            ->get(self::DRIVE_API . '/files', [
                'q' => implode(' and ', $clauses),
                'fields' => 'files(id,name,webViewLink)',
                'orderBy' => 'name',
                'pageSize' => 100,
                'supportsAllDrives' => 'true',
                'includeItemsFromAllDrives' => 'true',
            ]);

        if ($response->failed()) {
            throw new RuntimeException($this->extractGoogleApiError($response->json(), $response->body()));
        }

        return collect($response->json('files', []))->map(fn (array $f) => [
            'id' => (string) ($f['id'] ?? ''),
            'name' => (string) ($f['name'] ?? 'Sin nombre'),
            'webViewLink' => $f['webViewLink'] ?? null,
        ])->values()->all();
    }

    /**
     * Create a new folder in Google Drive (optionally inside a parent folder).
     *
     * @return array{id: string, name: string, webViewLink: ?string}
     */
    public function createFolder(DriveAccount $account, string $folderName, ?string $parentId = null): array
    {
        $accessToken = $this->getValidAccessToken($account);

        $metadata = [
            'name' => trim($folderName),
            'mimeType' => 'application/vnd.google-apps.folder',
        ];
        if (filled($parentId)) {
            $metadata['parents'] = [trim($parentId)];
        }

        $response = Http::withToken($accessToken)
            ->timeout(20)
            ->post(self::DRIVE_API . '/files?supportsAllDrives=true&fields=id,name,webViewLink', $metadata);

        if ($response->failed()) {
            throw new RuntimeException($this->extractGoogleApiError($response->json(), $response->body()));
        }

        $json = $response->json();
        return [
            'id' => (string) ($json['id'] ?? ''),
            'name' => (string) ($json['name'] ?? $folderName),
            'webViewLink' => $json['webViewLink'] ?? null,
        ];
    }

    /**
     * Upload a local backup file to Google Drive using Resumable Chunked Upload (memory-safe for large dumps).
     *
     * @param  callable(string): void|null  $log
     * @return array{id: string, name: string, webViewLink: ?string, size: int}
     */
    public function uploadFile(
        DriveAccount $account,
        string $localPath,
        string $fileName,
        ?string $folderId = null,
        ?callable $log = null
    ): array {
        if (!file_exists($localPath) || !is_readable($localPath)) {
            throw new RuntimeException("El archivo local de respaldo no existe o no es legible: {$localPath}");
        }

        $fileSize = (int) filesize($localPath);
        if ($fileSize <= 0) {
            throw new RuntimeException('No se puede subir un archivo vacío (0 bytes) a Google Drive.');
        }

        $accessToken = $this->getValidAccessToken($account);
        $mimeType = str_ends_with(strtolower($fileName), '.gz') ? 'application/gzip' : 'application/sql';

        $metadata = ['name' => $fileName];
        $targetFolderInput = trim((string) ($folderId ?: $account->default_folder_id));
        if ($targetFolderInput !== '') {
            $resolvedFolderId = $this->resolveFolderIdForUpload($accessToken, $targetFolderInput, $log);
            $metadata['parents'] = [$resolvedFolderId];
        }

        if ($log) {
            $log("Iniciando sesión de subida resumible en Google Drive ({$account->name})...");
        }

        // Step 1: Initiate resumable upload session
        $initResponse = Http::withToken($accessToken)
            ->withHeaders([
                'X-Upload-Content-Type' => $mimeType,
                'X-Upload-Content-Length' => (string) $fileSize,
                'Content-Type' => 'application/json; charset=UTF-8',
            ])
            ->timeout(30)
            ->post(
                self::DRIVE_UPLOAD_API . '?uploadType=resumable&supportsAllDrives=true&fields=id,name,webViewLink,size',
                $metadata
            );

        if ($initResponse->failed()) {
            throw new RuntimeException(
                'No se pudo iniciar la subida a Google Drive: ' . $this->extractGoogleApiError($initResponse->json(), $initResponse->body())
            );
        }

        $uploadUri = $initResponse->header('Location');
        if (empty($uploadUri)) {
            throw new RuntimeException('Google Drive no devolvió la URL de sesión de carga (Location header).');
        }

        // Step 2: Stream file in 5MB chunks (must be multiple of 256 KB per Google Drive resumable upload spec)
        $chunkSize = 5 * 1024 * 1024; // 5 MiB
        $handle = fopen($localPath, 'rb');
        if ($handle === false) {
            throw new RuntimeException("No se pudo abrir el archivo local para lectura: {$localPath}");
        }

        $offset = 0;
        $uploadedData = null;

        try {
            while ($offset < $fileSize) {
                $chunk = fread($handle, $chunkSize);
                if ($chunk === false || $chunk === '') {
                    break;
                }

                $chunkLen = strlen($chunk);
                $rangeEnd = $offset + $chunkLen - 1;

                $chunkResponse = Http::withHeaders([
                    'Content-Type' => $mimeType,
                    'Content-Length' => (string) $chunkLen,
                    'Content-Range' => "bytes {$offset}-{$rangeEnd}/{$fileSize}",
                ])
                    ->timeout(300)
                    ->withBody($chunk, $mimeType)
                    ->put($uploadUri);

                $status = $chunkResponse->status();

                if ($status === 200 || $status === 201) {
                    $uploadedData = $chunkResponse->json();
                    $offset += $chunkLen;
                    break;
                }

                if ($status === 308) {
                    $offset += $chunkLen;
                    continue;
                }

                throw new RuntimeException(
                    "Error al subir bloque a Google Drive (HTTP {$status}): " . $this->extractGoogleApiError($chunkResponse->json(), $chunkResponse->body())
                );
            }
        } finally {
            fclose($handle);
        }

        if (!is_array($uploadedData) || empty($uploadedData['id'])) {
            throw new RuntimeException('La subida a Google Drive finalizó sin devolver el identificador del archivo.');
        }

        if ($log) {
            $log("Archivo subido a Google Drive correctamente (ID: {$uploadedData['id']}).");
        }

        return [
            'id' => (string) $uploadedData['id'],
            'name' => (string) ($uploadedData['name'] ?? $fileName),
            'webViewLink' => $uploadedData['webViewLink'] ?? "https://drive.google.com/file/d/{$uploadedData['id']}/view",
            'size' => (int) ($uploadedData['size'] ?? $fileSize),
        ];
    }

    /**
     * Delete a file from Google Drive (used by retention cleanup).
     */
    public function deleteFile(DriveAccount $account, string $fileId): bool
    {
        try {
            $accessToken = $this->getValidAccessToken($account);
            $response = Http::withToken($accessToken)
                ->timeout(20)
                ->delete(self::DRIVE_API . '/files/' . urlencode($fileId) . '?supportsAllDrives=true');

            return $response->successful() || $response->status() === 404;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Extract a Google Drive folder ID from a full Drive URL, or return null if input is a path/raw ID.
     */
    public function extractFolderIdFromUrl(string $input): ?string
    {
        $trimmed = trim($input);
        if (preg_match('#drive\.google\.com/drive(?:/u/\d+)?/folders/([a-zA-Z0-9_-]{10,})#', $trimmed, $m)) {
            return $m[1];
        }
        if (preg_match('#drive\.google\.com/open\?[^\#]*\bid=([a-zA-Z0-9_-]{10,})#', $trimmed, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Parse a human-readable Drive path such as "Mi unidad > BackupsServidor > inversiones_kombi"
     * or "BackupsServidor/inversiones_kombi" into ordered folder segments.
     *
     * @return array<int, string>|null  Returns null if input looks like a direct Drive Folder ID.
     */
    public function parseFolderPathSegments(string $input): ?array
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            return null;
        }

        // If it's a Google Drive URL, not a path
        if ($this->extractFolderIdFromUrl($trimmed) !== null) {
            return null;
        }

        // Split by /, \, or >
        $hasPathSeparator = str_contains($trimmed, '/') || str_contains($trimmed, '>') || str_contains($trimmed, '\\');
        $looksLikeDriveId = !$hasPathSeparator && preg_match('/^[a-zA-Z0-9_-]{20,}$/', $trimmed) === 1;

        if ($looksLikeDriveId) {
            return null;
        }

        $rawSegments = preg_split('/\s*(?:\/|\\\\|>)\s*/', $trimmed) ?: [];
        $segments = [];

        foreach ($rawSegments as $idx => $seg) {
            $seg = trim($seg);
            if ($seg === '') {
                continue;
            }
            // Strip leading "Mi unidad" / "My Drive" / "root" prefix
            if ($idx === 0 && in_array(mb_strtolower($seg), ['mi unidad', 'my drive', 'root', 'drive'], true)) {
                continue;
            }
            $segments[] = $seg;
        }

        return count($segments) > 0 ? $segments : null;
    }

    /**
     * Resolve a folder target (URL, path like "BackupsServidor/inversiones_kombi", or raw folder ID).
     *
     * @return array{ok: bool, id?: string, name?: string, message?: string, details?: string, suggestion?: string}
     */
    protected function resolveFolderTarget(string $accessToken, string $input, bool $createIfMissing = false): array
    {
        $urlId = $this->extractFolderIdFromUrl($input);
        if ($urlId !== null) {
            return $this->verifyFolder($accessToken, $urlId);
        }

        $segments = $this->parseFolderPathSegments($input);
        if ($segments === null) {
            return $this->verifyFolder($accessToken, trim($input));
        }

        $parentId = 'root';
        $resolvedPath = [];

        foreach ($segments as $segment) {
            $found = $this->findChildFolderByName($accessToken, $parentId, $segment);

            if ($found === null) {
                if (!$createIfMissing) {
                    $soFar = empty($resolvedPath) ? 'Mi unidad' : implode(' / ', $resolvedPath);
                    return [
                        'ok' => false,
                        'message' => "No se encontró la carpeta «{$segment}» dentro de «{$soFar}» en Google Drive.",
                        'details' => "Ruta buscada: " . implode(' > ', $segments),
                        'suggestion' => "Verifique que el nombre de la carpeta «{$segment}» coincida exactamente en Google Drive, o use el botón «Elegir Carpeta» o pegue la URL directa de la carpeta.",
                    ];
                }

                $created = $this->createFolderWithToken($accessToken, $segment, $parentId === 'root' ? null : $parentId);
                $parentId = $created['id'];
                $resolvedPath[] = $created['name'];
                continue;
            }

            $parentId = $found['id'];
            $resolvedPath[] = $found['name'];
        }

        return [
            'ok' => true,
            'id' => $parentId,
            'name' => implode(' / ', $resolvedPath),
        ];
    }

    /**
     * Resolve folder input to a real Google Drive Folder ID prior to upload (creating missing path folders if needed).
     *
     * @param  callable(string): void|null  $log
     */
    protected function resolveFolderIdForUpload(string $accessToken, string $input, ?callable $log = null): string
    {
        $urlId = $this->extractFolderIdFromUrl($input);
        if ($urlId !== null) {
            return $urlId;
        }

        $segments = $this->parseFolderPathSegments($input);
        if ($segments === null) {
            return trim($input);
        }

        if ($log) {
            $log('Resolviendo ruta de carpeta en Google Drive: ' . implode(' / ', $segments) . '...');
        }

        $resolved = $this->resolveFolderTarget($accessToken, $input, true);
        if (!$resolved['ok'] || empty($resolved['id'])) {
            throw new RuntimeException($resolved['message'] ?? "No se pudo resolver la carpeta destino «{$input}» en Google Drive.");
        }

        if ($log) {
            $log("Carpeta destino resuelta: «{$resolved['name']}» (ID: {$resolved['id']}).");
        }

        return $resolved['id'];
    }

    /**
     * Find a non-trashed subfolder by exact name under a parent folder.
     *
     * @return array{id: string, name: string}|null
     */
    protected function findChildFolderByName(string $accessToken, string $parentId, string $folderName): ?array
    {
        $safeParent = str_replace("'", "\\'", $parentId);
        $safeName = str_replace("'", "\\'", $folderName);

        $response = Http::withToken($accessToken)
            ->timeout(20)
            ->get(self::DRIVE_API . '/files', [
                'q' => "mimeType = 'application/vnd.google-apps.folder' and trashed = false and '{$safeParent}' in parents and name = '{$safeName}'",
                'fields' => 'files(id,name)',
                'pageSize' => 5,
                'supportsAllDrives' => 'true',
                'includeItemsFromAllDrives' => 'true',
            ]);

        if ($response->failed()) {
            throw new RuntimeException(
                'Error al buscar carpeta en Google Drive: ' . $this->extractGoogleApiError($response->json(), $response->body())
            );
        }

        $first = $response->json('files.0');
        if (!is_array($first) || empty($first['id'])) {
            return null;
        }

        return [
            'id' => (string) $first['id'],
            'name' => (string) ($first['name'] ?? $folderName),
        ];
    }

    /**
     * @return array{id: string, name: string, webViewLink: ?string}
     */
    protected function createFolderWithToken(string $accessToken, string $folderName, ?string $parentId = null): array
    {
        $metadata = [
            'name' => trim($folderName),
            'mimeType' => 'application/vnd.google-apps.folder',
        ];
        if (filled($parentId)) {
            $metadata['parents'] = [trim($parentId)];
        }

        $response = Http::withToken($accessToken)
            ->timeout(20)
            ->post(self::DRIVE_API . '/files?supportsAllDrives=true&fields=id,name,webViewLink', $metadata);

        if ($response->failed()) {
            throw new RuntimeException($this->extractGoogleApiError($response->json(), $response->body()));
        }

        $json = $response->json();
        return [
            'id' => (string) ($json['id'] ?? ''),
            'name' => (string) ($json['name'] ?? $folderName),
            'webViewLink' => $json['webViewLink'] ?? null,
        ];
    }

    /**
     * Verify a specific folder ID exists and is writable.
     *
     * @return array{ok: bool, id?: string, name?: string, message?: string, details?: string, suggestion?: string}
     */
    protected function verifyFolder(string $accessToken, string $folderId): array
    {
        $response = Http::withToken($accessToken)
            ->timeout(20)
            ->get(self::DRIVE_API . '/files/' . urlencode($folderId), [
                'fields' => 'id,name,mimeType,trashed,capabilities(canAddChildren)',
                'supportsAllDrives' => 'true',
            ]);

        if ($response->failed()) {
            $status = $response->status();
            $raw = $this->extractGoogleApiError($response->json(), $response->body());

            return [
                'ok' => false,
                'message' => $status === 404
                    ? "La carpeta con ID «{$folderId}» no existe o esta cuenta de Google no tiene acceso a ella."
                    : "No se pudo verificar la carpeta destino (HTTP {$status}).",
                'details' => $raw,
                'suggestion' => 'Escriba la ruta (ej: BackupsServidor/inversiones_kombi), pegue la URL completa de Google Drive o use el botón «Elegir Carpeta».',
            ];
        }

        $file = $response->json();
        if (($file['mimeType'] ?? '') !== 'application/vnd.google-apps.folder') {
            return [
                'ok' => false,
                'message' => "El ID «{$folderId}» no corresponde a una carpeta de Google Drive.",
                'details' => 'Tipo MIME detectado: ' . ($file['mimeType'] ?? 'desconocido'),
                'suggestion' => 'Seleccione una carpeta válida de Google Drive.',
            ];
        }

        if (!empty($file['trashed'])) {
            return [
                'ok' => false,
                'message' => "La carpeta «{$file['name']}» se encuentra en la papelera de Google Drive.",
                'details' => "ID: {$folderId}",
                'suggestion' => 'Restaure la carpeta desde la papelera o elija otra carpeta destino.',
            ];
        }

        if (isset($file['capabilities']['canAddChildren']) && $file['capabilities']['canAddChildren'] === false) {
            return [
                'ok' => false,
                'message' => "La cuenta conectada no tiene permisos de escritura sobre la carpeta «{$file['name']}».",
                'details' => "ID: {$folderId}",
                'suggestion' => 'Otorgue permisos de Editor a esta cuenta sobre la carpeta en Google Drive.',
            ];
        }

        return [
            'ok' => true,
            'id' => $folderId,
            'name' => (string) ($file['name'] ?? $folderId),
        ];
    }

    protected function fetchAccountEmail(string $accessToken): ?string
    {
        try {
            $resp = Http::withToken($accessToken)
                ->timeout(15)
                ->get('https://www.googleapis.com/oauth2/v2/userinfo');

            if ($resp->successful()) {
                return $resp->json('email');
            }
        } catch (Throwable) {
            // Fallback below
        }

        try {
            $resp = Http::withToken($accessToken)
                ->timeout(15)
                ->get(self::DRIVE_API . '/about', ['fields' => 'user(emailAddress)']);

            if ($resp->successful()) {
                return $resp->json('user.emailAddress');
            }
        } catch (Throwable) {
            // Ignore
        }

        return null;
    }

    protected function extractGoogleApiError(mixed $json, string $fallbackBody): string
    {
        if (is_array($json)) {
            if (isset($json['error']['message'])) {
                return (string) $json['error']['message'];
            }
            if (isset($json['error_description'])) {
                return (string) $json['error_description'];
            }
            if (isset($json['error']) && is_string($json['error'])) {
                return $json['error'];
            }
        }

        return trim($fallbackBody) ?: 'Error desconocido de Google Drive API.';
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes <= 0) {
            return '0 B';
        }
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = min((int) floor(log($bytes, 1024)), count($units) - 1);
        return number_format($bytes / (1024 ** $power), $power === 0 ? 0 : 2) . ' ' . $units[$power];
    }
}
