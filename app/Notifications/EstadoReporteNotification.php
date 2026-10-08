<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class EstadoReporteNotification extends Notification
{
    use Queueable;

    protected $reporte;
    protected $estado;

    public function __construct($reporte, $estado)
    {
        $this->reporte = $reporte;
        $this->estado = $estado;
    }

    public function via($notifiable)
    {
        return ['database', WebPushChannel::class];
    }

    public function toArray($notifiable)
    {
        return [
            'tipo' => 'reporte',
            'titulo' => "Reporte {$this->estado}",
            'descripcion' => "Tu reporte \"{$this->reporte->titulo}\" cambió a {$this->estado}.",
            'estado_reporte' => $this->estado
        ];
    }

    public function toWebPush($notifiable, $notification)
    {
        return (new WebPushMessage)
            ->title("Reporte {$this->estado} ✓")
            ->icon('/logo192.png')
            ->body("Tu reporte \"{$this->reporte->titulo}\" cambió a {$this->estado}.")
            ->action('Ver reporte', 'open_reporte');
    }
}