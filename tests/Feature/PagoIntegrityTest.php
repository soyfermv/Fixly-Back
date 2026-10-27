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
        \Illuminate\Support\Facades\Notification::fake();
        \Illuminate\Support\Facades\Http::preventStrayRequests();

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

    public function test_pago_confirmado_protege_importe_propietario_y_eliminacion_del_cargo(): void
    {
        $this->postJson('/api/pagos', ['id_cargo' => $this->cargoId, 'monto' => 100,
            'metodo_pago' => 'efectivo', 'referencia' => 'REC-001'])->assertCreated();
        $this->putJson('/api/cargos/'.$this->cargoId, ['monto' => 200])->assertStatus(409);
        $this->putJson('/api/cargos/'.$this->cargoId, ['id_usuario' => 999])->assertStatus(409);
        $this->deleteJson('/api/cargos/'.$this->cargoId)->assertStatus(409);
        $this->assertDatabaseHas('cargos', ['id' => $this->cargoId, 'monto' => 100]);
        $this->assertDatabaseHas('pagos', ['id_cargo' => $this->cargoId, 'referencia' => 'REC-001']);
    }

    public function test_intento_abierto_impide_editar_y_eliminar_cargo(): void
    {
        \App\Models\IntentoPagoStripe::create(['id_cargo' => $this->cargoId,
            'clave' => (string) \Illuminate\Support\Str::uuid(), 'livemode' => false,
            'importe_centavos' => 10000, 'moneda' => 'mxn', 'estatus' => 'creando']);
        $this->putJson('/api/cargos/'.$this->cargoId, ['monto' => 200])->assertStatus(409);
        $this->deleteJson('/api/cargos/'.$this->cargoId)->assertStatus(409);
    }

    public function test_anulacion_y_edicion_local_de_stripe_no_cambian_deuda(): void
    {
        $pago = \App\Models\Pago::create(['id_cargo' => $this->cargoId, 'id_usuario' => $this->usuario->id,
            'id_fraccionamiento' => $this->usuario->id_fraccionamiento, 'monto' => 100,
            'metodo_pago' => 'stripe', 'referencia' => 'pi_pagado', 'estatus' => 'pagado',
            'activo' => true, 'fecha_pago' => now()]);
        DB::table('cargos')->where('id', $this->cargoId)->update(['estatus' => 'pagado']);
        $this->putJson('/api/pagos/'.$pago->id, ['metodo_pago' => 'efectivo'])->assertStatus(409);
        $this->deleteJson('/api/pagos/'.$pago->id)->assertStatus(409);
        $this->assertDatabaseHas('pagos', ['id' => $pago->id, 'activo' => 1, 'metodo_pago' => 'stripe']);
        $this->assertDatabaseHas('cargos', ['id' => $this->cargoId, 'estatus' => 'pagado']);
    }

    public function test_residente_no_ve_cargos_ni_pagos_del_vecino(): void
    {
        $pago = $this->postJson('/api/pagos', ['id_cargo' => $this->cargoId, 'monto' => 100,
            'metodo_pago' => 'efectivo'])->assertCreated()->json('pago.id');
        DB::table('roles')->insert(['id' => 2, 'nombre' => 'Residente', 'descripcion' => 'Prueba']);
        $vecino = Usuario::create(['id_fraccionamiento' => $this->usuario->id_fraccionamiento,
            'id_rol' => 2, 'nombre' => 'Vecino', 'email' => 'vecino@example.test', 'password' => 'prueba', 'activo' => true]);
        Sanctum::actingAs($vecino);
        $this->getJson('/api/pagos')->assertOk()->assertExactJson([]);
        $this->getJson('/api/pagos/'.$pago)->assertNotFound();
        $this->getJson('/api/cargos/'.$this->cargoId)->assertNotFound();
        Sanctum::actingAs($this->usuario);
        $this->getJson('/api/pagos/'.$pago)->assertOk();
    }

    public function test_rechaza_relaciones_ajenas_e_importes_invalidos(): void
    {
        $fracc = DB::table('fraccionamientos')->insertGetId(['nombre' => 'Ajeno', 'activo' => true]);
        $ajeno = Usuario::create(['id_fraccionamiento' => $fracc, 'id_rol' => 1, 'nombre' => 'Ajeno',
            'email' => 'ajeno@example.test', 'password' => 'prueba', 'activo' => true]);
        $this->putJson('/api/cargos/'.$this->cargoId, ['id_usuario' => $ajeno->id])
            ->assertUnprocessable()->assertJsonValidationErrors('id_usuario');
        $conceptoAjeno = \App\Models\ConceptoPago::create(['nombre' => 'Cuota ajena', 'id_fraccionamiento' => $fracc, 'periodicidad' => 'mensual']);
        $loteAjeno = \App\Models\Lote::findOrFail(\App\Models\Cargo::findOrFail($this->cargoId)->id_lote)->replicate();
        $loteAjeno->id_fraccionamiento = $fracc;
        $loteAjeno->save();
        $this->putJson('/api/cargos/'.$this->cargoId, ['id_lote' => $loteAjeno->id, 'id_concepto_pago' => $conceptoAjeno->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['id_lote', 'id_concepto_pago']);
        $this->postJson('/api/cargos', ['id_usuario' => $ajeno->id, 'id_lote' => $loteAjeno->id,
            'id_concepto_pago' => $conceptoAjeno->id, 'monto' => 100])->assertUnprocessable()
            ->assertJsonValidationErrors(['id_usuario', 'id_lote', 'id_concepto_pago']);
        $conceptoPropio = \App\Models\ConceptoPago::create(['nombre' => 'Cuota propia',
            'id_fraccionamiento' => $this->usuario->id_fraccionamiento, 'periodicidad' => 'mensual']);
        $this->postJson('/api/conceptos-pago/'.$conceptoPropio->id.'/asignar-lotes', ['lotes' => [$loteAjeno->id]])
            ->assertUnprocessable()->assertJsonValidationErrors('lotes.0');
        $this->putJson('/api/cargos/'.$this->cargoId, ['monto' => -1, 'monto_recargo' => -2])
            ->assertUnprocessable()->assertJsonValidationErrors(['monto', 'monto_recargo']);
        $this->assertDatabaseHas('cargos', ['id' => $this->cargoId, 'id_usuario' => $this->usuario->id]);
    }

    public function test_baja_conserva_cargo_rechaza_pago_y_permite_reactivar(): void
    {
        $this->deleteJson('/api/cargos/'.$this->cargoId)->assertOk();
        $this->assertDatabaseHas('cargos', ['id' => $this->cargoId, 'activo' => 0, 'estatus' => 'cancelado']);
        $this->postJson('/api/pagos', ['id_cargo' => $this->cargoId, 'monto' => 100, 'metodo_pago' => 'efectivo'])->assertUnprocessable();
        $this->putJson('/api/cargos/'.$this->cargoId, ['activo' => true])->assertOk();
        $this->assertDatabaseHas('cargos', ['id' => $this->cargoId, 'activo' => 1, 'estatus' => 'pendiente']);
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
