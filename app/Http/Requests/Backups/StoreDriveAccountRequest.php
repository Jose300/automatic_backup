<?php

namespace App\Http\Requests\Backups;

use Illuminate\Foundation\Http\FormRequest;

class StoreDriveAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'client_id' => ['required', 'string', 'max:500'],
            'client_secret' => ['required', 'string', 'max:500'],
            'refresh_token' => ['nullable', 'string', 'max:2000'],
            'default_folder_id' => ['nullable', 'string', 'max:255'],
            'default_folder_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'El nombre identificativo de la cuenta es obligatorio.',
            'client_id.required' => 'El Client ID de Google OAuth 2.0 es obligatorio.',
            'client_secret.required' => 'El Client Secret de Google OAuth 2.0 es obligatorio.',
        ];
    }
}
