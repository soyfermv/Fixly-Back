<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class NuevoAvisoNotification extends Notification
{
    use Queueable;

    protected $titulo;
    protected $mensaje;

    public function __construct($titulo, $mensaje)
    {
        $this->titulo = $titulo;
        $this->mensaje = $mensaje;
    }

    public function via($notifiable)
    {
        // Envia a la tabla de base de datos (campana) y al celular (WebPush)
        return ['database', WebPushChannel::class];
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
            ->icon('/logo192.png')
            ->body($this->mensaje)
            ->action('Ver en Fixly', 'open_app');
    }
}