<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\{WebPushChannel, WebPushMessage};

class RecordatorioResidente extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $titulo, public string $descripcion, public string $tipo, public string $deliveryToken = '')
    {
        $this->afterCommit();
    }

    public function via($notifiable): array { return [WebPushChannel::class]; }

    public function shouldSend($notifiable, string $channel): bool
    {
        return $notifiable->activo && $notifiable->pushSubscriptions()->exists();
    }

    public function toWebPush($notifiable, $notification): WebPushMessage
    {
        return (new WebPushMessage)->title($this->titulo)->body($this->descripcion)
            ->tag('reminder-'.$this->deliveryToken)->renotify(false)
            ->options(['TTL' => 3600, 'topic' => substr(hash('sha256', $this->deliveryToken), 0, 32)])
            ->icon('/pwa-192x192.png')->data(['url' => $this->tipo === 'aviso' ? '/residente/avisos' : '/residente/pagos']);
    }
}
