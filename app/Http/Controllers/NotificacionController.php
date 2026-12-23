<?php

namespace App\Http\Controllers;

use App\Models\BackupExecution;
use App\Models\BackupProject;
use App\Models\DriveAccount;
use App\Notifications\SistemaAlertaNotification;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class NotificacionController extends Controller
{
    /**
     * Centro general de notificaciones del usuario autenticado (estilo Apple/iOS Notification Center).
     */
    public function index(Request $request)
    {
        $user = Auth::user();

        $unreadCount = $user->unreadNotifications()->count();
        $totalCount = $user->notifications()->count();
        $readCount = max(0, $totalCount - $unreadCount);

        $grupoCounts = $this->computeGrupoCounts($user);

        $query = $user->notifications();

        $grupo = $request->get('grupo');
        $filtro = $request->get('filtro');

        if (!empty($grupo)) {
            $query->where('data->grupo_clave', $grupo);
            if ($filtro === 'no_leidas') {
                $query->whereNull('read_at');
            } elseif ($filtro === 'leidas') {
                $query->whereNotNull('read_at');
            }
        } else {
            if (empty($filtro)) {
                $filtro = $unreadCount > 0 ? 'no_leidas' : 'todas';
            }

            if ($filtro === 'no_leidas') {
                $query->whereNull('read_at');
            } elseif ($filtro === 'leidas') {
                $query->whereNotNull('read_at');
            }
        }

        // Priorizar siempre las no leídas y luego por fecha descendente
        $query->orderByRaw('read_at IS NULL DESC')->orderBy('created_at', 'desc');

        $notificaciones = $query->paginate(10)->withQueryString();

        return view('notificaciones.index', compact(
            'notificaciones',
            'unreadCount',
            'totalCount',
            'readCount',
            'grupoCounts',
            'filtro',
            'grupo'
        ));
    }

    /**
     * Endpoint API para la campana de notificaciones (Header).
     * Devuelve el conteo de no leídas y las 10 notificaciones no leídas más recientes.
     */
    public function recent(): JsonResponse
    {
        $user = Auth::user();
        if (!$user) {
            return response()->json(['unread_count' => 0, 'notifications' => []]);
        }

        $unreadCount = $user->unreadNotifications()->count();

        $notifications = $user->unreadNotifications()
            ->latest()
            ->take(10)
            ->get()
            ->map(function ($n) {
                $data = $n->data;
                $diff = Carbon::parse($n->created_at)->locale('es')->diffForHumans();

                $grupoClave = $data['grupo_clave'] ?? 'sistema';
                $tipoAlerta = match ($grupoClave) {
                    'respaldo_exitoso' => 'Respaldo Exitoso',
                    'respaldo_error' => 'Respaldo Fallido',
                    'conexion' => 'Conexión SSH/BD',
                    'drive' => 'Google Drive',
                    default => $data['grupo_nombre'] ?? 'Sistema',
                };

                return [
                    'id' => $n->id,
                    'read' => !is_null($n->read_at),
                    'tipo_alerta' => $tipoAlerta,
                    'titulo' => $data['titulo'] ?? 'Nueva Notificación',
                    'mensaje' => $data['mensaje'] ?? '',
                    'grupo_clave' => $grupoClave,
                    'grupo_nombre' => $data['grupo_nombre'] ?? $tipoAlerta,
                    'icono' => $data['icono'] ?? 'ti-bell',
                    'color' => $data['color'] ?? 'primary',
                    'url' => self::normalizarUrl($data['url'] ?? null),
                    'fecha_relativa' => $diff,
                    'created_at' => $n->created_at->format('d/m/Y H:i'),
                ];
            });

        return response()->json([
            'unread_count' => $unreadCount,
            'notifications' => $notifications,
        ]);
    }

    /**
     * Normalizar cualquier URL para que sea siempre relativa in-app.
     */
    public static function normalizarUrl(?string $url): string
    {
        if (empty($url)) {
            return route('notificaciones.index', [], false);
        }

        if (preg_match('#^https?://#i', $url)) {
            $path = parse_url($url, PHP_URL_PATH) ?: '/';
            $query = parse_url($url, PHP_URL_QUERY);
            return $path . ($query ? '?' . $query : '');
        }

        return $url;
    }

    /**
     * Obtener el detalle completo de la operación asociada a una notificación y marcarla como leída.
     */
    public function showDetalle(string $id): JsonResponse
    {
        $user = Auth::user();
        $notif = $user->notifications()->where('id', $id)->first();

        if (!$notif) {
            return response()->json([
                'success' => false,
                'message' => 'Notificación no encontrada.',
            ], 404);
        }

        if (is_null($notif->read_at)) {
            $notif->markAsRead();
        }

        $data = $notif->data;
        $detalles = $data['detalles'] ?? [];

        $executionData = null;
        if (!empty($detalles['execution_id'])) {
            $exec = BackupExecution::with(['project', 'driveAccount', 'triggeredByUser'])
                ->find($detalles['execution_id']);

            if ($exec) {
                $executionData = [
                    'id' => $exec->id,
                    'project_name' => $exec->project?->name ?? ($detalles['proyecto'] ?? 'Proyecto'),
                    'db_engine' => strtoupper((string) ($exec->project?->db_engine ?? '')),
                    'db_name' => $exec->project?->db_name,
                    'trigger_type' => $exec->trigger_type,
                    'triggered_by' => $exec->triggeredByUser?->name ?? 'Planificador Automático',
                    'status' => $exec->status,
                    'status_badge' => $exec->status_badge,
                    'file_name' => $exec->file_name,
                    'formatted_size' => $exec->formatted_size,
                    'duration_seconds' => $exec->duration_seconds,
                    'drive_account_name' => $exec->driveAccount?->name,
                    'drive_web_view_link' => $exec->drive_web_view_link,
                    'email_sent' => $exec->email_sent,
                    'email_recipients' => $exec->email_recipients,
                    'email_error' => $exec->email_error,
                    'started_at' => $exec->started_at?->format('d/m/Y h:i:s A'),
                    'finished_at' => $exec->finished_at?->format('d/m/Y h:i:s A'),
                    'output_log' => $exec->output_log,
                    'error_message' => $exec->error_message,
                ];
            }
        }

        $projectData = null;
        if (!$executionData && !empty($detalles['project_id'])) {
            $project = BackupProject::with('driveAccount')->find($detalles['project_id']);
            if ($project) {
                $projectData = [
                    'id' => $project->id,
                    'name' => $project->name,
                    'db_engine' => strtoupper($project->db_engine),
                    'ssh_host' => "{$project->ssh_host}:{$project->ssh_port}",
                    'db_name' => $project->db_name,
                    'db_host' => "{$project->db_host}:{$project->db_port}",
                    'last_connection_status' => $project->last_connection_status,
                    'last_connection_message' => $project->last_connection_message,
                ];
            }
        }

        $driveData = null;
        if (!empty($detalles['drive_account_id'])) {
            $acc = DriveAccount::find($detalles['drive_account_id']);
            if ($acc) {
                $driveData = [
                    'id' => $acc->id,
                    'name' => $acc->name,
                    'google_email' => $acc->google_email,
                    'default_folder_id' => $acc->default_folder_id,
                    'status' => $acc->status,
                    'status_badge' => $acc->status_badge,
                    'last_test_message' => $acc->last_test_message,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'notificacion' => [
                'id' => $notif->id,
                'titulo' => $data['titulo'] ?? 'Notificación del Sistema',
                'mensaje' => $data['mensaje'] ?? '',
                'grupo_clave' => $data['grupo_clave'] ?? 'sistema',
                'grupo_nombre' => $data['grupo_nombre'] ?? 'Notificación',
                'icono' => $data['icono'] ?? 'ti-bell',
                'color' => $data['color'] ?? 'primary',
                'url' => self::normalizarUrl($data['url'] ?? null),
                'created_at' => $notif->created_at->format('d/m/Y h:i A'),
                'created_diff' => $notif->created_at->locale('es')->diffForHumans(),
                'detalles' => $detalles,
            ],
            'execution' => $executionData,
            'project' => $projectData,
            'drive' => $driveData,
            'unread_count' => $user->unreadNotifications()->count(),
        ]);
    }

    /**
     * Marcar una notificación individual como leída.
     */
    public function markAsRead(Request $request, string $id): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        if ($user) {
            $user->notifications()->where('id', $id)->update(['read_at' => now()]);
        }

        $unreadCount = $user ? $user->unreadNotifications()->count() : 0;

        if ($request->ajax() || $request->wantsJson() || $request->expectsJson()) {
            return response()->json([
                'success' => true,
                'unread_count' => $unreadCount,
            ]);
        }

        return back()->with('success', 'Notificación marcada como leída.');
    }

    /**
     * Marcar todas las notificaciones del usuario como leídas.
     */
    public function markAllAsRead(Request $request): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        if ($user) {
            $user->unreadNotifications()->update(['read_at' => now()]);
        }

        if ($request->ajax() || $request->wantsJson() || $request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Todas las notificaciones han sido marcadas como leídas.',
                'unread_count' => 0,
            ]);
        }

        return back()->with('success', 'Todas las notificaciones han sido marcadas como leídas.');
    }

    /**
     * Eliminar una notificación individual.
     */
    public function destroy(Request $request, string $id): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        $notif = $user->notifications()->where('id', $id)->first();

        if ($notif) {
            $notif->delete();
        }

        if ($request->ajax() || $request->wantsJson()) {
            $unreadCount = $user->unreadNotifications()->count();
            $totalCount = $user->notifications()->count();
            $readCount = max(0, $totalCount - $unreadCount);

            return response()->json([
                'success' => true,
                'message' => 'Notificación eliminada.',
                'unread_count' => $unreadCount,
                'total_count' => $totalCount,
                'read_count' => $readCount,
                'grupo_counts' => $this->computeGrupoCounts($user),
            ]);
        }

        return back()->with('success', 'Notificación eliminada correctamente.');
    }

    /**
     * Limpiar / Eliminar todas las notificaciones de la bandeja.
     */
    public function clearAll(Request $request): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        $user->notifications()->delete();

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Todas las notificaciones han sido eliminadas.',
                'unread_count' => 0,
            ]);
        }

        return back()->with('success', 'Bandeja de notificaciones vaciada correctamente.');
    }

    /**
     * Generar una notificación de prueba para verificar campana, sonido y centro de notificaciones.
     */
    public function simulate(Request $request): JsonResponse|RedirectResponse
    {
        $user = Auth::user();
        $user->notify(new SistemaAlertaNotification(
            titulo: 'Alerta de Prueba del Sistema',
            mensaje: 'El Centro de Notificaciones, la campana en vivo y las alertas de respaldos están funcionando correctamente.',
            grupoClave: 'sistema',
            grupoNombre: 'Sistema',
            icono: 'ti-bell-ringing',
            color: 'primary',
            url: route('respaldos.index', [], false),
            detalles: [
                'origen' => 'Prueba manual desde el Centro de Notificaciones',
                'usuario' => $user->name,
                'fecha' => now()->format('d/m/Y h:i:s A'),
            ]
        ));

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Notificación de prueba enviada.',
                'unread_count' => $user->unreadNotifications()->count(),
            ]);
        }

        return redirect()->route('notificaciones.index')->with('success', 'Notificación de prueba generada correctamente.');
    }

    /**
     * Compute category counts safely across MySQL, MariaDB, and SQLite.
     *
     * @return array<string, int>
     */
    protected function computeGrupoCounts($user): array
    {
        $counts = [
            'respaldo_exitoso' => 0,
            'respaldo_error' => 0,
            'conexion' => 0,
            'drive' => 0,
            'sistema' => 0,
        ];

        foreach ($user->notifications()->get(['data']) as $row) {
            $clave = $row->data['grupo_clave'] ?? 'sistema';
            if (array_key_exists($clave, $counts)) {
                $counts[$clave]++;
            } else {
                $counts['sistema']++;
            }
        }

        return $counts;
    }
}
