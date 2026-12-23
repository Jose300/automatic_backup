<?php

namespace App\Services\Backups;

use App\Models\BackupExecution;
use App\Models\BackupProject;
use App\Services\AuditService;
use App\Services\ErrorLogService;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

class BackupRunnerService
{
    public function __construct(
        protected SshDatabaseService $sshService,
        protected GoogleDriveService $driveService,
    ) {}

    /**
     * Execute a full backup cycle (SSH Dump -> Download -> Google Drive Upload -> Retention Cleanup).
     */
    public function run(BackupProject $project, string $triggerType = 'manual', ?int $triggeredByUserId = null): BackupExecution
    {
        $startedAt = now();
        $logs = [];

        $appendLog = function (string $message) use (&$logs): void {
            $logs[] = '[' . now()->format('Y-m-d H:i:s') . '] ' . $message;
        };

        $project->loadMissing('driveAccount');

        $execution = BackupExecution::create([
            'backup_project_id' => $project->id,
            'triggered_by' => $triggeredByUserId,
            'trigger_type' => $triggerType,
            'status' => 'running',
            'drive_account_id' => $project->drive_account_id,
            'drive_folder_id' => $project->effectiveDriveFolderId(),
            'started_at' => $startedAt,
        ]);

        $project->updateQuietly([
            'last_run_status' => 'running',
        ]);

        $localFilePath = null;

        try {
            $appendLog("Inicio de respaldo ({$triggerType}) para el proyecto «{$project->name}».");

            if (!$project->driveAccount && !$project->keep_local_copy) {
                throw new RuntimeException(
                    'El proyecto no tiene configurada una cuenta de Google Drive ni copia local habilitada. Configure una cuenta de Google Drive destino antes de ejecutar el respaldo.'
                );
            }

            if ($project->driveAccount && !$project->driveAccount->isAuthorized()) {
                throw new RuntimeException(
                    "La cuenta de Google Drive «{$project->driveAccount->name}» no está autorizada. Conéctela mediante OAuth 2.0 en la pestaña Cuentas Google Drive."
                );
            }

            // 1. Crear volcado remoto por SSH y descargar temporalmente
            $localDir = storage_path("app/private/backups/project_{$project->id}");
            $dump = $this->sshService->createDumpAndDownload($project, $localDir, $appendLog);
            $localFilePath = $dump['file_path'];

            $execution->update([
                'file_name' => $dump['file_name'],
                'file_size_bytes' => $dump['size_bytes'],
                'local_path' => $project->keep_local_copy ? $localFilePath : null,
                'output_log' => implode("\n", $logs),
            ]);

            // 2. Subir a Google Drive si está configurado
            $driveFileId = null;
            $driveWebViewLink = null;
            $targetFolderId = $project->effectiveDriveFolderId();

            if ($project->driveAccount) {
                $uploaded = $this->driveService->uploadFile(
                    $project->driveAccount,
                    $localFilePath,
                    $dump['file_name'],
                    $targetFolderId,
                    $appendLog
                );

                $driveFileId = $uploaded['id'];
                $driveWebViewLink = $uploaded['webViewLink'];
            }

            // 3. Limpiar archivo local temporal si no se solicitó copia local
            if (!$project->keep_local_copy && $localFilePath && File::exists($localFilePath)) {
                File::delete($localFilePath);
                $appendLog('Archivo temporal local eliminado tras confirmación de subida a Google Drive.');
            } elseif ($project->keep_local_copy) {
                $appendLog("Copia local resguardada en almacenamiento privado del servidor.");
            }

            $finishedAt = now();
            $duration = max(1, (int) $startedAt->diffInSeconds($finishedAt));
            $appendLog("Respaldo finalizado exitosamente en {$duration} segundo(s).");

            $execution->update([
                'status' => 'success',
                'drive_file_id' => $driveFileId,
                'drive_web_view_link' => $driveWebViewLink,
                'finished_at' => $finishedAt,
                'duration_seconds' => $duration,
                'output_log' => implode("\n", $logs),
                'error_message' => null,
            ]);

            // 4. Aplicar política de retención si retention_count > 0
            if ($project->retention_count > 0) {
                $this->applyRetentionPolicy($project, $appendLog);
                $execution->update(['output_log' => implode("\n", $logs)]);
            }

            $project->updateQuietly([
                'last_run_at' => $finishedAt,
                'last_run_status' => 'success',
                'next_run_at' => $project->calculateNextRunAt($finishedAt),
            ]);

            AuditService::log([
                'modulo' => 'Respaldos BD',
                'tabla' => 'backup_executions',
                'accion' => 'EJECUTAR_RESPALDO',
                'registro_id' => $execution->id,
                'registro_codigo' => (string) $execution->id,
                'registro_nombre' => "{$project->name} ({$dump['file_name']})",
                'data_nueva' => [
                    'trigger_type' => $triggerType,
                    'status' => 'success',
                    'file_name' => $dump['file_name'],
                    'file_size_bytes' => $dump['size_bytes'],
                    'drive_file_id' => $driveFileId,
                ],
            ]);

            return $execution->fresh(['project', 'driveAccount', 'triggeredByUser']);
        } catch (Throwable $e) {
            if ($localFilePath && !$project->keep_local_copy && File::exists($localFilePath)) {
                @File::delete($localFilePath);
            }

            $finishedAt = now();
            $duration = max(1, (int) $startedAt->diffInSeconds($finishedAt));
            $appendLog('ERROR: ' . $e->getMessage());

            $execution->update([
                'status' => 'failed',
                'finished_at' => $finishedAt,
                'duration_seconds' => $duration,
                'output_log' => implode("\n", $logs),
                'error_message' => $e->getMessage(),
            ]);

            $project->updateQuietly([
                'last_run_at' => $finishedAt,
                'last_run_status' => 'failed',
                'next_run_at' => $project->calculateNextRunAt($finishedAt),
            ]);

            ErrorLogService::capture($e, 'ERROR', [
                'modulo' => 'Respaldos BD',
                'backup_project_id' => $project->id,
                'backup_project_name' => $project->name,
                'execution_id' => $execution->id,
                'trigger_type' => $triggerType,
            ]);

            return $execution->fresh(['project', 'driveAccount', 'triggeredByUser']);
        }
    }

    /**
     * Remove older backup artifacts exceeding the configured retention_count.
     *
     * @param  callable(string): void  $appendLog
     */
    protected function applyRetentionPolicy(BackupProject $project, callable $appendLog): void
    {
        $retention = (int) $project->retention_count;
        if ($retention <= 0) {
            return;
        }

        $oldExecutions = BackupExecution::where('backup_project_id', $project->id)
            ->where('status', 'success')
            ->where(function ($q) {
                $q->whereNotNull('drive_file_id')->orWhereNotNull('local_path');
            })
            ->latest('created_at')
            ->skip($retention)
            ->take(50)
            ->get();

        foreach ($oldExecutions as $old) {
            $cleaned = false;
            if ($old->drive_file_id && $project->driveAccount) {
                if ($this->driveService->deleteFile($project->driveAccount, $old->drive_file_id)) {
                    $old->drive_file_id = null;
                    $old->drive_web_view_link = null;
                    $cleaned = true;
                }
            }

            if ($old->local_path && File::exists($old->local_path)) {
                File::delete($old->local_path);
                $old->local_path = null;
                $cleaned = true;
            }

            if ($cleaned) {
                $old->save();
                $appendLog("Retención aplicada: respaldo antiguo «{$old->file_name}» depurado.");
            }
        }
    }
}
