<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class SistemaAlertaNotification extends Notification
{
    use Queueable;

    public string $titulo;
    public string $mensaje;
    public string $grupoClave;
    public string $grupoNombre;
    public string $icono;
    public string $color;
    public ?string $url;
    public array $detalles;

    public function __construct(
        string $titulo,
        string $mensaje,
        string $grupoClave = 'sistema',
        string $grupoNombre = 'Sistema',
        string $icono = 'ti-bell',
        string $color = 'primary',
        ?string $url = null,
        array $detalles = []
    ) {
        $this->titulo = $titulo;
        $this->mensaje = $mensaje;
        $this->grupoClave = $grupoClave;
        $this->grupoNombre = $grupoNombre;
        $this->icono = $icono;
        $this->color = $color;
        $this->url = $url;
        $this->detalles = $detalles;
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'titulo' => $this->titulo,
            'mensaje' => $this->mensaje,
            'grupo_clave' => $this->grupoClave,
            'grupo_nombre' => $this->grupoNombre,
            'icono' => $this->icono,
            'color' => $this->color,
            'url' => $this->url,
            'detalles' => $this->detalles,
            'timestamp' => now()->toIso8601String(),
        ];
    }
}
