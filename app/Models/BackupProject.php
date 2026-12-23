<?php

namespace App\Models;

use App\Traits\Auditable;
use Carbon\Carbon;
use Cron\CronExpression;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class BackupProject extends Model
{
    use Auditable;

    protected string $auditModule = 'Respaldos BD';

    protected $fillable = [
        'name',
        'description',
        'db_engine',
        'ssh_host',
        'ssh_port',
        'ssh_username',
        'ssh_auth_type',
        'ssh_password',
        'ssh_private_key',
        'ssh_passphrase',
        'ssh_timeout',
        'db_host',
        'db_port',
        'db_name',
        'db_username',
        'db_password',
        'compress_gzip',
        'drive_account_id',
        'drive_folder_id',
        'drive_folder_name',
        'send_email',
        'email_recipients',
        'keep_local_copy',
        'retention_count',
        'schedule_enabled',
        'schedule_frequency',
        'schedule_time',
        'schedule_day_of_week',
        'schedule_day_of_month',
        'schedule_cron',
        'timezone',
        'next_run_at',
        'last_run_at',
        'last_run_status',
        'is_active',
        'last_connection_checked_at',
        'last_connection_status',
        'last_connection_message',
        'created_by',
        'updated_by',
    ];

    protected $hidden = [
        'ssh_password',
        'ssh_private_key',
        'ssh_passphrase',
        'db_password',
    ];

    protected function casts(): array
    {
        return [
            'ssh_port' => 'integer',
            'ssh_timeout' => 'integer',
            'db_port' => 'integer',
            'retention_count' => 'integer',
            'schedule_day_of_week' => 'integer',
            'schedule_day_of_month' => 'integer',
            'compress_gzip' => 'boolean',
            'send_email' => 'boolean',
            'keep_local_copy' => 'boolean',
            'schedule_enabled' => 'boolean',
            'is_active' => 'boolean',
            'ssh_password' => 'encrypted',
            'ssh_private_key' => 'encrypted',
            'ssh_passphrase' => 'encrypted',
            'db_password' => 'encrypted',
            'next_run_at' => 'datetime',
            'last_run_at' => 'datetime',
            'last_connection_checked_at' => 'datetime',
        ];
    }

    public function driveAccount(): BelongsTo
    {
        return $this->belongsTo(DriveAccount::class, 'drive_account_id');
    }

    public function executions(): HasMany
    {
        return $this->hasMany(BackupExecution::class, 'backup_project_id')->latest('created_at');
    }

    public function latestExecution(): HasOne
    {
        return $this->hasOne(BackupExecution::class, 'backup_project_id')->latestOfMany();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function effectiveDriveFolderId(): ?string
    {
        if (filled($this->drive_folder_id)) {
            return trim($this->drive_folder_id);
        }

        if ($this->driveAccount && filled($this->driveAccount->default_folder_id)) {
            return trim($this->driveAccount->default_folder_id);
        }

        return null;
    }

    /**
     * Parse configured comma/semicolon-separated recipient emails.
     *
     * @return array<int, string>
     */
    public function parsedEmailRecipients(): array
    {
        if (!filled($this->email_recipients)) {
            return [];
        }

        $parts = preg_split('/[,;\s]+/', (string) $this->email_recipients) ?: [];

        return array_values(array_unique(array_filter(
            array_map('trim', $parts),
            fn (string $email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        )));
    }

    public function getEngineMetaAttribute(): array
    {
        return match ($this->db_engine) {
            'mysql' => ['label' => 'MySQL', 'class' => 'bg-blue-lt text-blue'],
            'postgresql' => ['label' => 'PostgreSQL', 'class' => 'bg-indigo-lt text-indigo'],
            default => ['label' => 'MariaDB', 'class' => 'bg-azure-lt text-azure'],
        };
    }

    public function getScheduleSummaryAttribute(): string
    {
        if (!$this->schedule_enabled) {
            return 'Solo manual';
        }

        $time = $this->schedule_time ?: '02:00';
        $days = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];

        return match ($this->schedule_frequency) {
            'weekly' => sprintf('Semanal (%s a las %s)', $days[$this->schedule_day_of_week ?? 0] ?? 'Domingo', $time),
            'monthly' => sprintf('Mensual (Día %d a las %s)', $this->schedule_day_of_month ?? 1, $time),
            'custom_cron' => 'Cron: ' . ($this->schedule_cron ?: '0 2 * * *'),
            default => sprintf('Diario a las %s', $time),
        };
    }

    /**
     * Build standard 5-field cron expression for this project's schedule.
     */
    public function toCronExpression(): string
    {
        if ($this->schedule_frequency === 'custom_cron' && filled($this->schedule_cron)) {
            return trim($this->schedule_cron);
        }

        [$hour, $minute] = array_pad(explode(':', $this->schedule_time ?: '02:00'), 2, '00');
        $hour = max(0, min(23, (int) $hour));
        $minute = max(0, min(59, (int) $minute));

        return match ($this->schedule_frequency) {
            'weekly' => sprintf('%d %d * * %d', $minute, $hour, max(0, min(6, (int) ($this->schedule_day_of_week ?? 0)))),
            'monthly' => sprintf('%d %d %d * *', $minute, $hour, max(1, min(28, (int) ($this->schedule_day_of_month ?? 1)))),
            default => sprintf('%d %d * * *', $minute, $hour),
        };
    }

    /**
     * Calculate next execution timestamp based on schedule and timezone.
     */
    public function calculateNextRunAt(?Carbon $reference = null): ?Carbon
    {
        if (!$this->is_active || !$this->schedule_enabled) {
            return null;
        }

        $tz = $this->timezone ?: config('app.timezone', 'America/Caracas');
        $now = ($reference ? $reference->copy() : Carbon::now())->setTimezone($tz);
        $cronStr = $this->toCronExpression();

        if (!CronExpression::isValidExpression($cronStr)) {
            return null;
        }

        $cron = new CronExpression($cronStr);
        $next = Carbon::instance($cron->getNextRunDate($now->toDateTime(), 0, false, $tz));

        return $next->setTimezone(config('app.timezone', 'America/Caracas'));
    }
}
