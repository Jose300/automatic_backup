<?php

namespace App\Http\Requests\Backups;

use Cron\CronExpression;
use Illuminate\Foundation\Http\FormRequest;

class StoreBackupProjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'db_engine' => ['required', 'in:mariadb,mysql,postgresql'],

            'ssh_host' => ['required', 'string', 'max:255'],
            'ssh_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'ssh_username' => ['required', 'string', 'max:120'],
            'ssh_auth_type' => ['required', 'in:password,private_key'],
            'ssh_password' => ['required_if:ssh_auth_type,password', 'nullable', 'string', 'max:500'],
            'ssh_private_key' => ['required_if:ssh_auth_type,private_key', 'nullable', 'string', 'max:16000'],
            'ssh_passphrase' => ['nullable', 'string', 'max:500'],
            'ssh_timeout' => ['nullable', 'integer', 'min:5', 'max:60'],

            'db_host' => ['required', 'string', 'max:255'],
            'db_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'db_name' => ['required', 'string', 'max:150'],
            'db_username' => ['required', 'string', 'max:120'],
            'db_password' => ['nullable', 'string', 'max:500'],
            'compress_gzip' => ['nullable', 'boolean'],

            'drive_account_id' => ['nullable', 'exists:drive_accounts,id'],
            'drive_folder_id' => ['nullable', 'string', 'max:255'],
            'drive_folder_name' => ['nullable', 'string', 'max:255'],
            'send_email' => ['nullable', 'boolean'],
            'email_recipients' => [
                'nullable',
                'string',
                'max:500',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $sendEmail = filter_var($this->input('send_email'), FILTER_VALIDATE_BOOLEAN);
                    if ($sendEmail && !filled($value)) {
                        $fail('Debe indicar al menos un correo electrónico destinatario cuando el envío por correo está activado.');
                        return;
                    }
                    if (filled($value)) {
                        $parts = array_filter(array_map('trim', preg_split('/[,;\s]+/', (string) $value) ?: []));
                        foreach ($parts as $email) {
                            if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                                $fail("El correo electrónico «{$email}» no tiene un formato válido.");
                                return;
                            }
                        }
                    }
                },
            ],
            'keep_local_copy' => ['nullable', 'boolean'],
            'retention_count' => ['nullable', 'integer', 'min:0', 'max:365'],

            'schedule_enabled' => ['nullable', 'boolean'],
            'schedule_frequency' => ['required', 'in:daily,weekly,monthly,custom_cron'],
            'schedule_time' => ['required_unless:schedule_frequency,custom_cron', 'nullable', 'regex:/^\d{2}:\d{2}$/'],
            'schedule_day_of_week' => ['nullable', 'integer', 'min:0', 'max:6'],
            'schedule_day_of_month' => ['nullable', 'integer', 'min:1', 'max:28'],
            'schedule_cron' => [
                'nullable',
                'required_if:schedule_frequency,custom_cron',
                'string',
                'max:100',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (filled($value) && !CronExpression::isValidExpression(trim((string) $value))) {
                        $fail('La expresión Cron no es válida. Ejemplo válido: 0 2 * * * (todos los días a las 02:00).');
                    }
                },
            ],
            'timezone' => ['nullable', 'timezone:all'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $hasDrive = filled($this->input('drive_account_id'));
            $hasEmail = filter_var($this->input('send_email'), FILTER_VALIDATE_BOOLEAN);
            $hasLocal = filter_var($this->input('keep_local_copy'), FILTER_VALIDATE_BOOLEAN);

            if (!$hasDrive && !$hasEmail && !$hasLocal) {
                $validator->errors()->add(
                    'drive_account_id',
                    'Debe configurar al menos un destino de entrega: Google Drive, Envío por Correo Electrónico o Copia Local.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'name.required' => 'El nombre del proyecto es obligatorio.',
            'ssh_host.required' => 'La IP o host SSH es obligatorio.',
            'ssh_username.required' => 'El usuario SSH es obligatorio.',
            'ssh_password.required_if' => 'La contraseña SSH es obligatoria cuando el método es por contraseña.',
            'ssh_private_key.required_if' => 'La clave privada SSH es obligatoria cuando el método es por llave.',
            'db_name.required' => 'El nombre de la base de datos es obligatorio (o * para todas).',
            'db_username.required' => 'El usuario de base de datos es obligatorio.',
            'schedule_time.regex' => 'La hora programada debe tener el formato HH:MM (ej: 02:30).',
        ];
    }
}
