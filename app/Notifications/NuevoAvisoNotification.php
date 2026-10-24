<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class NuevoAvisoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected $titulo;
    protected $mensaje;

    public function __construct($titulo, $mensaje)
    {
        $this->afterCommit();
        $this->titulo = $titulo;
        $this->mensaje = $mensaje;
    }

    public function shouldSend($notifiable, string $channel): bool
    {
        return $notifiable->activo && $notifiable->pushSubscriptions()->exists();
    }

    public function via($notifiable)
    {
        // Envia a la tabla de base de datos (campana) y al celular (WebPush)
        return [WebPushChannel::class];
    }

    public function toArray($notifiable)
    {
        return [
            'titulo' => $this->titulo,
            'mensaje' => $this->mensaje,
        ];
    }

    public function toWebPush($notifiable, $notification)
    {
        return (new WebPushMessage)
            ->title($this->titulo)
            ->data(['url' => (int) $notifiable->id_rol === 2 ? '/residente/avisos' : '/avisos'])
            ->icon('/pwa-192x192.png')
            ->body($this->mensaje)
            ->action('Ver en Fixly', 'open_app');
    }
}