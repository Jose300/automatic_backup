<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DriveAccount extends Model
{
    use Auditable;

    protected string $auditModule = 'Respaldos BD - Google Drive';

    protected $fillable = [
        'name',
        'google_email',
        'client_id',
        'client_secret',
        'refresh_token',
        'access_token',
        'token_expires_at',
        'default_folder_id',
        'default_folder_name',
        'status',
        'last_tested_at',
        'last_test_status',
        'last_test_message',
        'created_by',
        'updated_by',
    ];

    protected $hidden = [
        'client_id',
        'client_secret',
        'refresh_token',
        'access_token',
    ];

    protected function casts(): array
    {
        return [
            'client_id' => 'encrypted',
            'client_secret' => 'encrypted',
            'refresh_token' => 'encrypted',
            'access_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'last_tested_at' => 'datetime',
        ];
    }

    public function projects(): HasMany
    {
        return $this->hasMany(BackupProject::class, 'drive_account_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isAuthorized(): bool
    {
        return filled($this->refresh_token);
    }

    public function getStatusBadgeAttribute(): array
    {
        return match ($this->status) {
            'activo' => [
                'class' => 'bg-success text-white fw-semibold',
                'label' => 'Conectada',
                'icon' => 'ti-cloud-check',
                'right_icon' => 'ti-checks',
            ],
            'error' => [
                'class' => 'bg-danger text-white fw-semibold',
                'label' => 'Error',
                'icon' => 'ti-cloud-off',
                'right_icon' => 'ti-x',
            ],
            'inactivo' => [
                'class' => 'bg-secondary text-white fw-semibold',
                'label' => 'Inactiva',
                'icon' => 'ti-cloud-pause',
                'right_icon' => 'ti-player-pause',
            ],
            default => [
                'class' => 'bg-warning text-white fw-semibold',
                'label' => 'Pendiente OAuth',
                'icon' => 'ti-cloud-exclamation',
                'right_icon' => 'ti-exclamation-mark',
            ],
        };
    }

    public function getMaskedClientIdAttribute(): string
    {
        $id = (string) ($this->client_id ?? '');
        if (strlen($id) <= 12) {
            return str_repeat('•', strlen($id));
        }

        return substr($id, 0, 8) . '••••' . substr($id, -10);
    }
}
