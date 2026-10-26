<?php

namespace Tests\Feature;

use App\Jobs\SendResidentReminder;
use App\Models\{Aviso, Cargo, Fraccionamiento, Notificacion, ReminderDelivery, ResidentItemState, Rol, Usuario};
use App\Notifications\RecordatorioResidente;
use App\Services\{ReminderPushTransport, ResidentReminderService};
use GuzzleHttp\Psr7\{Request, Response};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Minishlink\WebPush\MessageSentReport;
use NotificationChannels\WebPush\WebPushChannel;
use Tests\TestCase;

class ResidentReminderDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private function due(): ResidentItemState
    {
        Rol::unguarded(fn () => Rol::firstOrCreate(['id' => 2], ['nombre' => 'Residente', 'descripcion' => 'Prueba']));
        $fracc = Fraccionamiento::create(['nombre' => 'Prueba', 'activo' => true]);
        $user = Usuario::create(['nombre' => 'Prueba', 'email' => Str::uuid().'@example.com', 'password' => 'password', 'id_fraccionamiento' => $fracc->id, 'id_rol' => 2, 'activo' => true]);
        $aviso = Aviso::create(['id_usuario' => $user->id, 'id_fraccionamiento' => $fracc->id, 'titulo' => 'Agua', 'descripcion' => 'Mantenimiento', 'fecha' => now(), 'fecha_expiracion' => now()->addDays(3), 'activo' => true]);
        return ResidentItemState::create(['id_usuario' => $user->id, 'tipo' => 'aviso', 'item_id' => $aviso->id, 'recordar_en' => now()->subMinute(), 'reminder_token' => (string) Str::uuid()]);
    }

    private function prepare(): ReminderDelivery
    {
        $state = $this->due();
        app(ResidentReminderService::class)->materialize($state->id);
        return ReminderDelivery::where('resident_item_state_id', $state->id)->firstOrFail();
    }

    private function ticket(ReminderDelivery $delivery): SendResidentReminder
    {
        Bus::fake();
        app(ResidentReminderService::class)->dispatchReady();
        return new SendResidentReminder($delivery->id, $delivery->fresh()->lease_token);
    }

    public function test_transaction_rolls_back_bell_outbox_and_consumption_together(): void
    {
        $state = $this->due();
        Notificacion::creating(fn () => throw new \RuntimeException('simulated database failure'));
        try {
            app(ResidentReminderService::class)->materialize($state->id);
            $this->fail('Expected rollback');
        } catch (\RuntimeException $e) {
            $this->assertSame('simulated database failure', $e->getMessage());
        } finally {
            Notificacion::flushEventListeners();
        }
        $this->assertDatabaseCount('reminder_deliveries', 0);
        $this->assertDatabaseCount('notificaciones', 0);
        $this->assertNotNull($state->fresh()->recordar_en);
    }

    public function test_duplicate_scheduler_and_worker_do_not_duplicate_delivery(): void
    {
        $delivery = $this->prepare();
        app(ResidentReminderService::class)->materialize($delivery->resident_item_state_id);
        $job = $this->ticket($delivery);
        $transport = $this->mock(ReminderPushTransport::class);
        $transport->shouldReceive('send')->once()->andReturn(['acknowledged' => ['hash-device'], 'retry' => false]);
        $job->handle(app(ResidentReminderService::class), $transport);
        $job->handle(app(ResidentReminderService::class), $transport);
        $this->assertDatabaseCount('notificaciones', 1);
        $this->assertDatabaseCount('reminder_deliveries', 1);
        $this->assertSame('sent', $delivery->fresh()->status);
    }

    public function test_broker_outage_preserves_outbox_and_can_recover(): void
    {
        $delivery = $this->prepare();
        Bus::shouldReceive('dispatch')->once()->andThrow(new \RuntimeException('broker down'));
        app(ResidentReminderService::class)->dispatchReady();
        $this->assertSame('pending', $delivery->fresh()->status);
        $this->assertSame('queue_dispatch_failed', $delivery->fresh()->last_error);
        $this->travel(2)->minutes();
        Bus::fake();
        app(ResidentReminderService::class)->dispatchReady();
        Bus::assertDispatched(SendResidentReminder::class);
        $this->assertDatabaseCount('notificaciones', 1);
    }

    public function test_cancel_or_reschedule_invalidates_an_already_queued_occurrence(): void
    {
        $delivery = $this->prepare();
        $job = $this->ticket($delivery);
        Sanctum::actingAs(Usuario::findOrFail($delivery->state->id_usuario));
        $this->patchJson('/api/mi-actividad/aviso/'.$delivery->state->item_id, ['recordar_en' => now()->addHour()->toISOString()])->assertOk();
        $transport = $this->mock(ReminderPushTransport::class);
        $transport->shouldNotReceive('send');
        $job->handle(app(ResidentReminderService::class), $transport);
        $this->assertSame('cancelled', $delivery->fresh()->status);
        $this->assertNotNull($delivery->state->fresh()->recordar_en);
    }

    public function test_retry_keeps_acknowledgements_and_rejects_old_queue_messages(): void
    {
        $delivery = $this->prepare();
        $job = $this->ticket($delivery);
        $transport = $this->mock(ReminderPushTransport::class);
        $transport->shouldReceive('send')->once()->andReturn(['acknowledged' => ['accepted-device'], 'retry' => true]);
        $job->handle(app(ResidentReminderService::class), $transport);
        $this->assertSame('pending', $delivery->fresh()->status);
        $this->assertSame(['accepted-device'], $delivery->fresh()->acknowledged_subscriptions);
        $job->handle(app(ResidentReminderService::class), $transport); // Duplicate cannot bypass backoff.
        $this->assertSame(1, $delivery->fresh()->attempts);
        $this->travel(2)->minutes();
        $retry = $this->ticket($delivery);
        $job->handle(app(ResidentReminderService::class), $transport); // Old ticket cannot claim new dispatch.
        $transport->shouldReceive('send')->once()->andReturn(['acknowledged' => ['accepted-device', 'second-device'], 'retry' => false]);
        $retry->handle(app(ResidentReminderService::class), $transport);
        $this->assertSame('sent', $delivery->fresh()->status);
        $this->assertSame(2, $delivery->fresh()->attempts);
    }

    public function test_worker_crash_lease_is_recovered_and_obsolete_worker_cannot_send(): void
    {
        $delivery = $this->prepare();
        $old = $this->ticket($delivery);
        $delivery->update(['status' => 'processing', 'attempts' => 1]);
        $this->travel(6)->minutes();
        $service = app(ResidentReminderService::class);
        $service->recover();
        $retry = $this->ticket($delivery);
        $transport = $this->mock(ReminderPushTransport::class);
        $transport->shouldReceive('send')->once()->andReturn(['acknowledged' => [], 'retry' => false]);
        $old->handle($service, $transport);
        $retry->handle($service, $transport);
        $this->assertSame('sent', $delivery->fresh()->status);
    }

    public function test_exhausted_attempts_are_visible_to_monitor_and_can_be_reactivated(): void
    {
        $delivery = $this->prepare();
        $delivery->update(['status' => 'processing', 'attempts' => 8, 'available_at' => now()->subSecond()]);
        app(ResidentReminderService::class)->recover();
        $this->assertSame('failed', $delivery->fresh()->status);
        $this->artisan('residentes:recordatorios-estado')->assertFailed();
        $this->artisan('residentes:recordatorios-reintentar', ['id' => $delivery->id])->assertSuccessful();
        $this->assertSame('pending', $delivery->fresh()->status);
        $this->assertSame(0, $delivery->fresh()->attempts);
        $this->assertDatabaseCount('notificaciones', 1);
    }

    public function test_expired_and_inactive_items_are_revalidated_before_network_io(): void
    {
        $delivery = $this->prepare();
        $job = $this->ticket($delivery);
        Aviso::findOrFail($delivery->state->item_id)->update(['activo' => false]);
        $transport = $this->mock(ReminderPushTransport::class);
        $transport->shouldNotReceive('send');
        $job->handle(app(ResidentReminderService::class), $transport);
        $this->assertSame('cancelled', $delivery->fresh()->status);
    }

    public function test_bounded_collection_and_recovery_age_limit(): void
    {
        $this->due();
        $this->due();
        config(['reminders.max_per_run' => 1]);
        $service = app(ResidentReminderService::class);
        $this->assertSame(1, $service->collectDue());
        $this->assertDatabaseCount('reminder_deliveries', 1);
        $this->assertSame(1, ResidentItemState::whereNotNull('recordar_en')->count());
        $this->travel(25)->hours();
        $this->assertSame(1, $service->collectDue());
        $this->assertDatabaseCount('reminder_deliveries', 1); // Obsolete reminders are consumed without sending.
    }

    public function test_transport_checks_provider_reports_and_skips_acknowledged_devices(): void
    {
        $delivery = $this->prepare();
        $user = Usuario::findOrFail($delivery->state->id_usuario);
        foreach (['accepted', 'retry', 'expired'] as $name) {
            $user->pushSubscriptions()->create(['endpoint' => 'https://push.example/'.$name, 'public_key' => 'key', 'auth_token' => 'auth']);
        }
        $delivery->update(['acknowledged_subscriptions' => [hash('sha256', 'https://push.example/accepted')]]);
        $this->mock(WebPushChannel::class)->shouldReceive('send')->once()->withArgs(function ($recipient, $message) {
            $this->assertSame(2, $recipient->pushSubscriptions->count());
            $this->assertInstanceOf(RecordatorioResidente::class, $message);
            return true;
        })->andReturn([
            new MessageSentReport(new Request('POST', 'https://push.example/retry'), new Response(503), false),
            new MessageSentReport(new Request('POST', 'https://push.example/expired'), new Response(410), false),
        ]);
        $result = app(ReminderPushTransport::class)->send($user, $delivery->fresh());
        $this->assertTrue($result['retry']);
        $this->assertContains(hash('sha256', 'https://push.example/expired'), $result['acknowledged']);
        $this->assertCount(2, $result['acknowledged']);
    }

    public function test_paid_charge_does_not_send_even_if_it_was_already_queued(): void
    {
        $state = $this->due();
        $user = Usuario::findOrFail($state->id_usuario);
        $cargo = Cargo::create(['id_usuario' => $user->id, 'id_fraccionamiento' => $user->id_fraccionamiento, 'monto' => 100, 'fecha_vencimiento' => now()->addDay(), 'estatus' => 'pendiente', 'activo' => true]);
        $state->update(['tipo' => 'cargo', 'item_id' => $cargo->id]);
        $service = app(ResidentReminderService::class);
        $service->materialize($state->id);
        $delivery = ReminderDelivery::firstOrFail();
        $job = $this->ticket($delivery);
        $cargo->update(['estatus' => 'pagado']);
        $transport = $this->mock(ReminderPushTransport::class);
        $transport->shouldNotReceive('send');
        $job->handle($service, $transport);
        $this->assertSame('cancelled', $delivery->fresh()->status);
    }

    public function test_transport_exception_retries_then_exhausts_without_losing_bell(): void
    {
        $delivery = $this->prepare();
        $delivery->update(['attempts' => 7]);
        $job = $this->ticket($delivery);
        $transport = $this->mock(ReminderPushTransport::class);
        $transport->shouldReceive('send')->once()->andThrow(new \RuntimeException('network unavailable'));
        $job->handle(app(ResidentReminderService::class), $transport);
        $this->assertSame('failed', $delivery->fresh()->status);
        $this->assertSame(8, $delivery->fresh()->attempts);
        $this->assertSame('push_transport_exception', $delivery->fresh()->last_error);
        $this->assertDatabaseCount('notificaciones', 1);
    }

    public function test_retention_deletes_only_old_finished_deliveries(): void
    {
        $old = $this->prepare();
        $failed = $this->prepare();
        $pending = $this->prepare();
        $old->update(['status' => 'sent', 'finished_at' => now()->subDays(31)]);
        $failed->update(['status' => 'failed', 'finished_at' => now()->subDays(31)]);
        $this->artisan('residentes:recordatorios-limpiar')->assertSuccessful();
        $this->assertNull($old->fresh());
        $this->assertNotNull($failed->fresh());
        $this->assertNotNull($pending->fresh());
        $this->assertDatabaseCount('notificaciones', 3);
    }

    public function test_clear_notices_cancels_a_push_that_was_already_queued(): void
    {
        $delivery = $this->prepare();
        $job = $this->ticket($delivery);
        Sanctum::actingAs(Usuario::findOrFail($delivery->state->id_usuario));
        $this->deleteJson('/api/mi-actividad/avisos')->assertOk();
        $transport = $this->mock(ReminderPushTransport::class);
        $transport->shouldNotReceive('send');
        $job->handle(app(ResidentReminderService::class), $transport);
        $this->assertSame('cancelled', $delivery->fresh()->status);
    }
}
