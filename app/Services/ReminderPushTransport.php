<?php

namespace App\Services;

use App\Models\{ReminderDelivery, Usuario};
use App\Notifications\RecordatorioResidente;
use NotificationChannels\WebPush\WebPushChannel;
use Illuminate\Support\Str;

class ReminderPushTransport
{
    /** Return acknowledgements, including expired subscriptions, without storing endpoints. */
    public function send(Usuario $user, ReminderDelivery $delivery): array
    {
        $acknowledged = $delivery->acknowledged_subscriptions ?? [];
        $subscriptions = $user->pushSubscriptions()->get()->reject(
            fn ($sub) => in_array(hash('sha256', $sub->endpoint), $acknowledged, true)
        );
        if ($subscriptions->isEmpty()) return ['acknowledged' => $acknowledged, 'retry' => false];
        // The package routes using this relation. Do not resend to previously accepted devices.
        $user->setRelation('pushSubscriptions', $subscriptions);
        $message = new RecordatorioResidente(
            Str::limit($delivery->titulo, 120), Str::limit($delivery->descripcion, 300),
            $delivery->state->tipo === 'aviso' ? 'aviso' : 'pago', $delivery->reminder_token
        );
        $reports = app(WebPushChannel::class)->send($user, $message);
        $retry = count($reports) < $subscriptions->count();
        foreach ($reports as $report) {
            if ($report->isSuccess() || $report->isSubscriptionExpired()) {
                $acknowledged[] = hash('sha256', $report->getEndpoint());
            } else {
                $retry = true;
            }
        }
        return ['acknowledged' => array_values(array_unique($acknowledged)), 'retry' => $retry];
    }
}
