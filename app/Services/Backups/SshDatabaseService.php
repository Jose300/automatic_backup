<?php

namespace App\Services\Backups;

use App\Models\BackupProject;
use phpseclib4\Crypt\PublicKeyLoader;
use phpseclib4\Net\SFTP;
use RuntimeException;
use Throwable;

class SshDatabaseService
{
    /**
     * Safely quote a string for remote POSIX sh/bash shells (independent of local Windows/Linux OS).
     */
    public function posixQuote(string $value): string
    {
        return "'" . str_replace("'", "'\\''", $value) . "'";
    }

    /**
     * Normalize host/IP input stripping accidental http(s):// prefixes, paths, or trailing slashes.
     */
    public function normalizeHost(string $host): string
    {
        $host = trim($host);
        if (preg_match('#^https?://#i', $host)) {
            $parsed = parse_url($host, PHP_URL_HOST);
            if (is_string($parsed) && $parsed !== '') {
                return $parsed;
            }
        }

        $host = preg_replace('#^https?://#i', '', $host) ?? $host;
        $host = explode('/', $host)[0];

        return trim($host);
    }

    /**
     * Run a comprehensive multi-step diagnostic test of SSH and remote DB connectivity.
     *
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function testConnection(array $config): array
    {
        $steps = [];
        $sshHost = $this->normalizeHost((string) ($config['ssh_host'] ?? ''));
        $sshPort = (int) ($config['ssh_port'] ?? 22);
        $sshUser = trim((string) ($config['ssh_username'] ?? ''));
        $sshAuthType = (string) ($config['ssh_auth_type'] ?? 'password');
        $sshPassword = (string) ($config['ssh_password'] ?? '');
        $sshPrivateKey = (string) ($config['ssh_private_key'] ?? '');
        $sshPassphrase = (string) ($config['ssh_passphrase'] ?? '');
        $timeout = max(5, min(60, (int) ($config['ssh_timeout'] ?? 15)));

        $dbEngine = strtolower((string) ($config['db_engine'] ?? 'mariadb'));
        $dbHost = $this->normalizeHost((string) ($config['db_host'] ?? '127.0.0.1'));
        $dbPort = (int) ($config['db_port'] ?? ($dbEngine === 'postgresql' ? 5432 : 3306));
        $dbName = trim((string) ($config['db_name'] ?? ''));
        $dbUser = trim((string) ($config['db_username'] ?? ''));
        $dbPassword = (string) ($config['db_password'] ?? '');

        // PASO 1: Conectividad TCP al servidor SSH
        $t0 = microtime(true);
        $errno = 0;
        $errstr = '';
        $socket = @fsockopen($sshHost, $sshPort, $errno, $errstr, $timeout);
        $latencyMs = (int) round((microtime(true) - $t0) * 1000);

        if ($socket === false) {
            $steps[] = [
                'step' => 1,
                'title' => 'Conectividad TCP al servidor SSH',
                'status' => 'error',
                'message' => "No se pudo establecer conexión TCP con {$sshHost}:{$sshPort}.",
                'details' => trim("Error #{$errno}: {$errstr}"),
                'suggestion' => 'Verifique que la IP/Host y el puerto SSH sean correctos, que el servidor esté encendido y que el firewall (o panel como CloudPanel/UFW) permita conexiones desde este equipo.',
            ];

            return $this->buildTestResponse(false, 'Falló la conectividad de red con el servidor SSH.', $steps);
        }

        fclose($socket);
        $steps[] = [
            'step' => 1,
            'title' => 'Conectividad TCP al servidor SSH',
            'status' => 'ok',
            'message' => "Puerto SSH accesible ({$sshHost}:{$sshPort}) en {$latencyMs} ms.",
            'details' => null,
            'suggestion' => null,
        ];

        // PASO 2: Autenticación SSH
        try {
            $sftp = $this->connectSftp(
                $sshHost,
                $sshPort,
                $sshUser,
                $sshAuthType,
                $sshPassword,
                $sshPrivateKey,
                $sshPassphrase,
                $timeout
            );
        } catch (Throwable $e) {
            $steps[] = [
                'step' => 2,
                'title' => 'Autenticación SSH',
                'status' => 'error',
                'message' => 'No se pudo autenticar en el servidor SSH.',
                'details' => $e->getMessage(),
                'suggestion' => $sshAuthType === 'private_key'
                    ? 'Verifique que la clave privada SSH esté completa (formato OpenSSH/PEM), que la passphrase sea correcta y que la clave pública esté autorizada en ~/.ssh/authorized_keys del usuario remoto.'
                    : 'Verifique el usuario SSH y la contraseña. Confirme también que el servidor SSH tenga habilitado PasswordAuthentication en /etc/ssh/sshd_config.',
            ];

            return $this->buildTestResponse(false, 'Falló la autenticación SSH en el servidor remoto.', $steps);
        }

        $serverBanner = $sftp->getServerIdentification();
        $uname = trim((string) $this->execQuiet($sftp, 'uname -srm && hostname')['stdout']);
        $unameLine = preg_replace('/\s+/', ' ', $uname);

        $steps[] = [
            'step' => 2,
            'title' => 'Autenticación SSH',
            'status' => 'ok',
            'message' => "Sesión SSH establecida correctamente como «{$sshUser}».",
            'details' => trim("Banner: {$serverBanner}" . ($unameLine ? " | Servidor: {$unameLine}" : '')),
            'suggestion' => null,
        ];

        // PASO 3: Verificar binarios de respaldo en el servidor remoto
        $binaries = $this->detectRemoteBinaries($sftp, $dbEngine);
        if (!$binaries['dump_bin'] || !$binaries['client_bin']) {
            $missing = [];
            if (!$binaries['dump_bin']) {
                $missing[] = $dbEngine === 'postgresql' ? 'pg_dump' : 'mysqldump / mariadb-dump';
            }
            if (!$binaries['client_bin']) {
                $missing[] = $dbEngine === 'postgresql' ? 'psql' : 'mysql / mariadb';
            }

            $steps[] = [
                'step' => 3,
                'title' => 'Herramientas de base de datos en el servidor',
                'status' => 'error',
                'message' => 'Faltan utilidades de cliente de base de datos en el servidor remoto: ' . implode(', ', $missing) . '.',
                'details' => $binaries['details'],
                'suggestion' => $dbEngine === 'postgresql'
                    ? 'Instale postgresql-client en el servidor remoto (ej: apt install postgresql-client).'
                    : 'Instale mariadb-client o mysql-client en el servidor remoto (ej: apt install mariadb-client).',
            ];

            return $this->buildTestResponse(false, 'No se encontraron las herramientas de respaldo en el servidor remoto.', $steps);
        }

        $gzipNote = $binaries['gzip_bin'] ? 'gzip disponible' : 'gzip no disponible (se usará .sql sin comprimir)';
        $steps[] = [
            'step' => 3,
            'title' => 'Herramientas de base de datos en el servidor',
            'status' => 'ok',
            'message' => "Binarios detectados: {$binaries['client_bin']} y {$binaries['dump_bin']}.",
            'details' => $gzipNote,
            'suggestion' => null,
        ];

        // PASO 4: Conexión a la base de datos remota y verificación de esquema
        $dbTest = $this->runRemoteDatabaseCheck(
            $sftp,
            $dbEngine,
            $binaries['client_bin'],
            $dbHost,
            $dbPort,
            $dbUser,
            $dbPassword,
            $dbName
        );

        if (!$dbTest['ok']) {
            $steps[] = [
                'step' => 4,
                'title' => 'Conexión a la base de datos remota',
                'status' => 'error',
                'message' => $dbTest['message'],
                'details' => $dbTest['details'],
                'suggestion' => $dbTest['suggestion'],
            ];

            return $this->buildTestResponse(false, $dbTest['message'], $steps);
        }

        $steps[] = [
            'step' => 4,
            'title' => 'Conexión a la base de datos remota',
            'status' => 'ok',
            'message' => $dbTest['message'],
            'details' => $dbTest['details'],
            'suggestion' => null,
        ];

        return $this->buildTestResponse(
            true,
            'Conexión SSH y base de datos remota verificadas correctamente.',
            $steps,
            [
                'latency_ms' => $latencyMs,
                'server_banner' => $serverBanner,
                'db_version' => $dbTest['db_version'] ?? null,
                'table_count' => $dbTest['table_count'] ?? null,
                'size_mb' => $dbTest['size_mb'] ?? null,
                'dump_binary' => $binaries['dump_bin'],
            ]
        );
    }

    /**
     * List databases accessible on the remote server via SSH.
     *
     * @param  array<string, mixed>  $config
     * @return array{success: bool, databases: array<int, string>, message: string, details?: string}
     */
    public function listRemoteDatabases(array $config): array
    {
        $sshHost = $this->normalizeHost((string) ($config['ssh_host'] ?? ''));
        $sshPort = (int) ($config['ssh_port'] ?? 22);
        $sshUser = trim((string) ($config['ssh_username'] ?? ''));
        $sshAuthType = (string) ($config['ssh_auth_type'] ?? 'password');
        $sshPassword = (string) ($config['ssh_password'] ?? '');
        $sshPrivateKey = (string) ($config['ssh_private_key'] ?? '');
        $sshPassphrase = (string) ($config['ssh_passphrase'] ?? '');
        $timeout = max(5, min(60, (int) ($config['ssh_timeout'] ?? 15)));

        $dbEngine = strtolower((string) ($config['db_engine'] ?? 'mariadb'));
        $dbHost = $this->normalizeHost((string) ($config['db_host'] ?? '127.0.0.1'));
        $dbPort = (int) ($config['db_port'] ?? ($dbEngine === 'postgresql' ? 5432 : 3306));
        $dbUser = trim((string) ($config['db_username'] ?? ''));
        $dbPassword = (string) ($config['db_password'] ?? '');

        try {
            $sftp = $this->connectSftp(
                $sshHost,
                $sshPort,
                $sshUser,
                $sshAuthType,
                $sshPassword,
                $sshPrivateKey,
                $sshPassphrase,
                $timeout
            );

            $binaries = $this->detectRemoteBinaries($sftp, $dbEngine);
            if (!$binaries['client_bin']) {
                return [
                    'success' => false,
                    'databases' => [],
                    'message' => 'No se encontró el cliente de base de datos en el servidor remoto.',
                ];
            }

            if ($dbEngine === 'postgresql') {
                $cmd = sprintf(
                    'PGPASSWORD=%s %s -h %s -p %d -U %s -d postgres -t -A -c %s',
                    $this->posixQuote($dbPassword),
                    $binaries['client_bin'],
                    $this->posixQuote($dbHost),
                    $dbPort,
                    $this->posixQuote($dbUser),
                    $this->posixQuote("SELECT datname FROM pg_database WHERE datistemplate = false ORDER BY datname;")
                );
            } else {
                $cmd = sprintf(
                    'MYSQL_PWD=%s %s --protocol=TCP -h %s -P %d -u %s --batch --skip-column-names -e %s',
                    $this->posixQuote($dbPassword),
                    $binaries['client_bin'],
                    $this->posixQuote($dbHost),
                    $dbPort,
                    $this->posixQuote($dbUser),
                    $this->posixQuote('SHOW DATABASES;')
                );
            }

            $res = $this->execQuiet($sftp, $cmd, 20);
            if ($res['exit_status'] !== 0) {
                $err = trim($res['stderr'] ?: $res['stdout']);
                return [
                    'success' => false,
                    'databases' => [],
                    'message' => 'Error al consultar bases de datos remotas.',
                    'details' => $err,
                ];
            }

            $systemDbs = ['information_schema', 'performance_schema', 'mysql', 'sys'];
            $lines = array_values(array_filter(
                array_map('trim', preg_split('/\r?\n/', $res['stdout']) ?: []),
                fn (string $db) => $db !== '' && !in_array(strtolower($db), $systemDbs, true)
            ));

            return [
                'success' => true,
                'databases' => $lines,
                'message' => sprintf('Se encontraron %d base(s) de datos disponibles.', count($lines)),
            ];
        } catch (Throwable $e) {
            return [
                'success' => false,
                'databases' => [],
                'message' => 'Error al conectar por SSH para listar bases de datos.',
                'details' => $e->getMessage(),
            ];
        }
    }

