<?php

namespace App\Http\Controllers\Backups;

use App\Http\Controllers\Controller;
use App\Http\Requests\Backups\StoreBackupProjectRequest;
use App\Http\Requests\Backups\UpdateBackupProjectRequest;
use App\Models\BackupExecution;
use App\Models\BackupProject;
use App\Models\DriveAccount;
use App\Services\BackupNotificationService;
use App\Services\Backups\BackupRunnerService;
use App\Services\Backups\GoogleDriveService;
use App\Services\Backups\SshDatabaseService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class BackupProjectController extends Controller
{
    public function __construct(
        protected SshDatabaseService $sshService,
        protected GoogleDriveService $driveService,
        protected BackupRunnerService $runnerService,
    ) {}

    public function index(Request $request)
    {
        if ($request->get('tab') === 'drive') {
            return redirect()->route('drive.index');
        }

        $activeTab = $request->get('tab', 'proyectos');
        if (!in_array($activeTab, ['proyectos', 'historial', 'programacion'], true)) {
            $activeTab = 'proyectos';
        }

        // Projects query with optional search/filter
        $projectsQuery = BackupProject::with(['driveAccount', 'latestExecution'])
            ->latest('created_at');

        if ($request->filled('search_project')) {
            $term = trim((string) $request->search_project);
            $projectsQuery->where(function ($q) use ($term) {
                $q->where('name', 'like', "%{$term}%")
                    ->orWhere('ssh_host', 'like', "%{$term}%")
                    ->orWhere('db_name', 'like', "%{$term}%")
                    ->orWhere('description', 'like', "%{$term}%");
            });
        }

        $projects = $projectsQuery->get();
        $driveAccounts = DriveAccount::withCount('projects')->latest('created_at')->get();

        // Executions history with filters
        $execQuery = BackupExecution::with(['project', 'driveAccount', 'triggeredByUser'])
            ->latest('created_at');

        if ($request->filled('history_project_id')) {
            $execQuery->where('backup_project_id', (int) $request->history_project_id);
        }
        if ($request->filled('history_status') && $request->history_status !== 'all') {
            $execQuery->where('status', $request->history_status);
        }
        if ($request->filled('history_trigger') && $request->history_trigger !== 'all') {
            $execQuery->where('trigger_type', $request->history_trigger);
        }

        $executions = $execQuery->paginate(15)->withQueryString();

        // Global metrics
        $stats = [
            'total_projects' => BackupProject::count(),
            'active_schedules' => BackupProject::where('is_active', true)->where('schedule_enabled', true)->count(),
            'drive_connected' => DriveAccount::where('status', 'activo')->count(),
            'backups_success_24h' => BackupExecution::where('status', 'success')->where('created_at', '>=', now()->subDay())->count(),
            'backups_failed_24h' => BackupExecution::where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(),
        ];

        $scheduledProjects = BackupProject::with('driveAccount')
            ->where('schedule_enabled', true)
            ->orderBy('next_run_at')
            ->get();

        $lastHeartbeatIso = Cache::get('backup_scheduler_last_heartbeat');
        $lastHeartbeat = $lastHeartbeatIso ? Carbon::parse($lastHeartbeatIso) : null;
        $schedulerOnline = $lastHeartbeat !== null && $lastHeartbeat->greaterThanOrEqualTo(now()->subMinutes(5));

        $phpBinary = PHP_BINARY ?: 'php';
        $artisanPath = base_path('artisan');
        $oauthRedirectUri = route('respaldos.drive.callback');

        return view('backups.index', compact(
            'activeTab',
            'projects',
            'driveAccounts',
            'executions',
            'stats',
            'scheduledProjects',
            'lastHeartbeat',
            'schedulerOnline',
            'phpBinary',
            'artisanPath',
            'oauthRedirectUri'
        ));
    }

    /**
     * Lightweight live status snapshot for real-time row & badge updates without page reload.
     */
    public function statuses(): JsonResponse
    {
        $projects = BackupProject::with('latestExecution')->get()->map(function (BackupProject $p) {
            $exec = $p->latestExecution;
            return [
                'id' => $p->id,
                'last_connection_status' => $p->last_connection_status,
                'last_connection_message' => $p->last_connection_message,
                'last_connection_checked_human' => $p->last_connection_checked_at?->diffForHumans(),
                'schedule_enabled' => $p->schedule_enabled,
                'schedule_summary' => $p->schedule_summary,
                'next_run_short' => $p->next_run_at?->format('d/m H:i'),
                'latest_execution' => $exec ? [
                    'id' => $exec->id,
                    'status' => $exec->status,
                    'status_badge' => $exec->status_badge,
                    'created_at_short' => $exec->created_at->format('d/m H:i'),
                    'drive_web_view_link' => $exec->drive_web_view_link,
                ] : null,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'counts' => [
                'projects' => BackupProject::count(),
                'executions' => BackupExecution::count(),
                'scheduled' => BackupProject::where('schedule_enabled', true)->count(),
            ],
            'projects' => $projects,
        ]);
    }

    public function store(StoreBackupProjectRequest $request): JsonResponse|RedirectResponse
    {
        $data = $this->extractProjectData($request->validated(), true);
        $data['created_by'] = auth()->id();
        $data['updated_by'] = auth()->id();

        $project = new BackupProject($data);
        $project->next_run_at = $project->calculateNextRunAt();
        $project->save();

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Proyecto «{$project->name}» registrado correctamente.",
                'project_id' => $project->id,
            ]);
        }

        return redirect()->route('respaldos.index')->with('success', "Proyecto «{$project->name}» registrado correctamente.");
    }

    public function edit(BackupProject $project): JsonResponse
    {
        return response()->json([
            'project' => [
                'id' => $project->id,
                'name' => $project->name,
                'description' => $project->description,
                'db_engine' => $project->db_engine,
                'ssh_host' => $project->ssh_host,
                'ssh_port' => $project->ssh_port,
                'ssh_username' => $project->ssh_username,
                'ssh_auth_type' => $project->ssh_auth_type,
                'ssh_timeout' => $project->ssh_timeout,
                'has_ssh_password' => filled($project->ssh_password),
                'has_ssh_private_key' => filled($project->ssh_private_key),
                'has_ssh_passphrase' => filled($project->ssh_passphrase),
                'db_host' => $project->db_host,
                'db_port' => $project->db_port,
                'db_name' => $project->db_name,
                'db_username' => $project->db_username,
                'has_db_password' => filled($project->db_password),
                'compress_gzip' => $project->compress_gzip,
                'drive_account_id' => $project->drive_account_id,
                'drive_folder_id' => $project->drive_folder_id,
                'drive_folder_name' => $project->drive_folder_name,
                'send_email' => $project->send_email,
                'email_recipients' => $project->email_recipients,
                'keep_local_copy' => $project->keep_local_copy,
                'retention_count' => $project->retention_count,
                'schedule_enabled' => $project->schedule_enabled,
                'schedule_frequency' => $project->schedule_frequency,
                'schedule_time' => $project->schedule_time,
                'schedule_day_of_week' => $project->schedule_day_of_week,
                'schedule_day_of_month' => $project->schedule_day_of_month,
                'schedule_cron' => $project->schedule_cron,
                'timezone' => $project->timezone,
                'is_active' => $project->is_active,
            ],
        ]);
    }

    public function update(UpdateBackupProjectRequest $request, BackupProject $project): JsonResponse|RedirectResponse
    {
        $data = $this->extractProjectData($request->validated(), false, $project);
        $data['updated_by'] = auth()->id();

        $project->fill($data);
        $project->next_run_at = $project->calculateNextRunAt();
        $project->save();

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Proyecto «{$project->name}» actualizado correctamente.",
            ]);
        }

        return redirect()->route('respaldos.index')->with('success', "Proyecto «{$project->name}» actualizado correctamente.");
    }

    public function destroy(BackupProject $project): JsonResponse|RedirectResponse
    {
        $name = $project->name;
        $project->delete();

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Proyecto «{$name}» eliminado correctamente.",
            ]);
        }

        return redirect()->route('respaldos.index')->with('success', "Proyecto «{$name}» eliminado correctamente.");
    }

    /**
     * Test SSH + remote DB (+ optional Drive) connection directly from the modal form (before saving).
     */
    public function testDraftConnection(Request $request): JsonResponse
    {
        $request->validate([
            'project_id' => ['nullable', 'integer', 'exists:backup_projects,id'],
            'db_engine' => ['required', 'in:mariadb,mysql,postgresql'],
            'ssh_host' => ['required', 'string', 'max:255'],
            'ssh_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'ssh_username' => ['required', 'string', 'max:120'],
            'ssh_auth_type' => ['required', 'in:password,private_key'],
            'ssh_password' => ['nullable', 'string'],
            'ssh_private_key' => ['nullable', 'string'],
            'ssh_passphrase' => ['nullable', 'string'],
            'ssh_timeout' => ['nullable', 'integer', 'min:5', 'max:60'],
            'db_host' => ['required', 'string', 'max:255'],
            'db_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'db_name' => ['nullable', 'string', 'max:150'],
            'db_username' => ['required', 'string', 'max:120'],
            'db_password' => ['nullable', 'string'],
            'drive_account_id' => ['nullable', 'exists:drive_accounts,id'],
            'drive_folder_id' => ['nullable', 'string', 'max:255'],
        ]);

        $existing = $request->filled('project_id') ? BackupProject::find($request->project_id) : null;

        $config = [
            'db_engine' => $request->db_engine,
            'ssh_host' => $request->ssh_host,
            'ssh_port' => (int) $request->ssh_port,
            'ssh_username' => $request->ssh_username,
            'ssh_auth_type' => $request->ssh_auth_type,
            'ssh_password' => $request->filled('ssh_password') ? $request->ssh_password : ($existing?->ssh_password ?? ''),
            'ssh_private_key' => $request->filled('ssh_private_key') ? $request->ssh_private_key : ($existing?->ssh_private_key ?? ''),
            'ssh_passphrase' => $request->filled('ssh_passphrase') ? $request->ssh_passphrase : ($existing?->ssh_passphrase ?? ''),
            'ssh_timeout' => (int) ($request->ssh_timeout ?? 15),
            'db_host' => $request->db_host,
            'db_port' => (int) $request->db_port,
            'db_name' => (string) ($request->db_name ?? ''),
            'db_username' => $request->db_username,
            'db_password' => $request->filled('db_password') ? $request->db_password : ($existing?->db_password ?? ''),
        ];

        $result = $this->sshService->testConnection($config);

        // Si se seleccionó una cuenta de Google Drive, incluir también verificación del paso 5
        if ($result['success'] && $request->filled('drive_account_id')) {
            $driveAccount = DriveAccount::find($request->drive_account_id);
            if ($driveAccount) {
                $driveResult = $this->driveService->testConnection($driveAccount, $request->drive_folder_id ?: null);
                $lastStep = end($driveResult['steps']) ?: null;
                $result['steps'][] = [
                    'step' => 5,
                    'title' => 'Destino Google Drive (' . $driveAccount->name . ')',
                    'status' => $driveResult['success'] ? 'ok' : 'error',
                    'message' => $driveResult['summary'],
                    'details' => $lastStep['details'] ?? null,
                    'suggestion' => $lastStep['suggestion'] ?? null,
                ];
                if (!$driveResult['success']) {
                    $result['success'] = false;
                    $result['summary'] = 'SSH y BD OK, pero falló la verificación de Google Drive: ' . $driveResult['summary'];
                }
            }
        }

        return response()->json($result);
    }

    /**
     * List databases available on the remote server using the form's SSH + DB credentials.
     */
    public function listDatabases(Request $request): JsonResponse
    {
        $request->validate([
            'project_id' => ['nullable', 'integer', 'exists:backup_projects,id'],
            'db_engine' => ['required', 'in:mariadb,mysql,postgresql'],
            'ssh_host' => ['required', 'string', 'max:255'],
            'ssh_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'ssh_username' => ['required', 'string', 'max:120'],
            'ssh_auth_type' => ['required', 'in:password,private_key'],
            'ssh_password' => ['nullable', 'string'],
            'ssh_private_key' => ['nullable', 'string'],
            'ssh_passphrase' => ['nullable', 'string'],
            'db_host' => ['required', 'string', 'max:255'],
            'db_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'db_username' => ['required', 'string', 'max:120'],
            'db_password' => ['nullable', 'string'],
        ]);

        $existing = $request->filled('project_id') ? BackupProject::find($request->project_id) : null;

        $result = $this->sshService->listRemoteDatabases([
            'db_engine' => $request->db_engine,
            'ssh_host' => $request->ssh_host,
            'ssh_port' => (int) $request->ssh_port,
            'ssh_username' => $request->ssh_username,
            'ssh_auth_type' => $request->ssh_auth_type,
            'ssh_password' => $request->filled('ssh_password') ? $request->ssh_password : ($existing?->ssh_password ?? ''),
            'ssh_private_key' => $request->filled('ssh_private_key') ? $request->ssh_private_key : ($existing?->ssh_private_key ?? ''),
            'ssh_passphrase' => $request->filled('ssh_passphrase') ? $request->ssh_passphrase : ($existing?->ssh_passphrase ?? ''),
            'db_host' => $request->db_host,
            'db_port' => (int) $request->db_port,
            'db_username' => $request->db_username,
            'db_password' => $request->filled('db_password') ? $request->db_password : ($existing?->db_password ?? ''),
        ]);

        return response()->json($result);
    }

    /**
     * Test saved project SSH + remote DB (+ Drive) connection and persist diagnostic result.
     */
    public function testProjectConnection(BackupProject $project): JsonResponse
    {
        $project->loadMissing('driveAccount');

        $result = $this->sshService->testConnection([
            'db_engine' => $project->db_engine,
            'ssh_host' => $project->ssh_host,
            'ssh_port' => $project->ssh_port,
            'ssh_username' => $project->ssh_username,
            'ssh_auth_type' => $project->ssh_auth_type,
            'ssh_password' => $project->ssh_password,
            'ssh_private_key' => $project->ssh_private_key,
            'ssh_passphrase' => $project->ssh_passphrase,
            'ssh_timeout' => $project->ssh_timeout,
            'db_host' => $project->db_host,
            'db_port' => $project->db_port,
            'db_name' => $project->db_name,
            'db_username' => $project->db_username,
            'db_password' => $project->db_password,
        ]);

        if ($result['success'] && $project->driveAccount) {
            $driveResult = $this->driveService->testConnection(
                $project->driveAccount,
                $project->effectiveDriveFolderId()
            );
            $lastStep = end($driveResult['steps']) ?: null;
            $result['steps'][] = [
                'step' => 5,
                'title' => 'Destino Google Drive (' . $project->driveAccount->name . ')',
                'status' => $driveResult['success'] ? 'ok' : 'error',
                'message' => $driveResult['summary'],
                'details' => $lastStep['details'] ?? null,
                'suggestion' => $lastStep['suggestion'] ?? null,
            ];
            if (!$driveResult['success']) {
                $result['success'] = false;
                $result['summary'] = 'SSH y BD OK, pero falló la verificación de Google Drive: ' . $driveResult['summary'];
            } elseif (!empty($driveResult['meta']['folder_name']) && filled($project->drive_folder_id)) {
                $project->drive_folder_name = $driveResult['meta']['folder_name'];
            }
        }

        $project->last_connection_checked_at = now();
        $project->last_connection_status = $result['success'] ? 'ok' : 'error';
        $project->last_connection_message = $result['summary'];
        $project->saveQuietly();

        if (!$result['success']) {
            BackupNotificationService::notificarErrorConexion($project, (string) ($result['summary'] ?? 'Error de conexión remota.'));
        }

        return response()->json($result);
    }

    /**
     * Execute an immediate manual backup for a project.
     */
    public function runManual(BackupProject $project): JsonResponse
    {
        @set_time_limit(0);

        $execution = $this->runnerService->run($project, 'manual', auth()->id());

        return response()->json([
            'success' => $execution->status === 'success',
            'message' => $execution->status === 'success'
                ? "Respaldo completado correctamente ({$execution->file_name} — {$execution->formatted_size})."
                : ($execution->error_message ?: 'El respaldo falló durante su ejecución.'),
            'execution' => [
                'id' => $execution->id,
                'status' => $execution->status,
                'status_badge' => $execution->status_badge,
                'created_at_short' => $execution->created_at->format('d/m H:i'),
                'file_name' => $execution->file_name,
                'formatted_size' => $execution->formatted_size,
                'duration_seconds' => $execution->duration_seconds,
                'drive_web_view_link' => $execution->drive_web_view_link,
                'email_sent' => $execution->email_sent,
                'email_recipients' => $execution->email_recipients,
                'email_error' => $execution->email_error,
                'output_log' => $execution->output_log,
                'error_message' => $execution->error_message,
            ],
        ], $execution->status === 'success' ? 200 : 422);
    }

    /**
     * Quickly toggle automatic scheduled backup on/off for a project.
     */
    public function toggleSchedule(BackupProject $project): JsonResponse
    {
        $project->schedule_enabled = !$project->schedule_enabled;
        $project->next_run_at = $project->calculateNextRunAt();
        $project->updated_by = auth()->id();
        $project->save();

        return response()->json([
            'success' => true,
            'schedule_enabled' => $project->schedule_enabled,
            'schedule_summary' => $project->schedule_summary,
            'next_run_at' => $project->next_run_at?->format('d/m/Y h:i A'),
            'message' => $project->schedule_enabled
                ? "Programación automática activada ({$project->schedule_summary})."
                : 'Programación automática pausada (solo ejecución manual).',
        ]);
    }

    /**
     * Trigger scheduler evaluation from UI (for verifying scheduled tasks).
     */
    public function runSchedulerTick(): JsonResponse
    {
        @set_time_limit(0);

        $exitCode = Artisan::call('backups:run-scheduled');
        $output = trim(Artisan::output());

        return response()->json([
            'success' => $exitCode === 0,
            'message' => $exitCode === 0
                ? 'Evaluación del planificador completada correctamente.'
                : 'El planificador terminó con errores en uno o más respaldos.',
            'output' => $output,
        ]);
    }

    /**
     * Download ready-to-use Windows .bat script for Windows Task Scheduler.
     */
    public function downloadWindowsTaskScript(): Response
    {
        $php = PHP_BINARY ?: 'php';
        $basePath = base_path();
        $script = "@echo off\r\n"
            . "cd /d \"{$basePath}\"\r\n"
            . "\"{$php}\" artisan schedule:run >> \"{$basePath}\\storage\\logs\\backup-scheduler.log\" 2>&1\r\n";

        return response($script, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="ejecutar_respaldos_programados.bat"',
        ]);
    }

    /**
     * Normalize validated payload preserving existing encrypted secrets on update when left blank.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function extractProjectData(array $validated, bool $isCreate, ?BackupProject $existing = null): array
    {
        $data = [
            'name' => trim($validated['name']),
            'description' => $validated['description'] ?? null,
            'db_engine' => $validated['db_engine'],
            'ssh_host' => $this->sshService->normalizeHost($validated['ssh_host']),
            'ssh_port' => (int) $validated['ssh_port'],
            'ssh_username' => trim($validated['ssh_username']),
            'ssh_auth_type' => $validated['ssh_auth_type'],
            'ssh_timeout' => (int) ($validated['ssh_timeout'] ?? 15),
            'db_host' => $this->sshService->normalizeHost($validated['db_host']),
            'db_port' => (int) $validated['db_port'],
            'db_name' => trim($validated['db_name']),
            'db_username' => trim($validated['db_username']),
            'compress_gzip' => filter_var($validated['compress_gzip'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'drive_account_id' => !empty($validated['drive_account_id']) ? (int) $validated['drive_account_id'] : null,
            'drive_folder_id' => filled($validated['drive_folder_id'] ?? null) ? trim($validated['drive_folder_id']) : null,
            'drive_folder_name' => filled($validated['drive_folder_name'] ?? null) ? trim($validated['drive_folder_name']) : null,
            'send_email' => filter_var($validated['send_email'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'email_recipients' => filled($validated['email_recipients'] ?? null) ? trim($validated['email_recipients']) : null,
            'keep_local_copy' => filter_var($validated['keep_local_copy'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'retention_count' => (int) ($validated['retention_count'] ?? 7),
            'schedule_enabled' => filter_var($validated['schedule_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'schedule_frequency' => $validated['schedule_frequency'],
            'schedule_time' => ($validated['schedule_time'] ?? null) ?: '02:00',
            'schedule_day_of_week' => $validated['schedule_day_of_week'] ?? null,
            'schedule_day_of_month' => $validated['schedule_day_of_month'] ?? null,
            'schedule_cron' => filled($validated['schedule_cron'] ?? null) ? trim($validated['schedule_cron']) : null,
            'timezone' => ($validated['timezone'] ?? null) ?: config('app.timezone', 'America/Caracas'),
            'is_active' => filter_var($validated['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ];

        // Credenciales sensibles: en actualización, solo sobreescribir si se envió un nuevo valor
        foreach (['ssh_password', 'ssh_private_key', 'ssh_passphrase', 'db_password'] as $secretField) {
            if ($isCreate) {
                $data[$secretField] = $validated[$secretField] ?? null;
            } elseif (array_key_exists($secretField, $validated) && filled($validated[$secretField])) {
                $data[$secretField] = $validated[$secretField];
            } elseif ($existing) {
                $data[$secretField] = $existing->{$secretField};
            }
        }

        return $data;
    }
}
