<?php

namespace App\Console\Commands;

use App\Models\BackupExecution;
use App\Models\BackupProject;
use App\Services\Backups\BackupRunnerService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class RunScheduledBackupsCommand extends Command
{
    protected $signature = 'backups:run-scheduled {--force : Ejecutar inmediatamente todos los proyectos con programación activa}';

    protected $description = 'Evalúa y ejecuta las tareas programadas de respaldo de bases de datos vencidas';

    public function handle(BackupRunnerService $runner): int
    {
        // Registrar latido del planificador para monitoreo en la interfaz web
        Cache::forever('backup_scheduler_last_heartbeat', now()->toIso8601String());

        $now = now();
        $force = (bool) $this->option('force');

        $projects = BackupProject::with('driveAccount')
            ->where('is_active', true)
            ->where('schedule_enabled', true)
            ->get();

        if ($projects->isEmpty()) {
            $this->info('No hay proyectos activos con respaldo automático programado.');
            return self::SUCCESS;
        }

        $executed = 0;
        $failed = 0;

        foreach ($projects as $project) {
            if (!$project->next_run_at) {
                $next = $project->calculateNextRunAt($now);
                $project->updateQuietly(['next_run_at' => $next]);
                if (!$force) {
                    continue;
                }
            }

            if (!$force && $project->next_run_at && $project->next_run_at->isFuture()) {
                continue;
            }

            // Evitar solapamiento si ya hay una ejecución activa en la última hora
            $alreadyRunning = BackupExecution::where('backup_project_id', $project->id)
                ->where('status', 'running')
                ->where('started_at', '>=', now()->subHour())
                ->exists();

            if ($alreadyRunning) {
                $this->warn("Omitiendo «{$project->name}»: ya existe un respaldo en ejecución.");
                continue;
            }

            $this->info("Ejecutando respaldo programado: [{$project->id}] {$project->name}...");
            $execution = $runner->run($project, 'scheduled', null);
            $executed++;

            if ($execution->status === 'success') {
                $this->info("  ✓ Completado ({$execution->file_name} | {$execution->formatted_size})");
            } else {
                $failed++;
                $this->error("  ✗ Fallido: {$execution->error_message}");
            }
        }

        $this->info("Proceso finalizado. Ejecutados: {$executed}, Fallidos: {$failed}.");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
