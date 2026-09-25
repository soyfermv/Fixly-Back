<?php

namespace Tests\Feature;

use App\Models\{CheckoutSuscripcion, Fraccionamiento, MejoraSuscripcion, Plan, Rol, Suscripcion, Usuario};
use App\Services\{StripeBillingGateway, SuscripcionService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class MejoraSuscripcionTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;
    private Fraccionamiento $fracc;
    private Plan $estandar;
    private Plan $pro;
    private array $remote;
    private array $facturas = [];
    private $gateway;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->startOfSecond());
        config(['services.stripe_billing.webhook_secret' => 'whsec_mejoras']);
        Plan::create(['nombre' => 'Gratis', 'slug' => 'gratis', 'precio' => 0, 'activo' => true]);
        $this->estandar = Plan::create(['nombre' => 'Estándar', 'slug' => 'estandar', 'precio' => 2499, 'activo' => true]);
        $this->pro = Plan::create(['nombre' => 'Pro', 'slug' => 'pro', 'precio' => 3599, 'activo' => true]);
        Rol::create(['nombre' => 'Administrador', 'descripcion' => 'Administrador']);
        Rol::create(['nombre' => 'Residente', 'descripcion' => 'Residente']);
        $this->fracc = Fraccionamiento::create(['nombre' => 'Prueba', 'activo' => true, 'id_plan' => $this->estandar->id]);
        $this->fracc->forceFill(['stripe_billing_customer_id' => 'cus_mejora'])->save();
        $this->admin = Usuario::create([
            'nombre' => 'Admin', 'email' => 'mejora@example.com', 'password' => 'password',
            'id_fraccionamiento' => $this->fracc->id, 'id_rol' => 1, 'activo' => true,
        ]);
        Sanctum::actingAs($this->admin);
        $intento = CheckoutSuscripcion::create([
            'clave' => '00000000-0000-4000-8000-000000000001', 'id_fraccionamiento' => $this->fracc->id,
            'id_plan' => $this->estandar->id, 'monto_centavos' => 249900, 'parametros' => [],
            'expira_at' => now()->addDay(), 'stripe_session_id' => 'cs_mejora', 'stripe_subscription_id' => 'sub_mejora',
        ]);
        $this->remote = [
            'id' => 'sub_mejora', 'customer' => 'cus_mejora', 'status' => 'active',
            'cancel_at_period_end' => false, 'collection_method' => 'charge_automatically',
            'metadata' => ['fixly_checkout' => $intento->clave, 'fixly_fraccionamiento' => (string) $this->fracc->id, 'fixly_plan' => (string) $this->estandar->id],
            'items' => ['data' => [[
                'id' => 'si_mejora', 'quantity' => 1, 'current_period_end' => now()->addDays(15)->timestamp,
                'price' => ['id' => 'price_anterior', 'currency' => 'mxn', 'unit_amount' => 249900,
                    'recurring' => ['interval' => 'month', 'interval_count' => 1]],
            ]]],
            'latest_invoice' => [
                'id' => 'in_inicial', 'status' => 'paid', 'customer' => 'cus_mejora', 'currency' => 'mxn',
                'parent' => ['subscription_details' => ['subscription' => 'sub_mejora']], 'amount_paid' => 249900,
                'lines' => ['data' => [['period' => ['start' => now()->subDays(15)->timestamp, 'end' => now()->addDays(15)->timestamp]]]],
            ],
        ];
        $this->gateway = Mockery::mock(StripeBillingGateway::class);
        $this->gateway->shouldReceive('subscription')->with('sub_mejora')->andReturnUsing(fn () => $this->remote)->byDefault();
        $this->gateway->shouldReceive('precioMejora')->with($this->pro->id, 'Pro', 359900)->andReturn('price_nuevo')->byDefault();
        $this->gateway->shouldReceive('previsualizarMejora')->andReturnUsing(fn () => $this->factura())->byDefault();
        $this->gateway->shouldReceive('factura')->andReturnUsing(fn ($id) => $this->facturas[$id])->byDefault();
        $this->gateway->shouldReceive('session')->with('cs_mejora')->andReturn([
            'id' => 'cs_mejora', 'customer' => 'cus_mejora', 'mode' => 'subscription',
            'status' => 'complete', 'subscription' => 'sub_mejora', 'metadata' => ['fixly_checkout' => $intento->clave],
        ])->byDefault();
        $this->app->instance(StripeBillingGateway::class, $this->gateway);
        app(SuscripcionService::class)->sincronizarSuscripcion('sub_mejora');
    }

    private function factura(string $status = 'draft'): array
    {
        $fecha = MejoraSuscripcion::latest('id')->first()?->datos['proration_date'] ?? now()->timestamp;
        $lineas = [];
        foreach (['price_anterior' => -124950, 'price_nuevo' => 179950] as $price => $amount) {
            $lineas[] = ['amount' => $amount, 'quantity' => 1,
                'parent' => ['subscription_item_details' => ['proration' => true, 'subscription_item' => 'si_mejora']],
                'pricing' => ['price_details' => ['price' => $price]],
                'period' => ['start' => $fecha, 'end' => now()->addDays(15)->timestamp],
            ];
        }
        return [
            'id' => 'in_mejora', 'status' => $status, 'billing_reason' => 'subscription_update',
            'customer' => 'cus_mejora', 'currency' => 'mxn', 'amount_due' => 55000, 'total' => 55000,
            'amount_paid' => $status === 'paid' ? 55000 : 0,
            'parent' => ['subscription_details' => ['subscription' => 'sub_mejora']],
            'hosted_invoice_url' => 'https://invoice.stripe.com/i/prueba',
            'lines' => ['data' => $lineas, 'has_more' => false],
        ];
    }

    private function cotizar(): string
    {
        return $this->postJson('/api/suscripcion/mejora/cotizar', ['id_plan' => $this->pro->id])
            ->assertOk()->assertJsonPath('cobro_centavos', 55000)->json('clave');
    }

    private function resultadoStripe(string $status): array
    {
        $invoice = $this->factura($status);
        $this->remote['latest_invoice'] = $invoice;
        $this->facturas['in_mejora'] = $invoice;
        if ($status === 'paid') {
            $this->remote['items']['data'][0]['price']['id'] = 'price_nuevo';
            $this->remote['items']['data'][0]['price']['unit_amount'] = 359900;
            $this->remote['pending_update'] = null;
        } elseif ($status === 'open') {
            $this->remote['pending_update'] = ['expires_at' => now()->addHours(23)->timestamp];
        }
        return $this->remote;
    }

    public function test_cotizar_no_cobra_ni_cambia_plan_y_confirma_solo_importe_guardado(): void
    {
        $clave = $this->cotizar();
        $this->assertSame($this->estandar->id, $this->fracc->fresh()->id_plan);
        $this->assertDatabaseCount('pagos_suscripcion', 1);
        $fin = $this->fracc->fresh()->plan_expires_at->timestamp;
        $this->gateway->shouldReceive('actualizarSuscripcion')->once()->withArgs(function ($id, $params, $key) use ($clave) {
            $this->assertSame('sub_mejora', $id);
            $this->assertSame('pending_if_incomplete', $params['payment_behavior']);
            $this->assertSame('always_invoice', $params['proration_behavior']);
            $this->assertSame([['id' => 'si_mejora', 'price' => 'price_nuevo', 'quantity' => 1]], $params['items']);
            $this->assertSame(now()->timestamp, $params['proration_date']);
            $this->assertSame('fixly-mejora-' . $clave, $key);
            return true;
        })->andReturnUsing(fn () => $this->resultadoStripe('paid'));
        for ($i = 0; $i < 2; $i++) {
            $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave, 'monto' => 1, 'id_plan' => 1])
                ->assertOk()->assertJsonPath('plan.slug', 'pro')->assertJsonPath('mejora_pendiente', null);
        }
        $this->assertSame($fin, $this->fracc->fresh()->plan_expires_at->timestamp);
        $this->assertDatabaseCount('suscripciones', 1);
        $this->assertDatabaseCount('checkouts_suscripcion', 1);
        $this->assertDatabaseCount('pagos_suscripcion', 2);
        $this->assertDatabaseHas('historial_suscripciones', ['tipo_cambio' => 'upgrade', 'id_plan_nuevo' => $this->pro->id]);
    }

    public function test_pago_pendiente_conserva_plan_y_reconciliar_recupera_sin_otro_cobro(): void
    {
        $clave = $this->cotizar();
        $this->gateway->shouldReceive('actualizarSuscripcion')->once()->andReturnUsing(fn () => $this->resultadoStripe('open'));
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertOk()
            ->assertJsonPath('plan.slug', 'estandar')->assertJsonPath('mejora_pendiente.estado', 'pendiente')
            ->assertJsonPath('mejora_pendiente.url_pago', 'https://invoice.stripe.com/i/prueba');
        $this->postJson('/api/suscripcion/mejora/cotizar', ['id_plan' => $this->pro->id])->assertStatus(409);
        $this->resultadoStripe('paid');
        $this->postJson('/api/suscripcion/reconciliar')->assertOk()->assertJsonPath('plan.slug', 'pro');
        $this->assertDatabaseCount('pagos_suscripcion', 2);
    }

    public function test_respuesta_perdida_se_recupera_sin_repetir_actualizacion(): void
    {
        $clave = $this->cotizar();
        $this->gateway->shouldReceive('actualizarSuscripcion')->once()->andReturnUsing(function () {
            $this->resultadoStripe('paid');
            throw \Stripe\Exception\ApiConnectionException::factory('Respuesta perdida');
        });
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertStatus(502);
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertOk()->assertJsonPath('plan.slug', 'pro');
        $this->assertDatabaseCount('pagos_suscripcion', 2);
    }

    public function test_fallo_antes_de_enviar_reutiliza_parametros_y_clave(): void
    {
        $clave = $this->cotizar();
        $primera = null;
        $veces = 0;
        $this->gateway->shouldReceive('actualizarSuscripcion')->twice()->andReturnUsing(function ($id, $params, $key) use (&$primera, &$veces) {
            if ($veces++ === 0) {
                $primera = [$id, $params, $key];
                throw \Stripe\Exception\ApiConnectionException::factory('Fallo de conexión');
            }
            $this->assertSame($primera, [$id, $params, $key]);
            return $this->resultadoStripe('paid');
        });
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertStatus(502);
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertOk();
    }

    public function test_cotizacion_vencida_y_sustituida_no_cobran(): void
    {
        $primera = $this->cotizar();
        $segunda = $this->cotizar();
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $primera])->assertStatus(409);
        $this->travel(11)->minutes();
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $segunda])->assertStatus(409);
        $this->assertDatabaseCount('pagos_suscripcion', 1);
    }

    public function test_residente_y_otro_fraccionamiento_no_pueden_confirmar(): void
    {
        $clave = $this->cotizar();
        $this->admin->id_rol = 2;
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/suscripcion/mejora/cotizar', ['id_plan' => $this->pro->id])->assertForbidden();
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertForbidden();
        $this->admin->id_rol = 1;
        $this->admin->id_fraccionamiento = Fraccionamiento::create(['nombre' => 'Otro', 'activo' => true])->id;
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertNotFound();
    }

    public function test_rechaza_plan_inferior_inactivo_y_suscripcion_no_al_corriente(): void
    {
        $this->postJson('/api/suscripcion/mejora/cotizar', ['id_plan' => $this->estandar->id])->assertStatus(422);
        $this->pro->update(['activo' => false]);
        $this->postJson('/api/suscripcion/mejora/cotizar', ['id_plan' => $this->pro->id])->assertStatus(422);
        $this->pro->update(['activo' => true]);
        $this->remote['status'] = 'past_due';
        $this->postJson('/api/suscripcion/mejora/cotizar', ['id_plan' => $this->pro->id])->assertStatus(409);
        $this->remote['status'] = 'active';
        $this->remote['cancel_at_period_end'] = true;
        $this->postJson('/api/suscripcion/mejora/cotizar', ['id_plan' => $this->pro->id])->assertStatus(409);
    }

    public function test_cambio_de_importe_o_cliente_no_se_cobra(): void
    {
        $clave = $this->cotizar();
        $this->gateway->shouldReceive('previsualizarMejora')->andReturn(array_replace($this->factura(), ['amount_due' => 99999]));
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertStatus(409);
        $this->remote['customer'] = 'cus_otro';
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertStatus(409);
        $this->assertDatabaseCount('pagos_suscripcion', 1);
    }

    public function test_factura_pagada_incorrecta_no_activa_mejora(): void
    {
        $clave = $this->cotizar();
        $this->gateway->shouldReceive('actualizarSuscripcion')->once()->andReturnUsing(function () {
            $this->resultadoStripe('paid');
            $this->remote['latest_invoice']['amount_paid'] = 1;
            return $this->remote;
        });
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertStatus(409);
        $this->assertSame($this->estandar->id, $this->fracc->fresh()->id_plan);
        $this->assertDatabaseCount('pagos_suscripcion', 1);
    }

    public function test_mejora_expirada_no_cambia_plan_y_permite_nueva_cotizacion(): void
    {
        $clave = $this->cotizar();
        $this->gateway->shouldReceive('actualizarSuscripcion')->once()->andReturnUsing(fn () => $this->resultadoStripe('open'));
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertOk();
        $this->resultadoStripe('void');
        $this->remote['pending_update'] = null;
        $this->postJson('/api/suscripcion/reconciliar')->assertOk()->assertJsonPath('plan.slug', 'estandar')
            ->assertJsonPath('mejora_pendiente', null);
        $this->assertDatabaseHas('mejoras_suscripcion', ['clave' => $clave, 'estado' => 'expirada']);
        $this->cotizar();
    }

    public function test_renovacion_usa_nuevo_precio_y_evento_viejo_no_revierte_plan(): void
    {
        $inicial = $this->remote['latest_invoice'];
        $clave = $this->cotizar();
        $this->gateway->shouldReceive('actualizarSuscripcion')->once()->andReturnUsing(fn () => $this->resultadoStripe('paid'));
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertOk();
        $this->remote['latest_invoice'] = array_replace($inicial, [
            'id' => 'in_renovacion', 'amount_paid' => 359900,
            'lines' => ['data' => [['period' => ['start' => now()->addDays(15)->timestamp, 'end' => now()->addDays(45)->timestamp]]]],
        ]);
        app(SuscripcionService::class)->sincronizarSuscripcion('sub_mejora', $inicial);
        $this->getJson('/api/suscripcion')->assertOk()->assertJsonPath('plan.slug', 'pro');
        $this->assertSame(now()->addDays(45)->timestamp, $this->fracc->fresh()->plan_expires_at->timestamp);
        $this->assertDatabaseCount('pagos_suscripcion', 3);
        $this->assertSame(1, DB::table('historial_suscripciones')->where('tipo_cambio', 'upgrade')->count());
    }

    public function test_expiracion_de_cotizacion_respeta_zona_horaria(): void
    {
        $this->cotizar();
        $this->assertSame(now()->addMinutes(10)->timestamp, MejoraSuscripcion::sole()->expira_at->timestamp);
    }

    public function test_webhook_firmado_aplica_mejora_una_sola_vez(): void
    {
        $clave = $this->cotizar();
        $this->gateway->shouldReceive('actualizarSuscripcion')->once()->andReturnUsing(fn () => $this->resultadoStripe('open'));
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertOk();
        $this->resultadoStripe('paid');
        $gateway = $this->gateway;
        $gateway->shouldReceive('event')->andReturnUsing(fn ($payload, $signature) => (new StripeBillingGateway())->event($payload, $signature));
        $payload = json_encode(['id' => 'evt_mejora', 'type' => 'invoice.paid', 'data' => ['object' => $this->remote['latest_invoice']]]);
        $timestamp = time();
        $firma = hash_hmac('sha256', $timestamp . '.' . $payload, 'whsec_mejoras');
        for ($i = 0; $i < 2; $i++) {
            $this->call('POST', '/api/suscripcion/webhook', [], [], [], [
                'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
                'HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$firma",
            ], $payload)->assertOk();
        }
        $this->assertSame($this->pro->id, $this->fracc->fresh()->id_plan);
        $this->assertDatabaseCount('pagos_suscripcion', 2);
    }

    public function test_respuesta_perdida_y_renovacion_posterior_recuperan_factura_original(): void
    {
        $inicial = $this->remote['latest_invoice'];
        $clave = $this->cotizar();
        $this->gateway->shouldReceive('actualizarSuscripcion')->once()->andReturnUsing(function () {
            $this->resultadoStripe('paid');
            throw \Stripe\Exception\ApiConnectionException::factory('Respuesta perdida');
        });
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertStatus(502);
        $pagada = $this->remote['latest_invoice'];
        $this->remote['latest_invoice'] = array_replace($inicial, [
            'id' => 'in_nueva', 'billing_reason' => 'subscription_cycle', 'amount_paid' => 359900,
            'lines' => ['data' => [['period' => ['start' => now()->addDays(15)->timestamp, 'end' => now()->addDays(45)->timestamp]]]],
        ]);
        $this->gateway->shouldReceive('facturasMejora')->once()->andReturn([$pagada]);
        $this->postJson('/api/suscripcion/reconciliar')->assertOk()->assertJsonPath('plan.slug', 'pro');
        $this->assertDatabaseCount('pagos_suscripcion', 3);
    }

    public function test_lineas_guardadas_en_otro_orden_no_invalidan_cotizacion(): void
    {
        $clave = $this->cotizar();
        $mejora = MejoraSuscripcion::sole();
        $datos = $mejora->datos;
        $datos['lineas'] = array_reverse($datos['lineas'], true);
        $mejora->update(['datos' => $datos]);
        $this->gateway->shouldReceive('actualizarSuscripcion')->once()->andReturnUsing(fn () => $this->resultadoStripe('paid'));
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertOk()->assertJsonPath('plan.slug', 'pro');
    }

    public function test_reintento_fuera_de_ventana_no_envia_otro_cobro(): void
    {
        $clave = $this->cotizar();
        MejoraSuscripcion::where('clave', $clave)->update(['estado' => 'enviando', 'enviado_at' => now()->subHours(24)]);
        $this->postJson('/api/suscripcion/mejora/confirmar', ['clave' => $clave])->assertStatus(409);
        $this->assertDatabaseCount('pagos_suscripcion', 1);
    }
}
