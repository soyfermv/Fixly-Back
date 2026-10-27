<?php

namespace App\Jobs;

use App\Models\ReminderDelivery;
use App\Services\{ReminderPushTransport, ResidentReminderService};
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\{DB, Log};
use Illuminate\Support\Str;

class SendResidentReminder implements ShouldQueue
{
    use Queueable;

    // Durable outbox owns retries, including recovery from a hard worker kill.
    public int $tries = 1;
    public int $timeout = 60;
    public bool $failOnTimeout = true;

    public function __construct(public int $deliveryId, public string $dispatchToken) {}

    public function handle(ResidentReminderService $reminders, ReminderPushTransport $transport): void
    {
        $lease = (string) Str::uuid();
        $delivery = DB::transaction(function () use ($lease) {
            $row = ReminderDelivery::lockForUpdate()->find($this->deliveryId);
            if (!$row || $row->status !== 'pending' || $row->lease_token !== $this->dispatchToken) return null;
            if ($row->attempts >= config('reminders.max_attempts')) return null;
            $row->update([
                'status' => 'processing', 'lease_token' => $lease, 'attempts' => $row->attempts + 1,
                'available_at' => now()->addSeconds(config('reminders.lease_seconds')),
            ]);
            return $row;
        }, 3);
        if (!$delivery) return;

        try {
            $state = $delivery->state;
            $user = $state && $state->reminder_token === $delivery->reminder_token ? $reminders->recipient($state) : null;
            if (!$user || $delivery->scheduled_at->lt(now()->subHours(config('reminders.max_age_hours')))) {
                $this->owned($lease)->update(['status' => 'cancelled', 'finished_at' => now(), 'lease_token' => null]);
                return;
            }
            // Network I/O is deliberately outside every database transaction.
            $result = $transport->send($user, $delivery);
            $this->owned($lease)->update(['acknowledged_subscriptions' => json_encode($result['acknowledged'], JSON_THROW_ON_ERROR)]);
            if ($result['retry']) {
                $this->retry($delivery, $lease, 'push_provider_rejected');
                return;
            }
            $this->owned($lease)->update(['status' => 'sent', 'finished_at' => now(), 'lease_token' => null, 'last_error' => null]);
        } catch (\Throwable $e) {
            // Do not log endpoints, tokens, payloads or provider responses.
            Log::warning('reminders.send_exception', ['delivery_id' => $delivery->id, 'exception_class' => $e::class]);
            $this->retry($delivery, $lease, 'push_transport_exception');
        }
    }

    private function owned(string $lease)
    {
        return ReminderDelivery::whereKey($this->deliveryId)->where('status', 'processing')->where('lease_token', $lease);
    }

    private function retry(ReminderDelivery $delivery, string $lease, string $reason): void
    {
        $failed = $delivery->attempts >= config('reminders.max_attempts');
        $backoff = config('reminders.backoff');
        $delay = $backoff[min($delivery->attempts - 1, count($backoff) - 1)];
        $updated = $this->owned($lease)->update([
            'status' => $failed ? 'failed' : 'pending', 'lease_token' => null,
            'available_at' => now()->addSeconds($delay + random_int(0, 15)),
            'last_error' => $reason, 'finished_at' => $failed ? now() : null,
        ]);
        if ($failed && $updated) Log::error('reminders.delivery_failed', ['delivery_id' => $delivery->id, 'attempts' => $delivery->attempts]);
    }
}
