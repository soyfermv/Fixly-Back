<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PagoIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $usuario;

    private int $cargoId;

    protected function setUp(): void
    {
        parent::setUp();

        $fraccionamientoId = DB::table('fraccionamientos')->insertGetId([
            'nombre' => 'Fraccionamiento de prueba',
            'activo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rolId = DB::table('roles')->insertGetId([
            'nombre' => 'Administrador',
            'descripcion' => 'Rol de prueba',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $statusLoteId = DB::table('status_lote')->insertGetId([
            'nombre' => 'Activo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->usuario = Usuario::create([
            'id_fraccionamiento' => $fraccionamientoId,
            'id_rol' => $rolId,
            'nombre' => 'Usuario',
            'apellido_paterno' => 'Prueba',
            'email' => 'pago-' . uniqid() . '@example.com',
            'password' => Hash::make('password'),
            'activo' => true,
        ]);

        $loteId = DB::table('lotes')->insertGetId([
            'numero' => 'A-1',
            'manzana' => 'A',
            'id_statuslote' => $statusLoteId,
            'id_fraccionamiento' => $fraccionamientoId,
            'tiene_adeudo' => true,
            'activo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->cargoId = DB::table('cargos')->insertGetId([
            'id_lote' => $loteId,
            'id_usuario' => $this->usuario->id,
            'id_fraccionamiento' => $fraccionamientoId,
            'monto' => 100,
            'pago_total' => 100,
            'monto_recargo' => 0,
            'origen' => 'periodico',
            'fecha_emision' => now(),
            'fecha_vencimiento' => now()->addDay()->toDateString(),
            'estatus' => 'pendiente',
            'activo' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Sanctum::actingAs($this->usuario);
    }

    public function test_rejects_duplicate_payment_for_same_cargo(): void
    {
        $payload = [
            'id_cargo' => $this->cargoId,
            'metodo_pago' => 'efectivo',
            'monto' => 100,
        ];

        $this->postJson('/api/pagos', $payload)->assertCreated();
        $this->postJson('/api/pagos', $payload)->assertStatus(422);

        $this->assertDatabaseCount('pagos', 1);
    }

    private function prepararIntentResidente(string $status): \Mockery\MockInterface
    {
        DB::table('roles')->insert(['id' => 2, 'nombre' => 'Residente', 'descripcion' => 'Residente']);
        $this->usuario->update(['id_rol' => 2]);
        Sanctum::actingAs($this->usuario);
        DB::table('cargos')->where('id', $this->cargoId)->update([
            'stripe_payment_intent_id' => 'pi_recuperado', 'stripe_payment_status' => 'requires_payment_method',
        ]);
        $intent = \Stripe\PaymentIntent::constructFrom([
            'id' => 'pi_recuperado', 'status' => $status, 'amount' => 10000, 'amount_received' => 10000,
            'currency' => 'mxn', 'client_secret' => 'secreto_de_prueba',
            'metadata' => ['cargo_id' => (string) $this->cargoId],
        ]);
        $mock = \Mockery::mock(\App\Services\StripePagoService::class)->makePartial();
        $mock->shouldReceive('retrievePaymentIntent')->once()->with('pi_recuperado')->andReturn($intent);
        $mock->shouldNotReceive('createPaymentIntent');
        $this->app->instance(\App\Services\StripePagoService::class, $mock);
        return $mock;
    }

    public function test_recupera_pago_confirmado_sin_webhook_y_no_duplica(): void
    {
        $this->prepararIntentResidente('succeeded');
        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/pagos/stripe/intent', ['id_cargo' => $this->cargoId])
                ->assertOk()->assertJsonPath('status', 'succeeded')->assertJsonMissingPath('client_secret');
        }
        $this->assertDatabaseHas('cargos', ['id' => $this->cargoId, 'estatus' => 'pagado']);
        $this->assertDatabaseHas('pagos', ['id_cargo' => $this->cargoId, 'referencia' => 'pi_recuperado', 'monto' => 100]);
        $this->assertDatabaseCount('pagos', 1);
    }

    public function test_intento_procesandose_no_abre_formulario_ni_crea_pago(): void
    {
        $this->prepararIntentResidente('processing');
        $this->postJson('/api/pagos/stripe/intent', ['id_cargo' => $this->cargoId])
            ->assertOk()->assertJsonPath('status', 'processing')->assertJsonMissingPath('client_secret');
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_intento_pendiente_reutiliza_formulario(): void
    {
        $this->prepararIntentResidente('requires_payment_method');
        $this->postJson('/api/pagos/stripe/intent', ['id_cargo' => $this->cargoId])
            ->assertOk()->assertJsonPath('client_secret', 'secreto_de_prueba');
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_intento_historico_conserva_importe_original_aunque_el_cargo_cambie(): void
    {
        $this->prepararIntentResidente('requires_payment_method');
        DB::table('cargos')->where('id', $this->cargoId)->update(['monto' => 120]);
        $this->postJson('/api/pagos/stripe/intent', ['id_cargo' => $this->cargoId])
            ->assertOk()->assertJsonPath('amount', 100)->assertJsonPath('stripe_account_id', null);
        $this->assertDatabaseHas('intentos_pago_stripe', ['id_cargo' => $this->cargoId, 'importe_centavos' => 10000, 'legacy' => true]);
    }

    public function test_rejects_overpayment(): void
    {
        $this->postJson('/api/pagos', [
            'id_cargo' => $this->cargoId,
            'metodo_pago' => 'transferencia',
            'monto' => 100.01,
        ])->assertStatus(422);

        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_rejects_amount_update_for_confirmed_payment(): void
    {
        $response = $this->postJson('/api/pagos', [
            'id_cargo' => $this->cargoId,
            'metodo_pago' => 'tarjeta',
            'monto' => 100,
        ])->assertCreated();

        $pagoId = $response->json('pago.id');

        $this->putJson('/api/pagos/' . $pagoId, [
            'monto' => 50,
        ])->assertStatus(422);

        $this->assertDatabaseHas('pagos', [
            'id' => $pagoId,
            'monto' => 100,
            'activo' => 1,
        ]);
    }

    public function test_allows_new_payment_after_previous_payment_is_deactivated(): void
    {
        $firstResponse = $this->postJson('/api/pagos', [
            'id_cargo' => $this->cargoId,
            'metodo_pago' => 'efectivo',
            'monto' => 100,
        ])->assertCreated();

        $firstPaymentId = $firstResponse->json('pago.id');

        $this->deleteJson('/api/pagos/' . $firstPaymentId)
            ->assertOk();

        $this->postJson('/api/pagos', [
            'id_cargo' => $this->cargoId,
            'metodo_pago' => 'transferencia',
            'monto' => 100,
        ])->assertCreated();

        $this->assertDatabaseHas('pagos', [
            'id' => $firstPaymentId,
            'activo' => 0,
        ]);
        $this->assertDatabaseCount('pagos', 2);
        $this->assertDatabaseHas('cargos', [
            'id' => $this->cargoId,
            'estatus' => 'pagado',
        ]);
    }

    public function test_recurring_charge_checks_the_configured_day_and_semestral_periodicity(): void
    {
        $job = new \App\Jobs\GenerarCargosRecurrentes();
        $method = new \ReflectionMethod($job, 'tocaCobrarEsteMes');
        $method->setAccessible(true);

        $this->assertTrue($method->invoke($job, 'semestral', 1, 15, 15));
        $this->assertFalse($method->invoke($job, 'semestral', 1, 15, 14));
        $this->assertTrue($method->invoke($job, 'mensual', 6, 10, 10));
        $this->assertFalse($method->invoke($job, 'mensual', 6, 10, 11));
    }
}
