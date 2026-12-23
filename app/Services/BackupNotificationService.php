<?php

namespace App\Services;

use App\Models\BackupExecution;
use App\Models\BackupProject;
use App\Models\DriveAccount;
use App\Models\User;
use App\Notifications\SistemaAlertaNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class BackupNotificationService
{
    /**
     * Resolve active admin/developer users (+ optional triggering user) who should receive in-app notifications.
     *
     * @return Collection<int, User>
     */
    protected static function resolveRecipients(?int $extraUserId = null): Collection
    {
        $users = User::where('status', 'Activo')
            ->whereHas('roles', function ($q) {
                $q->whereIn('name', ['Develop', 'Admin']);
            })
            ->get();

        if ($extraUserId) {
            $extra = User::where('id', $extraUserId)->where('status', 'Activo')->first();
            if ($extra && !$users->contains('id', $extra->id)) {
                $users->push($extra);
            }
        }

        if ($users->isEmpty()) {
            $users = User::where('status', 'Activo')->take(10)->get();
        }

        return $users;
    }

    /**
     * Notify successful backup execution.
     */
    public static function notificarRespaldoExitoso(BackupProject $project, BackupExecution $execution): void
    {
        try {
            $recipients = self::resolveRecipients($execution->triggered_by);
            if ($recipients->isEmpty()) {
                return;
            }

            $origen = $execution->trigger_type === 'scheduled' ? 'Automático' : 'Manual';
            $destinos = [];
            if ($execution->drive_file_id) {
                $destinos[] = 'Google Drive';
            }
            if ($execution->email_sent) {
                $destinos[] = 'Correo';
            }
            if ($execution->local_path) {
                $destinos[] = 'Local';
            }
            $destinosStr = !empty($destinos) ? implode(' + ', $destinos) : 'N/A';

            Notification::send($recipients, new SistemaAlertaNotification(
                titulo: "Respaldo Completado: {$project->name}",
                mensaje: "Respaldo {$origen} de «{$project->db_name}» ({$execution->formatted_size}) entregado en {$destinosStr}.",
                grupoClave: 'respaldo_exitoso',
                grupoNombre: 'Respaldos Exitosos',
                icono: 'ti-database-check',
                color: 'success',
                url: route('respaldos.index', ['tab' => 'historial'], false),
                detalles: [
                    'execution_id' => $execution->id,
                    'project_id' => $project->id,
                    'proyecto' => $project->name,
                    'motor' => strtoupper($project->db_engine),
                    'base_de_datos' => $project->db_name,
                    'origen' => $origen,
                    'archivo' => $execution->file_name,
                    'tamano' => $execution->formatted_size,
                    'duracion' => ($execution->duration_seconds ?? 0) . ' seg.',
                    'destinos' => $destinosStr,
                    'drive_url' => $execution->drive_web_view_link,
                    'correo_enviado' => $execution->email_sent ? ($execution->email_recipients ?: 'Sí') : 'No',
                ]
            ));
        } catch (\Throwable $e) {
            Log::warning('Error enviando notificación de respaldo exitoso: ' . $e->getMessage());
        }
    }

    /**
     * Notify failed backup execution.
     */
    public static function notificarRespaldoFallido(BackupProject $project, BackupExecution $execution): void
    {
        try {
            $recipients = self::resolveRecipients($execution->triggered_by);
            if ($recipients->isEmpty()) {
                return;
            }

            $origen = $execution->trigger_type === 'scheduled' ? 'Automático' : 'Manual';

            Notification::send($recipients, new SistemaAlertaNotification(
                titulo: "Respaldo Fallido: {$project->name}",
                mensaje: "El respaldo {$origen} de «{$project->db_name}» falló: " . mb_strimwidth((string) $execution->error_message, 0, 140, '...'),
                grupoClave: 'respaldo_error',
                grupoNombre: 'Respaldos Fallidos',
                icono: 'ti-database-x',
                color: 'danger',
                url: route('respaldos.index', ['tab' => 'historial'], false),
                detalles: [
                    'execution_id' => $execution->id,
                    'project_id' => $project->id,
                    'proyecto' => $project->name,
                    'motor' => strtoupper($project->db_engine),
                    'base_de_datos' => $project->db_name,
                    'origen' => $origen,
                    'error' => $execution->error_message,
                ]
            ));
        } catch (\Throwable $e) {
            Log::warning('Error enviando notificación de respaldo fallido: ' . $e->getMessage());
        }
    }

    /**
     * Notify SSH/DB remote connection error on a project.
     */
    public static function notificarErrorConexion(BackupProject $project, string $resumenError): void
    {
        try {
            $recipients = self::resolveRecipients(auth()->id());
            if ($recipients->isEmpty()) {
                return;
            }

            Notification::send($recipients, new SistemaAlertaNotification(
                titulo: "Error de Conexión SSH/BD: {$project->name}",
                mensaje: mb_strimwidth($resumenError, 0, 160, '...'),
                grupoClave: 'conexion',
                grupoNombre: 'Conexiones SSH/BD',
                icono: 'ti-wifi-off',
                color: 'warning',
                url: route('respaldos.index', [], false),
                detalles: [
                    'project_id' => $project->id,
                    'proyecto' => $project->name,
                    'servidor_ssh' => "{$project->ssh_host}:{$project->ssh_port}",
                    'base_de_datos' => "{$project->db_name} ({$project->db_host}:{$project->db_port})",
                    'detalle' => $resumenError,
                ]
            ));
        } catch (\Throwable $e) {
            Log::warning('Error enviando notificación de error de conexión: ' . $e->getMessage());
        }
    }

    /**
     * Notify Google Drive account connected or error.
     */
    public static function notificarEventoDrive(DriveAccount $account, bool $success, string $mensaje): void
    {
        try {
            $recipients = self::resolveRecipients(auth()->id());
            if ($recipients->isEmpty()) {
                return;
            }

            Notification::send($recipients, new SistemaAlertaNotification(
                titulo: $success
                    ? "Google Drive Conectado: {$account->name}"
                    : "Error en Google Drive: {$account->name}",
                mensaje: $mensaje,
                grupoClave: 'drive',
                grupoNombre: 'Google Drive',
                icono: 'ti-brand-google-drive',
                color: $success ? 'primary' : 'danger',
                url: route('drive.index', [], false),
                detalles: [
                    'drive_account_id' => $account->id,
                    'cuenta' => $account->name,
                    'correo_google' => $account->google_email ?: 'No vinculado',
                    'carpeta_defecto' => $account->default_folder_id ?: 'Raíz de Mi Unidad',
                    'estado' => $success ? 'Conectada' : 'Error',
                ]
            ));
        } catch (\Throwable $e) {
            Log::warning('Error enviando notificación de Google Drive: ' . $e->getMessage());
        }
    }
}
