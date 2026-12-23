<?php

namespace App\Console\Commands;

use App\Models\BackupProject;
use App\Services\Backups\BackupRunnerService;
use Illuminate\Console\Command;

class RunProjectBackupCommand extends Command
{
    protected $signature = 'backups:run {project : ID del proyecto de respaldo}';

    protected $description = 'Ejecuta el respaldo de base de datos de un proyecto específico';

    public function handle(BackupRunnerService $runner): int
    {
        $projectId = (int) $this->argument('project');
        $project = BackupProject::with('driveAccount')->find($projectId);

        if (!$project) {
            $this->error("No se encontró el proyecto de respaldo con ID {$projectId}.");
            return self::FAILURE;
        }

        $this->info("Iniciando respaldo para «{$project->name}» ({$project->db_engine}: {$project->db_name})...");
        $execution = $runner->run($project, 'scheduled', null);

        if ($execution->status === 'success') {
            $this->info("Respaldo completado: {$execution->file_name} ({$execution->formatted_size})");
            if ($execution->drive_web_view_link) {
                $this->line("Google Drive: {$execution->drive_web_view_link}");
            }
            return self::SUCCESS;
        }

        $this->error("El respaldo falló: {$execution->error_message}");
        return self::FAILURE;
    }
}
