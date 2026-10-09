<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class EstadoReporteNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected $reporte;
    protected $estado;

    public function __construct($reporte, $estado)
    {
        $this->afterCommit();
        $this->reporte = $reporte;
        $this->estado = $estado;
    }

    public function shouldSend($notifiable, string $channel): bool
    {
        return $notifiable->activo && $notifiable->pushSubscriptions()->exists();
    }

    public function via($notifiable)
    {
        return [WebPushChannel::class];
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
            ->data(['url' => (int) $notifiable->id_rol === 2 ? '/residente/reportes/'.$this->reporte->id : '/reportes/seguimiento/'.$this->reporte->id])
            ->icon('/pwa-192x192.png')
            ->body("Tu reporte \"{$this->reporte->titulo}\" cambió a {$this->estado}.")
            ->action('Ver reporte', 'open_reporte');
    }
}