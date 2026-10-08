<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class NuevoCargoNotification extends Notification
{
    use Queueable;

    protected $titulo;
    protected $monto;
    protected $concepto;

    public function __construct(string $titulo, float $monto, string $concepto = '')
    {
        $this->titulo = $titulo;
        $this->monto = $monto;
        $this->concepto = $concepto;
    }

    public function via($notifiable): array
    {
        return ['database', WebPushChannel::class];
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
            ->icon('/logo192.png')
            ->body($cuerpo)
            ->action('Ver mis pagos', 'ver_pagos');
    }
}