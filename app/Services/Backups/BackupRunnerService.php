<?php

namespace App\Services\Backups;

use App\Mail\DatabaseBackupMail;
use App\Models\BackupExecution;
use App\Models\BackupProject;
use App\Services\AuditService;
use App\Services\BackupNotificationService;
use App\Services\ErrorLogService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class BackupRunnerService
{
    /**
     * Maximum attachment size for SMTP/Gmail email delivery (20 MB).
     */
    protected const MAX_EMAIL_ATTACHMENT_BYTES = 20 * 1024 * 1024;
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

            $emailRecipients = $project->send_email ? $project->parsedEmailRecipients() : [];
            $hasDrive = $project->driveAccount !== null;
            $hasEmail = $project->send_email && count($emailRecipients) > 0;
            $hasLocal = (bool) $project->keep_local_copy;

            if (!$hasDrive && !$hasEmail && !$hasLocal) {
                throw new RuntimeException(
                    'El proyecto no tiene configurado ningún destino de entrega (Google Drive, Correo Electrónico o Copia Local). Configure al menos uno antes de ejecutar el respaldo.'
                );
            }

            if ($hasDrive && !$project->driveAccount->isAuthorized()) {
                throw new RuntimeException(
                    "La cuenta de Google Drive «{$project->driveAccount->name}» no está autorizada. Conéctela mediante OAuth 2.0 en la sección Google Drive."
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

            if ($hasDrive) {
                $uploaded = $this->driveService->uploadFile(
                    $project->driveAccount,
                    $localFilePath,
                    $dump['file_name'],
                    $targetFolderId,
                    $appendLog
                );

                $driveFileId = $uploaded['id'];
                $driveWebViewLink = $uploaded['webViewLink'];

                $execution->update([
                    'drive_file_id' => $driveFileId,
                    'drive_web_view_link' => $driveWebViewLink,
                ]);
            }

            // 3. Enviar por correo electrónico si está habilitado
            $emailSent = false;
            $emailError = null;
            $recipientsStr = $hasEmail ? implode(', ', $emailRecipients) : null;

            if ($hasEmail) {
                $fileSize = (int) $dump['size_bytes'];
                $attachSkippedForSize = $fileSize > self::MAX_EMAIL_ATTACHMENT_BYTES;

                if ($attachSkippedForSize && !$hasDrive) {
                    throw new RuntimeException(
                        sprintf(
                            'El archivo de respaldo (%s) supera el límite de 20 MB para enviarse adjunto por correo electrónico. Active la compresión GZIP o agregue Google Drive como destino para respaldos grandes.',
                            $execution->formatted_size
                        )
                    );
                }

                $attachmentPath = $attachSkippedForSize ? null : $localFilePath;
                $appendLog(
                    $attachSkippedForSize
                        ? "Archivo > 20 MB: enviando correo con enlace de Google Drive a {$recipientsStr}..."
                        : "Enviando respaldo adjunto por correo electrónico a {$recipientsStr}..."
                );

                try {
                    Mail::to($emailRecipients)->send(new DatabaseBackupMail(
                        project: $project,
                        execution: $execution->fresh(),
                        attachmentPath: $attachmentPath,
                        attachmentName: $dump['file_name'],
                        attachmentSkippedForSize: $attachSkippedForSize,
                    ));
                    $emailSent = true;
                    $appendLog("Correo electrónico enviado correctamente a {$recipientsStr}.");
                } catch (Throwable $mailEx) {
                    $emailError = $mailEx->getMessage();
                    $appendLog("Error al enviar correo electrónico: {$emailError}");
                    // Si el correo era el único destino remoto (sin Drive), fallar la ejecución
                    if (!$hasDrive) {
                        throw new RuntimeException("Falló el envío del respaldo por correo electrónico: {$emailError}", 0, $mailEx);
                    }
                }
            }

            // 4. Limpiar archivo local temporal si no se solicitó copia local
            if (!$project->keep_local_copy && $localFilePath && File::exists($localFilePath)) {
                File::delete($localFilePath);
                $appendLog('Archivo temporal local eliminado tras completar la entrega.');
            } elseif ($project->keep_local_copy) {
                $appendLog('Copia local resguardada en almacenamiento privado del servidor.');
            }

            $finishedAt = now();
            $duration = max(1, (int) $startedAt->diffInSeconds($finishedAt));
            $appendLog("Respaldo finalizado exitosamente en {$duration} segundo(s).");

            $execution->update([
                'status' => 'success',
                'drive_file_id' => $driveFileId,
                'drive_web_view_link' => $driveWebViewLink,
                'email_sent' => $emailSent,
                'email_recipients' => $recipientsStr,
                'email_error' => $emailError,
                'finished_at' => $finishedAt,
                'duration_seconds' => $duration,
                'output_log' => implode("\n", $logs),
                'error_message' => null,
            ]);

            // 5. Aplicar política de retención si retention_count > 0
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
                    'email_sent' => $emailSent,
                    'email_recipients' => $recipientsStr,
                ],
            ]);

            $freshExecution = $execution->fresh(['project', 'driveAccount', 'triggeredByUser']);
            BackupNotificationService::notificarRespaldoExitoso($project, $freshExecution);

            return $freshExecution;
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

            $failedExecution = $execution->fresh(['project', 'driveAccount', 'triggeredByUser']);
            BackupNotificationService::notificarRespaldoFallido($project, $failedExecution);

            return $failedExecution;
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
