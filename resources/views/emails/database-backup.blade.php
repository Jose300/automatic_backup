@php
    $emailLogoPath = public_path('images/jj-system-email-logo.jpg');
    $emailLogoSrc = null;
    if (file_exists($emailLogoPath)) {
        $emailLogoSrc = isset($message)
            ? $message->embed($emailLogoPath)
            : asset('images/jj-system-email-logo.jpg');
    }
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Respaldo de Base de Datos</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; background-color: #f4f6fa; margin: 0; padding: 24px; color: #1e293b;">
    <div style="max-width: 620px; margin: 0 auto; background: #ffffff; border-radius: 10px; overflow: hidden; border: 1px solid #e2e8f0;">
        @if($emailLogoSrc)
            <div style="background: #ffffff; padding: 20px 24px 16px; text-align: center; border-bottom: 1px solid #e2e8f0;">
                <img src="{{ $emailLogoSrc }}"
                     alt="JJ System - Software & Technology"
                     width="150"
                     style="display: block; margin: 0 auto; width: 150px; max-width: 100%; height: auto; border: 0;">
            </div>
        @endif

        <div style="background: #206bc4; color: #ffffff; padding: 20px 24px;">
            <h2 style="margin: 0; font-size: 18px;">Respaldo de Base de Datos Completado</h2>
            <p style="margin: 6px 0 0; font-size: 13px; opacity: 0.9;">
                {{ setting('app_name', config('app.name', 'Automatic_Backup')) }}
            </p>
        </div>

        <div style="padding: 24px;">
            <p style="margin-top: 0; font-size: 14px; line-height: 1.6;">
                Se ha generado correctamente el respaldo de la base de datos para el proyecto <strong>{{ $project->name }}</strong>.
            </p>

            <table style="width: 100%; border-collapse: collapse; font-size: 13px; margin: 16px 0;">
                <tr>
                    <td style="padding: 8px 10px; border-bottom: 1px solid #e2e8f0; color: #64748b; width: 40%;">Proyecto</td>
                    <td style="padding: 8px 10px; border-bottom: 1px solid #e2e8f0; font-weight: 600;">{{ $project->name }}</td>
                </tr>
                <tr>
                    <td style="padding: 8px 10px; border-bottom: 1px solid #e2e8f0; color: #64748b;">Motor / Base de Datos</td>
                    <td style="padding: 8px 10px; border-bottom: 1px solid #e2e8f0;">{{ strtoupper($project->db_engine) }} — <code>{{ $project->db_name }}</code></td>
                </tr>
                <tr>
                    <td style="padding: 8px 10px; border-bottom: 1px solid #e2e8f0; color: #64748b;">Archivo Generado</td>
                    <td style="padding: 8px 10px; border-bottom: 1px solid #e2e8f0;"><code>{{ $execution->file_name }}</code></td>
                </tr>
                <tr>
                    <td style="padding: 8px 10px; border-bottom: 1px solid #e2e8f0; color: #64748b;">Tamaño</td>
                    <td style="padding: 8px 10px; border-bottom: 1px solid #e2e8f0;">{{ $execution->formatted_size }}</td>
                </tr>
                <tr>
                    <td style="padding: 8px 10px; border-bottom: 1px solid #e2e8f0; color: #64748b;">Origen / Fecha</td>
                    <td style="padding: 8px 10px; border-bottom: 1px solid #e2e8f0;">
                        {{ $execution->trigger_type === 'scheduled' ? 'Tarea Automática' : 'Ejecución Manual' }}
                        — {{ ($execution->started_at ?? now())->format('d/m/Y h:i:s A') }}
                    </td>
                </tr>
            </table>

            @if($attachmentPath && !$attachmentSkippedForSize)
                <div style="background: #eefbf0; border: 1px solid #b7ebbf; border-radius: 6px; padding: 12px 14px; font-size: 13px; color: #166534; margin-bottom: 16px;">
                    El archivo de respaldo se encuentra <strong>adjunto en este correo electrónico</strong>.
                </div>
            @elseif($attachmentSkippedForSize)
                <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 6px; padding: 12px 14px; font-size: 13px; color: #92400e; margin-bottom: 16px;">
                    El archivo supera el límite de 20 MB para adjuntos de correo electrónico, por lo que no fue adjuntado directamente.
                </div>
            @endif

            @if($execution->drive_web_view_link)
                <div style="text-align: center; margin: 20px 0 8px;">
                    <a href="{{ $execution->drive_web_view_link }}"
                       style="display: inline-block; background: #2fb344; color: #ffffff; text-decoration: none; font-weight: 600; font-size: 14px; padding: 10px 20px; border-radius: 6px;">
                        Abrir Respaldo en Google Drive
                    </a>
                </div>
            @endif
        </div>

        <div style="background: #f8fafc; padding: 12px 24px; border-top: 1px solid #e2e8f0; font-size: 12px; color: #64748b; text-align: center;">
            Mensaje automático generado por {{ setting('app_name', config('app.name', 'Automatic_Backup')) }}.
        </div>
    </div>
</body>
</html>
