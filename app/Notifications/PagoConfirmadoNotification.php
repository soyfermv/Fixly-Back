<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class PagoConfirmadoNotification extends Notification
{
    use Queueable;

    protected $concepto;
    protected $monto;

    public function __construct(string $concepto, float $monto)
    {
        $this->concepto = $concepto;
        $this->monto = $monto;
    }

    public function via($notifiable): array
    {
        return ['database', WebPushChannel::class];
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
            ->icon('/logo192.png')
            ->body("Tu pago de $" . number_format($this->monto, 2) . " ({$this->concepto}) fue acreditado correctamente.")
            ->action('Ver comprobante', 'ver_pagos');
    }
}