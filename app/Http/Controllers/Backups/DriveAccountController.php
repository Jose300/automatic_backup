<?php

namespace App\Http\Controllers\Backups;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backups\StoreDriveAccountRequest;
use App\Http\Requests\Backups\UpdateDriveAccountRequest;
use App\Models\DriveAccount;
use App\Services\BackupNotificationService;
use App\Services\Backups\GoogleDriveService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class DriveAccountController extends Controller
{
    public function __construct(protected GoogleDriveService $driveService) {}

    public function index()
    {
        $driveAccounts = DriveAccount::withCount('projects')->latest('created_at')->get();

        $stats = [
            'total' => $driveAccounts->count(),
            'active' => $driveAccounts->where('status', 'activo')->count(),
            'pending_or_error' => $driveAccounts->whereIn('status', ['pendiente', 'error'])->count(),
            'linked_projects' => (int) $driveAccounts->sum('projects_count'),
        ];

        $oauthRedirectUri = $this->resolveOAuthRedirectUri();

        return view('backups.drive.index', compact('driveAccounts', 'stats', 'oauthRedirectUri'));
    }

    /**
     * Dynamic JSON listing endpoint (search, status filter, sort, pagination, live KPIs).
     */
    public function data(Request $request): JsonResponse
    {
        $query = DriveAccount::withCount('projects');

        if ($request->filled('search')) {
            $term = trim((string) $request->get('search'));
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('google_email', 'like', "%{$term}%")
                    ->orWhere('default_folder_id', 'like', "%{$term}%")
                    ->orWhere('default_folder_name', 'like', "%{$term}%");
            });
        }

        $status = (string) $request->get('status', 'all');
        if (in_array($status, ['activo', 'pendiente', 'error', 'inactivo'], true)) {
            $query->where('status', $status);
        }

        $allowedSorts = ['name', 'default_folder_name', 'projects_count', 'status', 'created_at'];
        $sortBy = (string) $request->get('sort_by', 'created_at');
        if (!in_array($sortBy, $allowedSorts, true)) {
            $sortBy = 'created_at';
        }
        $sortDir = strtolower((string) $request->get('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDir);

        $perPage = (int) $request->get('per_page', 10);
        if (!in_array($perPage, [5, 10, 25, 50], true)) {
            $perPage = 10;
        }

        $paginator = $query->paginate($perPage);

        $allAccounts = DriveAccount::withCount('projects')->get();
        $stats = [
            'total' => $allAccounts->count(),
            'active' => $allAccounts->where('status', 'activo')->count(),
            'pending_or_error' => $allAccounts->whereIn('status', ['pendiente', 'error'])->count(),
            'linked_projects' => (int) $allAccounts->sum('projects_count'),
        ];

        $items = $paginator->getCollection()->map(function (DriveAccount $account) {
            return [
                'id' => $account->id,
                'name' => $account->name,
                'google_email' => $account->google_email,
                'masked_client_id' => $account->masked_client_id,
                'default_folder_id' => $account->default_folder_id,
                'default_folder_name' => $account->default_folder_name,
                'projects_count' => (int) $account->projects_count,
                'status' => $account->status,
                'status_badge' => $account->status_badge,
                'is_authorized' => $account->isAuthorized(),
                'last_test_status' => $account->last_test_status,
                'last_test_message' => $account->last_test_message,
                'last_tested_human' => $account->last_tested_at?->diffForHumans(),
                'urls' => [
                    'connect' => route('respaldos.drive.connect', $account),
                    'test' => route('respaldos.drive.test', $account),
                    'edit' => route('respaldos.drive.edit', $account),
                    'update' => route('respaldos.drive.update', $account),
                    'destroy' => route('respaldos.drive.destroy', $account),
                ],
            ];
        })->values();

        return response()->json([
            'success' => true,
            'stats' => $stats,
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem() ?? 0,
                'to' => $paginator->lastItem() ?? 0,
            ],
        ]);
    }

    public function store(StoreDriveAccountRequest $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();

        $account = DriveAccount::create([
            'name' => trim($validated['name']),
            'client_id' => trim($validated['client_id']),
            'client_secret' => trim($validated['client_secret']),
            'refresh_token' => filled($validated['refresh_token'] ?? null) ? trim($validated['refresh_token']) : null,
            'default_folder_id' => filled($validated['default_folder_id'] ?? null) ? trim($validated['default_folder_id']) : null,
            'default_folder_name' => filled($validated['default_folder_name'] ?? null) ? trim($validated['default_folder_name']) : null,
            'status' => filled($validated['refresh_token'] ?? null) ? 'activo' : 'pendiente',
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Cuenta de Google Drive «{$account->name}» registrada. Ahora puede autorizarla con Google.",
                'account_id' => $account->id,
                'connect_url' => route('respaldos.drive.connect', $account),
            ]);
        }

        return redirect()
            ->route('drive.index')
            ->with('success', "Cuenta de Google Drive «{$account->name}» registrada correctamente.");
    }

    public function edit(DriveAccount $account): JsonResponse
    {
        return response()->json([
            'account' => [
                'id' => $account->id,
                'name' => $account->name,
                'google_email' => $account->google_email,
                'masked_client_id' => $account->masked_client_id,
                'has_client_secret' => filled($account->client_secret),
                'has_refresh_token' => filled($account->refresh_token),
                'default_folder_id' => $account->default_folder_id,
                'default_folder_name' => $account->default_folder_name,
                'status' => $account->status,
            ],
        ]);
    }

    public function update(UpdateDriveAccountRequest $request, DriveAccount $account): JsonResponse|RedirectResponse
    {
        $validated = $request->validated();

        $account->name = trim($validated['name']);
        $account->default_folder_id = filled($validated['default_folder_id'] ?? null) ? trim($validated['default_folder_id']) : null;
        $account->default_folder_name = filled($validated['default_folder_name'] ?? null) ? trim($validated['default_folder_name']) : null;

        if (filled($validated['client_id'] ?? null)) {
            $account->client_id = trim($validated['client_id']);
        }
        if (filled($validated['client_secret'] ?? null)) {
            $account->client_secret = trim($validated['client_secret']);
        }
        if (filled($validated['refresh_token'] ?? null)) {
            $account->refresh_token = trim($validated['refresh_token']);
            $account->access_token = null;
            $account->token_expires_at = null;
            $account->status = 'activo';
        }

        $account->updated_by = auth()->id();
        $account->save();

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Cuenta de Google Drive «{$account->name}» actualizada correctamente.",
            ]);
        }

        return redirect()
            ->route('drive.index')
            ->with('success', "Cuenta de Google Drive «{$account->name}» actualizada correctamente.");
    }

    public function destroy(DriveAccount $account): JsonResponse|RedirectResponse
    {
        $name = $account->name;
        $account->delete();

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Cuenta de Google Drive «{$name}» eliminada correctamente.",
            ]);
        }

        return redirect()
            ->route('drive.index')
            ->with('success', "Cuenta de Google Drive «{$name}» eliminada correctamente.");
    }

    /**
     * Resolve a Google OAuth 2.0 compliant redirect URI (honors proxy HTTPS, APP_URL HTTPS, optional env override, and local .test/.local domains).
     */
    public function resolveOAuthRedirectUri(): string
    {
        $configured = trim((string) config('services.google_drive.redirect_uri', ''));
        if ($configured !== '') {
            return $configured;
        }

        $host = request()->getHost();
        if (
            !request()->isSecure()
            && !in_array($host, ['localhost', '127.0.0.1'], true)
            && (str_ends_with($host, '.test') || str_ends_with($host, '.local') || str_ends_with($host, '.lan'))
        ) {
            $projectFolder = basename(base_path());
            return "http://localhost/{$projectFolder}/public/respaldos/drive/callback";
        }

        $uri = route('respaldos.drive.callback');

        $appUrl = (string) config('app.url', '');
        $forwardedProto = strtolower((string) request()->header('X-Forwarded-Proto', ''));
        if (
            str_starts_with($uri, 'http://')
            && !in_array($host, ['localhost', '127.0.0.1'], true)
            && ($forwardedProto === 'https' || str_starts_with($appUrl, 'https://'))
        ) {
            $uri = 'https://' . substr($uri, 7);
        }

        return $uri;
    }

    /**
     * Redirect user to Google OAuth 2.0 consent screen for this Drive account (intended for new tab).
     */
    public function redirectToGoogle(DriveAccount $account): RedirectResponse
    {
        $nonce = Str::random(40);
        $redirectUri = $this->resolveOAuthRedirectUri();

        Cache::put("drive_oauth_state_{$nonce}", [
            'account_id' => $account->id,
            'redirect_uri' => $redirectUri,
            'user_id' => auth()->id(),
            'return_url' => route('drive.index'),
        ], now()->addMinutes(15));

        $url = $this->driveService->getAuthorizationUrl($account, $redirectUri, $nonce);

        return redirect()->away($url);
    }

    /**
     * Handle Google OAuth 2.0 callback in the authorization tab and store encrypted refresh/access tokens.
     */
    public function handleGoogleCallback(Request $request)
    {
        if ($request->filled('error')) {
            $err = (string) $request->get('error');
            return view('backups.drive.oauth-result', [
                'success' => false,
                'title' => 'Autorización cancelada o denegada',
                'message' => "Google devolvió el estado: {$err}. Puedes cerrar esta pestaña e intentar nuevamente.",
                'returnUrl' => route('drive.index'),
            ]);
        }

        $state = (string) $request->get('state', '');
        $code = (string) $request->get('code', '');

        $cached = $state !== '' ? Cache::pull("drive_oauth_state_{$state}") : null;

        if (!is_array($cached) || empty($cached['account_id'])) {
            return view('backups.drive.oauth-result', [
                'success' => false,
                'title' => 'Enlace de autorización expirado o inválido',
                'message' => 'El token de seguridad OAuth caducó o ya fue utilizado. Cierra esta pestaña y vuelve a pulsar «Conectar Google».',
                'returnUrl' => route('drive.index'),
            ]);
        }

        $returnUrl = $cached['return_url'] ?? route('drive.index');
        $redirectUri = $cached['redirect_uri'] ?? route('respaldos.drive.callback');
        $account = DriveAccount::find($cached['account_id']);

        if (!$account) {
            return view('backups.drive.oauth-result', [
                'success' => false,
                'title' => 'Cuenta no encontrada',
                'message' => 'La cuenta de Google Drive ya no existe en el sistema.',
                'returnUrl' => $returnUrl,
            ]);
        }

        try {
            $result = $this->driveService->exchangeCodeForTokens($account, $code, $redirectUri);
            $emailLabel = $result['google_email'] ? " ({$result['google_email']})" : '';
            $msg = "La cuenta «{$account->name}»{$emailLabel} fue autorizada correctamente.";
            BackupNotificationService::notificarEventoDrive($account->fresh(), true, $msg);

            return view('backups.drive.oauth-result', [
                'success' => true,
                'title' => '¡Google Drive Conectado!',
                'message' => "{$msg} Ya puedes cerrar esta pestaña.",
                'returnUrl' => $returnUrl,
            ]);
        } catch (Throwable $e) {
            $account->update([
                'status' => 'error',
                'last_tested_at' => now(),
                'last_test_status' => 'error',
                'last_test_message' => $e->getMessage(),
            ]);
            BackupNotificationService::notificarEventoDrive($account->fresh(), false, $e->getMessage());

            return view('backups.drive.oauth-result', [
                'success' => false,
                'title' => 'Error al conectar con Google Drive',
                'message' => $e->getMessage(),
                'returnUrl' => $returnUrl,
            ]);
        }
    }

    /**
     * Test Google Drive authentication, quota, and target folder access.
     */
    public function testConnection(Request $request, DriveAccount $account): JsonResponse
    {
        $folderId = $request->filled('folder_id') ? trim((string) $request->folder_id) : null;
        $result = $this->driveService->testConnection($account, $folderId);

        return response()->json($result);
    }

    /**
     * Browse folders inside a connected Google Drive account.
     */
    public function listFolders(Request $request, DriveAccount $account): JsonResponse
    {
        try {
            $folders = $this->driveService->listFolders(
                $account,
                $request->filled('parent_id') ? (string) $request->parent_id : null,
                $request->filled('search') ? (string) $request->search : null
            );

            return response()->json([
                'success' => true,
                'folders' => $folders,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'folders' => [],
            ], 422);
        }
    }

    /**
     * Create a destination folder inside a connected Google Drive account.
     */
    public function createFolder(Request $request, DriveAccount $account): JsonResponse
    {
        $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'parent_id' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $folder = $this->driveService->createFolder(
                $account,
                (string) $request->name,
                $request->filled('parent_id') ? (string) $request->parent_id : null
            );

            return response()->json([
                'success' => true,
                'folder' => $folder,
                'message' => "Carpeta «{$folder['name']}» creada en Google Drive.",
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
