<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class PagoConfirmadoNotification extends Notification implements ShouldQueue
{
    use Queueable;

    protected $concepto;
    protected $monto;

    public function __construct(string $concepto, float $monto)
    {
        $this->afterCommit();
        $this->concepto = $concepto;
        $this->monto = $monto;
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
            'titulo'      => 'Pago Confirmado',
            'descripcion' => "Tu pago de $" . number_format($this->monto, 2) . " por {$this->concepto} ha sido verificado.",
            'monto_pago'  => $this->monto,
        ];
    }

    public function toWebPush($notifiable, $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title("✅ Pago Confirmado")
            ->data(['url' => (int) $notifiable->id_rol === 2 ? '/residente/pagos' : '/pagos'])
            ->icon('/pwa-192x192.png')
            ->body("Tu pago de $" . number_format($this->monto, 2) . " ({$this->concepto}) fue acreditado correctamente.")
            ->action('Ver comprobante', 'ver_pagos');
    }
}