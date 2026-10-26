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
        $etiqueta = \App\Models\Notificacion::etiquetaReporte($this->reporte->categoria);
        $estado = match ($this->estado) {
            'abierto' => 'Recibido', 'en_proceso' => 'En proceso', 'resuelto' => 'Resuelto',
            'cerrado' => 'Cerrado', 'cancelado' => 'Cancelado', default => $this->estado,
        };
        return [
            'tipo' => 'reporte',
            'titulo' => $etiqueta.' · '.$estado,
            'descripcion' => $etiqueta.': "'.$this->reporte->titulo.'". '.$estado.'.',
            'estado_reporte' => $this->estado,
            'categoria_reporte' => $this->reporte->categoria,
            'id_reporte' => $this->reporte->id,
            'url' => \App\Models\Notificacion::rutaReporte((int) $notifiable->id_rol, $this->reporte->categoria, $this->reporte->id),
        ];
    }

    public function toWebPush($notifiable, $notification)
    {
        $data = $this->toArray($notifiable);
        return (new WebPushMessage)
            ->title($data['titulo'])
            ->data(['url' => $data['url'], 'categoriaReporte' => $data['categoria_reporte'], 'idReporte' => $data['id_reporte']])
            ->icon('/pwa-192x192.png')
            ->body($data['descripcion'])
            ->action('Ver reporte', 'open_reporte');
    }
}
