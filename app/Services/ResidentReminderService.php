<?php

namespace App\Services;

use App\Http\Controllers\ResidentItemController;
use App\Jobs\SendResidentReminder;
use App\Models\{Notificacion, ReminderDelivery, ResidentItemState, Usuario};
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\{Bus, DB, Log};
use Illuminate\Support\Str;

class ResidentReminderService
{
    public function recipient(ResidentItemState $state): ?Usuario
    {
        $user = Usuario::find($state->id_usuario);
        if (!$user?->activo || $state->archivado) return null;
        try {
            $item = ResidentItemController::item($user, $state->tipo, $state->item_id);
        } catch (ModelNotFoundException $e) {
            return null;
        }
        if (!$item->activo) return null;
        if ($state->tipo === 'aviso') {
            return !$item->fecha_expiracion || $item->fecha_expiracion->copy()->endOfDay()->isFuture() ? $user : null;
        }
        return $state->tipo === 'cargo' && in_array($item->estatus, ['pendiente', 'vencido'], true) ? $user : null;
    }

    /** Persist bell + outbox + consumption atomically; never call a broker here. */
    public function materialize(int $id): void
    {
        DB::transaction(function () use ($id) {
            $state = ResidentItemState::lockForUpdate()->find($id);
            if (!$state?->recordar_en || $state->recordar_en->isFuture()) return;
            $scheduled = $state->recordar_en->copy();
            $user = $this->recipient($state);
            if ($user && $scheduled->gte(now()->subHours(config('reminders.max_age_hours')))) {
                $item = ResidentItemController::item($user, $state->tipo, $state->item_id);
                $titulo = $state->tipo === 'aviso' ? 'Recordatorio: '.$item->titulo : 'Recordatorio de pago';
                $titulo = Str::limit($titulo, 255, '');
                $descripcion = $state->tipo === 'aviso' ? $item->descripcion : 'Tienes un cargo pendiente. Consulta el monto actualizado en Mis pagos.';
                $state->reminder_token ??= (string) Str::uuid(); // Reminders created before this migration.
                ReminderDelivery::create([
                    'resident_item_state_id' => $state->id, 'reminder_token' => $state->reminder_token,
                    'titulo' => $titulo, 'descripcion' => $descripcion,
                    'scheduled_at' => $scheduled, 'available_at' => now(),
                ]);
                Notificacion::create([
                    'id_usuario' => $user->id, 'tipo' => $state->tipo === 'aviso' ? 'aviso' : 'pago',
                    'titulo' => $titulo, 'descripcion' => $descripcion, 'leida' => false,
                ]);
            }
            $state->recordar_en = null;
            $state->save();
        }, 3);
    }

    public function collectDue(): int
    {
        $count = 0;
        // Ordered index scan, bounded memory and bounded work on every scheduler tick.
        while ($count < config('reminders.max_per_run')) {
            $ids = ResidentItemState::where('recordar_en', '<=', now())->orderBy('recordar_en')->orderBy('id')
                ->limit(min(config('reminders.batch_size'), config('reminders.max_per_run') - $count))->pluck('id');
            if ($ids->isEmpty()) break;
            foreach ($ids as $id) { $this->materialize($id); $count++; }
        }
        return $count;
    }

    public function dispatchReady(): int
    {
        $count = 0;
        ReminderDelivery::where('status', 'pending')->where('available_at', '<=', now())
            ->orderBy('id')->chunkById(config('reminders.batch_size'), function ($deliveries) use (&$count) {
                foreach ($deliveries as $delivery) {
                    if ($count >= config('reminders.max_per_run')) return false;
                    // Claim by compare-and-set. Multiple scheduler nodes remain safe without shared cache.
                    $ticket = (string) Str::uuid();
                    $claimed = ReminderDelivery::whereKey($delivery->id)->where('status', 'pending')
                        ->where('available_at', '<=', now())->update([
                            'available_at' => now()->addSeconds(config('reminders.lease_seconds')), 'lease_token' => $ticket,
                        ]);
                    if (!$claimed) continue;
                    $count++;
                    try {
                        Bus::dispatch((new SendResidentReminder($delivery->id, $ticket))
                            ->onConnection(config('reminders.connection'))->onQueue(config('reminders.queue')));
                    } catch (\Throwable $e) {
                        // The durable outbox survives a broker outage. The next tick retries.
                        ReminderDelivery::whereKey($delivery->id)->where('status', 'pending')->where('lease_token', $ticket)->update([
                            'available_at' => now()->addMinute(), 'last_error' => 'queue_dispatch_failed', 'lease_token' => null,
                        ]);
                        Log::error('reminders.dispatch_failed', ['delivery_id' => $delivery->id, 'exception_class' => $e::class]);
                    }
                }
            });
        return $count;
    }

    public function recover(): void
    {
        // Worker crash/timeout: expired leases become eligible again.
        ReminderDelivery::where('status', 'processing')->where('available_at', '<=', now())
            ->where('attempts', '<', config('reminders.max_attempts'))->update(['status' => 'pending', 'lease_token' => null]);
        $failed = ReminderDelivery::whereIn('status', ['pending', 'processing'])->where('available_at', '<=', now())
            ->where('attempts', '>=', config('reminders.max_attempts'))->update([
                'status' => 'failed', 'lease_token' => null, 'finished_at' => now(), 'last_error' => 'attempts_exhausted',
            ]);
        if ($failed) Log::error('reminders.attempts_exhausted', ['count' => $failed]);
    }
}
