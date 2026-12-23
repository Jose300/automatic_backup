<?php

namespace App\Http\Controllers\Backups;

use App\Http\Controllers\Controller;
use App\Models\BackupExecution;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\File;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupExecutionController extends Controller
{
    public function show(BackupExecution $execution): JsonResponse
    {
        $execution->load(['project', 'driveAccount', 'triggeredByUser']);

        return response()->json([
            'id' => $execution->id,
            'project_name' => $execution->project?->name ?? 'Proyecto eliminado',
            'db_engine' => $execution->project?->db_engine,
            'db_name' => $execution->project?->db_name,
            'trigger_type' => $execution->trigger_type,
            'triggered_by' => $execution->triggeredByUser?->name ?? 'Planificador Automático',
            'status' => $execution->status,
            'status_badge' => $execution->status_badge,
            'file_name' => $execution->file_name,
            'formatted_size' => $execution->formatted_size,
            'duration_seconds' => $execution->duration_seconds,
            'drive_account_name' => $execution->driveAccount?->name,
            'drive_folder_id' => $execution->drive_folder_id,
            'drive_file_id' => $execution->drive_file_id,
            'drive_web_view_link' => $execution->drive_web_view_link,
            'email_sent' => $execution->email_sent,
            'email_recipients' => $execution->email_recipients,
            'email_error' => $execution->email_error,
            'has_local_copy' => filled($execution->local_path) && File::exists($execution->local_path),
            'download_url' => route('respaldos.ejecuciones.download', $execution),
            'started_at' => $execution->started_at?->format('d/m/Y h:i:s A'),
            'finished_at' => $execution->finished_at?->format('d/m/Y h:i:s A'),
            'output_log' => $execution->output_log,
            'error_message' => $execution->error_message,
        ]);
    }

    public function downloadLocal(BackupExecution $execution): BinaryFileResponse|RedirectResponse
    {
        if (!filled($execution->local_path) || !File::exists($execution->local_path)) {
            return redirect()
                ->route('respaldos.index', ['tab' => 'historial'])
                ->with('warning', 'No existe una copia local disponible para este respaldo (consulte el enlace en Google Drive).');
        }

        return response()->download($execution->local_path, $execution->file_name ?: basename($execution->local_path));
    }

    public function destroy(BackupExecution $execution): JsonResponse|RedirectResponse
    {
        if (filled($execution->local_path) && File::exists($execution->local_path)) {
            @File::delete($execution->local_path);
        }

        $execution->delete();

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Registro de ejecución eliminado del historial.',
            ]);
        }

        return redirect()
            ->route('respaldos.index', ['tab' => 'historial'])
            ->with('success', 'Registro de ejecución eliminado del historial.');
    }
}