    /**
     * Execute remote database dump over SSH and download the resulting file via SFTP.
     *
     * @param  callable(string): void  $log
     * @return array{file_path: string, file_name: string, size_bytes: int, compressed: bool}
     */
    public function createDumpAndDownload(BackupProject $project, string $localDirectory, callable $log): array
    {
        if (!is_dir($localDirectory) && !mkdir($localDirectory, 0755, true) && !is_dir($localDirectory)) {
            throw new RuntimeException("No se pudo crear el directorio local de respaldos: {$localDirectory}");
        }

        $sshHost = $this->normalizeHost($project->ssh_host);
        $log("Conectando por SSH a {$sshHost}:{$project->ssh_port} como «{$project->ssh_username}»...");
        $sftp = $this->connectSftp(
            $sshHost,
            (int) $project->ssh_port,
            $project->ssh_username,
            $project->ssh_auth_type,
            (string) ($project->ssh_password ?? ''),
            (string) ($project->ssh_private_key ?? ''),
            (string) ($project->ssh_passphrase ?? ''),
            max(10, (int) ($project->ssh_timeout ?? 15))
        );

        $binaries = $this->detectRemoteBinaries($sftp, $project->db_engine);
        if (!$binaries['dump_bin']) {
            throw new RuntimeException("No se encontró la herramienta de volcado ({$project->db_engine}) en el servidor remoto.");
        }

        $useGzip = (bool) $project->compress_gzip && !empty($binaries['gzip_bin']);
        if ($project->compress_gzip && !$useGzip) {
            $log('Advertencia: gzip no está disponible en el servidor remoto; se generará el archivo .sql sin comprimir.');
        }

        $safeProjectSlug = preg_replace('/[^a-zA-Z0-9_-]+/', '_', $project->name) ?: 'proyecto';
        $safeDbSlug = $project->db_name === '*'
            ? 'all_databases'
            : (preg_replace('/[^a-zA-Z0-9_-]+/', '_', $project->db_name) ?: 'db');
        $timestamp = now()->format('Ymd_His');
        $baseSqlName = strtolower("{$safeProjectSlug}_{$safeDbSlug}_{$timestamp}.sql");
        $fileName = $useGzip ? "{$baseSqlName}.gz" : $baseSqlName;
        $localPath = rtrim($localDirectory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $fileName;

        $remoteTempToken = bin2hex(random_bytes(8));
        $remoteTempDir = "/tmp/ab_backup_{$project->id}_{$remoteTempToken}";
        $remoteSqlFile = "{$remoteTempDir}/{$baseSqlName}";
        $remoteTempFile = $useGzip ? "{$remoteSqlFile}.gz" : $remoteSqlFile;
        $remoteErrFile = "{$remoteTempDir}/dump.err";

        try {
            $log("Iniciando volcado de base de datos «{$project->db_name}» ({$project->db_engine}) con {$binaries['dump_bin']}...");

            $dumpCmd = $this->buildDumpCommand($project, $binaries['dump_bin'], $binaries['gzip_bin'], $useGzip, $remoteTempDir, $remoteSqlFile, $remoteErrFile);
            $res = $this->execQuiet($sftp, $dumpCmd, 1800);

            $remoteErr = trim((string) $this->execQuiet($sftp, 'cat ' . $this->posixQuote($remoteErrFile) . ' 2>/dev/null || true', 15)['stdout']);
            $combinedErr = trim($remoteErr . "\n" . $res['stderr']);

            if ($res['exit_status'] !== 0) {
                throw new RuntimeException(
                    "Falló el volcado de la base de datos (código {$res['exit_status']}): " . ($combinedErr ?: 'Sin detalle de error.')
                );
            }

            if ($combinedErr !== '') {
                $log('Avisos del motor durante el volcado: ' . $combinedErr);
            }

            $remoteSize = (int) $sftp->filesize($remoteTempFile);
            if ($remoteSize <= 0) {
                throw new RuntimeException('El archivo de respaldo generado en el servidor remoto está vacío (0 bytes).');
            }

            $log(sprintf('Volcado remoto completado (%s). Descargando archivo vía SFTP...', $this->formatBytes($remoteSize)));

            $sftp->setTimeout(1800);
            $sftp->get($remoteTempFile, $localPath);

            if (!file_exists($localPath) || filesize($localPath) <= 0) {
                throw new RuntimeException('Error al descargar el archivo de respaldo desde el servidor remoto vía SFTP.');
            }

            $localSize = (int) filesize($localPath);
            $log(sprintf('Descarga SFTP finalizada correctamente (%s).', $this->formatBytes($localSize)));

            return [
                'file_path' => $localPath,
                'file_name' => $fileName,
                'size_bytes' => $localSize,
                'compressed' => $useGzip,
            ];
        } finally {
            // Limpiar siempre archivos temporales en el servidor remoto
            try {
                $this->execQuiet(
                    $sftp,
                    'rm -rf ' . $this->posixQuote($remoteTempDir),
                    15
                );
            } catch (Throwable) {
                // Ignorar error de limpieza si la sesión SSH ya se cerró
            }
        }
    }

    /**
     * Establish an authenticated SFTP/SSH2 connection.
     */
    protected function connectSftp(
        string $host,
        int $port,
        string $username,
        string $authType,
        string $password,
        string $privateKey,
        string $passphrase,
        int $timeout
    ): SFTP {
        $sftp = new SFTP($host, $port, $timeout);

        if ($authType === 'private_key') {
            if (trim($privateKey) === '') {
                throw new RuntimeException('Debe proporcionar una clave privada SSH para autenticación por llave.');
            }

            try {
                $key = PublicKeyLoader::load($privateKey, $passphrase !== '' ? $passphrase : false);
            } catch (Throwable $e) {
                throw new RuntimeException('Clave privada SSH o passphrase inválida: ' . $e->getMessage(), 0, $e);
            }

            $authenticated = $sftp->login($username, $key);
        } else {
            $authenticated = $sftp->login($username, $password);
        }

        if (!$authenticated) {
            $errors = $sftp->getErrors();
            $detail = !empty($errors) ? implode(' | ', $errors) : 'Credenciales rechazadas por el servidor SSH.';
            throw new RuntimeException($detail);
        }

        return $sftp;
    }

    /**
     * Execute command with separated stdout/stderr.
     *
     * @return array{stdout: string, stderr: string, exit_status: int}
     */
    protected function execQuiet(SFTP $sftp, string $command, int $timeout = 30): array
    {
        $sftp->setTimeout($timeout);
        $sftp->enableQuietMode();
        $stdout = (string) ($sftp->exec($command) ?? '');
        $stderr = (string) $sftp->getStdError();
        $exitStatus = $sftp->getExitStatus();
        $sftp->disableQuietMode();

        return [
            'stdout' => $stdout,
            'stderr' => $stderr,
            'exit_status' => $exitStatus === null ? -1 : (int) $exitStatus,
        ];
    }

    /**
     * Detect available remote dump, client, and gzip binaries.
     *
     * @return array{dump_bin: ?string, client_bin: ?string, gzip_bin: ?string, details: string}
     */
    protected function detectRemoteBinaries(SFTP $sftp, string $dbEngine): array
    {
        if ($dbEngine === 'postgresql') {
            $dumpRes = $this->execQuiet($sftp, 'command -v pg_dump 2>/dev/null || true');
            $clientRes = $this->execQuiet($sftp, 'command -v psql 2>/dev/null || true');
        } else {
            $dumpRes = $this->execQuiet($sftp, 'command -v mariadb-dump 2>/dev/null || command -v mysqldump 2>/dev/null || true');
            $clientRes = $this->execQuiet($sftp, 'command -v mariadb 2>/dev/null || command -v mysql 2>/dev/null || true');
        }

        $gzipRes = $this->execQuiet($sftp, 'command -v gzip 2>/dev/null || true');

        $dumpBin = trim($dumpRes['stdout']) ?: null;
        $clientBin = trim($clientRes['stdout']) ?: null;
        $gzipBin = trim($gzipRes['stdout']) ?: null;

        return [
            'dump_bin' => $dumpBin,
            'client_bin' => $clientBin,
            'gzip_bin' => $gzipBin,
            'details' => sprintf(
                'client=%s, dump=%s, gzip=%s',
                $clientBin ?? 'no encontrado',
                $dumpBin ?? 'no encontrado',
                $gzipBin ?? 'no encontrado'
            ),
        ];
    }

    /**
     * Validate database connectivity, credentials, and target database existence on remote server.
     *
     * @return array{ok: bool, message: string, details: ?string, suggestion: ?string, db_version?: ?string, table_count?: ?int, size_mb?: ?float}
     */
    protected function runRemoteDatabaseCheck(
        SFTP $sftp,
        string $dbEngine,
        string $clientBin,
        string $dbHost,
        int $dbPort,
        string $dbUser,
        string $dbPassword,
        string $dbName
    ): array {
        if ($dbEngine === 'postgresql') {
            $targetDb = ($dbName === '' || $dbName === '*') ? 'postgres' : $dbName;
            $sql = "SELECT version(), (SELECT count(*) FROM information_schema.tables WHERE table_schema NOT IN ('pg_catalog','information_schema')), round(pg_database_size(current_database()) / 1048576.0, 2);";
            $cmd = sprintf(
                'PGPASSWORD=%s %s -h %s -p %d -U %s -d %s -t -A -F "|" -c %s',
                $this->posixQuote($dbPassword),
                $clientBin,
                $this->posixQuote($dbHost),
                $dbPort,
                $this->posixQuote($dbUser),
                $this->posixQuote($targetDb),
                $this->posixQuote($sql)
            );
        } else {
            if ($dbName === '' || $dbName === '*') {
                $sql = "SELECT VERSION(), (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema NOT IN ('information_schema','performance_schema','mysql','sys')), COALESCE(ROUND(SUM(data_length + index_length) / 1048576, 2), 0) FROM information_schema.tables WHERE table_schema NOT IN ('information_schema','performance_schema','mysql','sys');";
                $dbFlag = '';
            } else {
                $escapedSqlDb = str_replace("'", "''", $dbName);
                $sql = "SELECT VERSION(), (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '{$escapedSqlDb}'), COALESCE((SELECT ROUND(SUM(data_length + index_length) / 1048576, 2) FROM information_schema.tables WHERE table_schema = '{$escapedSqlDb}'), 0);";
                $dbFlag = ' -D ' . $this->posixQuote($dbName);
            }

            $cmd = sprintf(
                'MYSQL_PWD=%s %s --protocol=TCP -h %s -P %d -u %s%s --batch --skip-column-names -e %s',
                $this->posixQuote($dbPassword),
                $clientBin,
                $this->posixQuote($dbHost),
                $dbPort,
                $this->posixQuote($dbUser),
                $dbFlag,
                $this->posixQuote($sql)
            );
        }

        $res = $this->execQuiet($sftp, $cmd, 25);

        if ($res['exit_status'] !== 0) {
            $rawError = trim($res['stderr'] ?: $res['stdout']);
            [$friendlyMsg, $suggestion] = $this->diagnoseDatabaseError($rawError, $dbEngine, $dbHost, $dbPort, $dbUser, $dbName);

            return [
                'ok' => false,
                'message' => $friendlyMsg,
                'details' => $rawError ?: 'El cliente de base de datos finalizó con código ' . $res['exit_status'],
                'suggestion' => $suggestion,
            ];
        }

        $line = trim((string) (preg_split('/\r?\n/', trim($res['stdout']))[0] ?? ''));
        $parts = $dbEngine === 'postgresql' ? explode('|', $line) : explode("\t", $line);

        $version = trim($parts[0] ?? 'Desconocida');
        $tables = isset($parts[1]) && is_numeric(trim($parts[1])) ? (int) trim($parts[1]) : null;
        $sizeMb = isset($parts[2]) && is_numeric(trim($parts[2])) ? (float) trim($parts[2]) : null;

        $dbLabel = ($dbName === '' || $dbName === '*') ? 'todas las bases de datos' : "la base de datos «{$dbName}»";
        $detailsParts = ["Motor: {$version}"];
        if ($tables !== null) {
            $detailsParts[] = "Tablas: {$tables}";
        }
        if ($sizeMb !== null) {
            $detailsParts[] = "Tamaño estimado: {$sizeMb} MB";
        }

        return [
            'ok' => true,
            'message' => "Conexión exitosa con {$dbLabel} en {$dbHost}:{$dbPort}.",
            'details' => implode(' | ', $detailsParts),
            'suggestion' => null,
            'db_version' => $version,
            'table_count' => $tables,
            'size_mb' => $sizeMb,
        ];
    }

    /**
     * Translate raw MariaDB/MySQL/PostgreSQL errors into actionable Spanish troubleshooting guidance.
     *
     * @return array{0: string, 1: string}
     */
    protected function diagnoseDatabaseError(
        string $rawError,
        string $engine,
        string $dbHost,
        int $dbPort,
        string $dbUser,
        string $dbName
    ): array {
        $lower = strtolower($rawError);

        if (str_contains($lower, 'access denied') || str_contains($lower, 'password authentication failed')) {
            return [
                "Acceso denegado para el usuario de base de datos «{$dbUser}».",
                "Verifique el usuario y contraseña de la BD y asegúrese de que «{$dbUser}» tenga permisos sobre «{$dbName}» desde «{$dbHost}» (en MariaDB/MySQL revise GRANT SELECT, LOCK TABLES, SHOW VIEW, TRIGGER, ROUTINES).",
            ];
        }

        if (str_contains($lower, 'unknown database') || (str_contains($lower, 'database') && str_contains($lower, 'does not exist'))) {
            return [
                "La base de datos «{$dbName}» no existe o el usuario no tiene permisos para verla.",
                'Use el botón "Listar BDs" para ver los nombres exactos de las bases de datos disponibles en el servidor.',
            ];
        }

        if (str_contains($lower, "can't connect") || str_contains($lower, 'connection refused') || str_contains($lower, 'could not connect')) {
            return [
                "No se pudo conectar al servidor de base de datos en {$dbHost}:{$dbPort}.",
                "Verifique que el servicio {$engine} esté iniciado en el servidor remoto y que el host (normalmente 127.0.0.1 o localhost) y puerto ({$dbPort}) sean correctos.",
            ];
        }

        if (str_contains($lower, 'unknown host') || str_contains($lower, 'could not translate host name')) {
            return [
                "No se pudo resolver el host de base de datos «{$dbHost}» desde el servidor SSH.",
                'Si la base de datos está en el mismo servidor SSH, utilice 127.0.0.1 como Host de BD.',
            ];
        }

        return [
            "Error al conectar con la base de datos remota «{$dbName}».",
            'Revise el detalle técnico del error mostrado abajo para corregir host, puerto, credenciales o permisos en el servidor remoto.',
        ];
    }

    /**
     * Build safe remote dump shell command embedding the real .sql filename inside .gz headers.
     */
    protected function buildDumpCommand(
        BackupProject $project,
        string $dumpBin,
        ?string $gzipBin,
        bool $useGzip,
        string $remoteTempDir,
        string $remoteSqlFile,
        string $remoteErrFile
    ): string {
        $dbHost = $this->posixQuote($project->db_host);
        $dbPort = (int) $project->db_port;
        $dbUser = $this->posixQuote($project->db_username);
        $dbPassword = $this->posixQuote((string) ($project->db_password ?? ''));
        $remoteDir = $this->posixQuote($remoteTempDir);
        $remoteSql = $this->posixQuote($remoteSqlFile);
        $remoteErr = $this->posixQuote($remoteErrFile);

        if ($project->db_engine === 'postgresql') {
            if ($project->db_name === '*') {
                $dumpBinAll = preg_replace('/pg_dump$/', 'pg_dumpall', $dumpBin) ?: 'pg_dumpall';
                $coreDump = sprintf(
                    'PGPASSWORD=%s %s -h %s -p %d -U %s --no-owner --no-privileges 2>%s',
                    $dbPassword,
                    $dumpBinAll,
                    $dbHost,
                    $dbPort,
                    $dbUser,
                    $remoteErr
                );
            } else {
                $coreDump = sprintf(
                    'PGPASSWORD=%s %s -h %s -p %d -U %s --no-owner --no-privileges %s 2>%s',
                    $dbPassword,
                    $dumpBin,
                    $dbHost,
                    $dbPort,
                    $dbUser,
                    $this->posixQuote($project->db_name),
                    $remoteErr
                );
            }
        } else {
            $targetArg = $project->db_name === '*'
                ? '--all-databases'
                : $this->posixQuote($project->db_name);

            $coreDump = sprintf(
                'MYSQL_PWD=%s %s --protocol=TCP -h %s -P %d -u %s --single-transaction --routines --triggers --quick --hex-blob --default-character-set=utf8mb4 %s 2>%s',
                $dbPassword,
                $dumpBin,
                $dbHost,
                $dbPort,
                $dbUser,
                $targetArg,
                $remoteErr
            );
        }

        if ($useGzip && $gzipBin) {
            // Write named .sql first, then gzip it so the .gz header stores the exact .sql filename & timestamp
            $inner = sprintf('umask 077; mkdir -p %s && %s > %s && %s -f %s', $remoteDir, $coreDump, $remoteSql, $gzipBin, $remoteSql);
            return 'bash -c ' . $this->posixQuote($inner);
        }

        return sprintf('umask 077; mkdir -p %s && %s > %s', $remoteDir, $coreDump, $remoteSql);
    }

    /**
     * @param  array<int, array<string, mixed>>  $steps
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    protected function buildTestResponse(bool $success, string $summary, array $steps, array $meta = []): array
    {
        return [
            'success' => $success,
            'summary' => $summary,
            'steps' => $steps,
            'meta' => $meta,
            'checked_at' => now()->format('d/m/Y h:i:s A'),
        ];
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
