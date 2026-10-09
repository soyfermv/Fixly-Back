<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class NuevoCargoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected $titulo;
    protected $monto;
    protected $concepto;

    public function __construct(string $titulo, float $monto, string $concepto = '')
    {
        $this->afterCommit();
        $this->titulo = $titulo;
        $this->monto = $monto;
        $this->concepto = $concepto;
    }

    public function shouldSend($notifiable, string $channel): bool
    {
        return $notifiable->activo && $notifiable->pushSubscriptions()->exists();
    }

    public function via($notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toArray($notifiable): array
    {
        return [
            'tipo'        => 'pago',
            'titulo'      => $this->titulo,
            'descripcion' => "Tienes un nuevo cargo de $" . number_format($this->monto, 2) . ($this->concepto ? " por {$this->concepto}." : "."),
            'monto_pago'  => $this->monto,
        ];
    }

    public function toWebPush($notifiable, $notification): WebPushMessage
    {
        $cuerpo = "Tienes un nuevo cargo pendiente de $" . number_format($this->monto, 2);
        if ($this->concepto) {
            $cuerpo .= " ({$this->concepto})";
        }

        return (new WebPushMessage)
            ->title("💳 " . $this->titulo)
            ->data(['url' => (int) $notifiable->id_rol === 2 ? '/residente/pagos' : '/pagos'])
            ->icon('/pwa-192x192.png')
            ->body($cuerpo)
            ->action('Ver mis pagos', 'ver_pagos');
    }
}