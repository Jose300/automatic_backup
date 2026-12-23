<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupExecution extends Model
{
    protected $fillable = [
        'backup_project_id',
        'triggered_by',
        'trigger_type',
        'status',
        'file_name',
        'file_size_bytes',
        'local_path',
        'drive_account_id',
        'drive_folder_id',
        'drive_file_id',
        'drive_web_view_link',
        'email_sent',
        'email_recipients',
        'email_error',
        'started_at',
        'finished_at',
        'duration_seconds',
        'output_log',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'file_size_bytes' => 'integer',
            'duration_seconds' => 'integer',
            'email_sent' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(BackupProject::class, 'backup_project_id');
    }

    public function triggeredByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }

    public function driveAccount(): BelongsTo
    {
        return $this->belongsTo(DriveAccount::class, 'drive_account_id');
    }

    public function getFormattedSizeAttribute(): string
    {
        $bytes = (int) ($this->file_size_bytes ?? 0);
        if ($bytes <= 0) {
            return '—';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = (int) floor(log($bytes, 1024));
        $power = min($power, count($units) - 1);

        return number_format($bytes / (1024 ** $power), $power === 0 ? 0 : 2) . ' ' . $units[$power];
    }

    public function getStatusBadgeAttribute(): array
    {
        return match ($this->status) {
            'success' => ['class' => 'bg-green-lt text-green', 'label' => 'Completado', 'icon' => 'ti-circle-check'],
            'failed' => ['class' => 'bg-red-lt text-red', 'label' => 'Fallido', 'icon' => 'ti-alert-circle'],
            'running' => ['class' => 'bg-blue-lt text-blue', 'label' => 'En ejecución', 'icon' => 'ti-loader'],
            default => ['class' => 'bg-yellow-lt text-yellow', 'label' => 'Pendiente', 'icon' => 'ti-clock'],
        };
    }
}
