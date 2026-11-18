<?php

namespace Tests\Feature;

use App\Models\CheckoutSuscripcion;
use App\Models\Fraccionamiento;
use App\Models\Plan;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\PlanService;
use App\Services\StripeBillingGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SuscripcionTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;
    private Fraccionamiento $fracc;
    private Plan $gratis;
    private Plan $pro;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe_billing.webhook_secret' => 'whsec_pruebas_fixly']);
        $this->gratis = Plan::create(['nombre' => 'Gratis', 'slug' => 'gratis', 'precio' => 0, 'activo' => true]);
        $this->pro = Plan::create(['nombre' => 'Pro', 'slug' => 'pro', 'precio' => 3599, 'activo' => true]);
        Rol::create(['nombre' => 'Administrador', 'descripcion' => 'Administración']);
        Rol::create(['nombre' => 'Residente', 'descripcion' => 'Residente']);
        $this->fracc = Fraccionamiento::create(['nombre' => 'Prueba', 'id_plan' => $this->gratis->id, 'activo' => true]);
        $this->admin = Usuario::create([
            'nombre' => 'Admin', 'email' => 'admin@example.com', 'password' => 'password',
            'id_fraccionamiento' => $this->fracc->id, 'id_rol' => 1, 'activo' => true,
        ]);
        Sanctum::actingAs($this->admin);
    }

    private function gateway(): \Mockery\MockInterface
    {
        $mock = Mockery::mock(StripeBillingGateway::class)->makePartial();
        $mock->shouldReceive('recuperarSession')->andReturn(null)->byDefault();
        $this->app->instance(StripeBillingGateway::class, $mock);
        return $mock;
    }

    private function intento(): CheckoutSuscripcion
    {
        $this->fracc->forceFill(['stripe_billing_customer_id' => 'cus_fixly'])->save();
        return CheckoutSuscripcion::create([
            'clave' => '00000000-0000-4000-8000-000000000001',
            'id_fraccionamiento' => $this->fracc->id, 'id_plan' => $this->pro->id,
            'monto_centavos' => 359900, 'parametros' => [], 'expira_at' => now()->addMinutes(30),
            'stripe_session_id' => 'cs_fixly',
        ]);
    }

    private function remota(CheckoutSuscripcion $intento, string $invoice = 'in_primera', int $mes = 1): array
    {
        $inicio = now()->startOfDay()->addMonthsNoOverflow($mes - 1)->timestamp;
        $fin = now()->startOfDay()->addMonthsNoOverflow($mes)->timestamp;
        return [
            'id' => 'sub_fixly', 'customer' => 'cus_fixly', 'status' => 'active', 'cancel_at_period_end' => false,
            'metadata' => ['fixly_checkout' => $intento->clave, 'fixly_plan' => (string) $this->pro->id, 'fixly_fraccionamiento' => (string) $this->fracc->id],
            'items' => ['data' => [[
                'quantity' => 1,
                'price' => ['currency' => 'mxn', 'unit_amount' => 359900, 'recurring' => ['interval' => 'month', 'interval_count' => 1]],
            ]]],
            'latest_invoice' => [
                'id' => $invoice, 'customer' => 'cus_fixly', 'status' => 'paid', 'currency' => 'mxn', 'amount_paid' => 359900,
                'parent' => ['subscription_details' => ['subscription' => 'sub_fixly']],
                'lines' => ['data' => [['period' => ['start' => $inicio, 'end' => $fin]]]],
            ],
        ];
    }

    private function evento(array $objeto, string $tipo = 'customer.subscription.updated')
    {
        $json = json_encode(['id' => 'evt_prueba', 'type' => $tipo, 'data' => ['object' => $objeto]]);
        $timestamp = time();
        $firma = hash_hmac('sha256', $timestamp . '.' . $json, 'whsec_pruebas_fixly');
        return $this->call('POST', '/api/suscripcion/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => "t=$timestamp,v1=$firma",
        ], $json);
    }

    private function sesionConfirmada(CheckoutSuscripcion $intento): array
    {
        return [
            'id' => 'cs_fixly', 'customer' => 'cus_fixly', 'mode' => 'subscription',
            'status' => 'complete', 'subscription' => 'sub_fixly',
            'metadata' => ['fixly_checkout' => $intento->clave],
        ];
    }

    public function test_recupera_pago_sin_webhook_y_no_duplica_al_llegar_evento(): void
    {
        $intento = $this->intento();
        $remote = $this->remota($intento);
        $mock = $this->gateway();
        $mock->shouldNotReceive('checkout');
        $mock->shouldReceive('session')->with('cs_fixly')->twice()->andReturn($this->sesionConfirmada($intento));
        $mock->shouldReceive('subscription')->with('sub_fixly')->andReturn($remote);
        $this->postJson('/api/suscripcion/reconciliar', ['session_id' => 'cs_ajena'])
            ->assertOk()->assertJsonPath('plan.slug', 'pro')->assertJsonPath('checkout_pendiente', null);
        $this->postJson('/api/suscripcion/reconciliar')->assertOk()->assertJsonPath('plan.slug', 'pro');
        $this->evento($remote['latest_invoice'], 'invoice.paid')->assertOk();
        $this->assertDatabaseCount('pagos_suscripcion', 1);
        $this->assertDatabaseCount('historial_suscripciones', 1);
        $this->assertDatabaseCount('cancelaciones', 0);
        $this->assertTrue($this->fracc->fresh()->plan_expires_at->isFuture());
    }

    public function test_reconciliar_no_activa_factura_pendiente(): void
    {
        $intento = $this->intento();
        $remote = $this->remota($intento);
        $remote['latest_invoice']['status'] = 'open';
        $remote['latest_invoice']['amount_paid'] = 0;
        $mock = $this->gateway();
        $mock->shouldReceive('session')->andReturn($this->sesionConfirmada($intento));
        $mock->shouldReceive('subscription')->andReturn($remote);
        $this->postJson('/api/suscripcion/reconciliar')->assertOk()->assertJsonPath('plan.slug', 'gratis');
        $this->assertDatabaseCount('pagos_suscripcion', 0);
    }

    public function test_reconciliar_rechaza_sesion_de_otro_cliente(): void
    {
        $session = $this->sesionConfirmada($this->intento());
        $session['customer'] = 'cus_ajeno';
        $mock = $this->gateway();
        $mock->shouldReceive('session')->andReturn($session);
        $mock->shouldNotReceive('subscription');
        $this->postJson('/api/suscripcion/reconciliar')->assertStatus(409);
        $this->assertDatabaseCount('suscripciones', 0);
    }

    public function test_reconciliar_rechaza_suscripcion_de_otra_contratacion(): void
    {
        $intento = $this->intento();
        $remote = $this->remota($intento);
        $remote['metadata']['fixly_checkout'] = 'otra';
        $mock = $this->gateway();
        $mock->shouldReceive('session')->andReturn($this->sesionConfirmada($intento));
        $mock->shouldReceive('subscription')->once()->andReturn($remote);
        $this->postJson('/api/suscripcion/reconciliar')->assertStatus(409);
        $this->assertDatabaseCount('suscripciones', 0);
    }

    public function test_reconciliar_fallo_de_stripe_no_crea_cobro(): void
    {
        $this->intento();
        $mock = $this->gateway();
        $mock->shouldNotReceive('checkout');
        $mock->shouldReceive('session')->andThrow(\Stripe\Exception\ApiConnectionException::factory('Fallo simulado'));
        $this->postJson('/api/suscripcion/reconciliar')->assertStatus(502);
        $this->assertDatabaseCount('pagos_suscripcion', 0);
    }

    public function test_checkout_usa_precio_del_servidor_y_no_activa_plan(): void
    {
        $mock = $this->gateway();
        $mock->shouldReceive('customer')->once()->andReturn('cus_fixly');
        $mock->shouldReceive('checkout')->once()->withArgs(function ($params, $key) {
            $this->assertSame('subscription', $params['mode']);
            $this->assertSame(['card'], $params['payment_method_types']);
            $this->assertSame(359900, $params['line_items'][0]['price_data']['unit_amount']);
            $this->assertSame('month', $params['line_items'][0]['price_data']['recurring']['interval']);
            $this->assertStringStartsWith('fixly-checkout-', $key);
            return true;
        })->andReturn(['id' => 'cs_fixly', 'status' => 'open', 'url' => 'https://checkout.stripe.com/prueba']);

        $this->postJson('/api/suscripcion/checkout', ['id_plan' => $this->pro->id, 'precio' => 1])->assertOk();
        $this->assertSame($this->gratis->id, $this->fracc->fresh()->id_plan);
        $this->assertDatabaseCount('suscripciones', 0);
    }

    public function test_reutiliza_checkout_abierto(): void
    {
        $this->intento();
        $mock = $this->gateway();
        $mock->shouldNotReceive('checkout');
        $mock->shouldReceive('session')->with('cs_fixly')->twice()
            ->andReturn(['id' => 'cs_fixly', 'status' => 'open', 'url' => 'https://checkout.stripe.com/prueba']);
        $this->postJson('/api/suscripcion/checkout', ['id_plan' => $this->pro->id])->assertOk();
        $this->assertDatabaseCount('checkouts_suscripcion', 1);
    }

    public function test_no_crea_otro_checkout_si_el_primero_espera_webhook(): void
    {
        $this->intento();
        $this->gateway()->shouldReceive('session')->once()->andReturn(['status' => 'complete']);
        $this->postJson('/api/suscripcion/checkout', ['id_plan' => $this->pro->id])->assertStatus(409);
        $this->assertDatabaseCount('checkouts_suscripcion', 1);
    }

    public function test_plan_gratis_o_inactivo_no_se_cobra(): void
    {
        $this->postJson('/api/suscripcion/checkout', ['id_plan' => $this->gratis->id])->assertUnprocessable();
        $this->pro->update(['activo' => false]);
        $this->postJson('/api/suscripcion/checkout', ['id_plan' => $this->pro->id])->assertUnprocessable();
    }

    public function test_residente_no_puede_contratar_ni_ver_facturacion_de_la_empresa(): void
    {
        $this->admin->id_rol = 2;
        Sanctum::actingAs($this->admin);
        $this->getJson('/api/suscripcion')->assertForbidden();
        $this->postJson('/api/suscripcion/checkout', ['id_plan' => $this->pro->id])->assertForbidden();
        $this->postJson('/api/suscripcion/portal')->assertForbidden();
        $this->postJson('/api/suscripcion/reconciliar')->assertForbidden();
    }

    public function test_no_se_puede_activar_plan_o_extender_vigencia_desde_fraccionamiento(): void
    {
        foreach (['id_plan' => $this->pro->id, 'plan_expires_at' => '2099-01-01', 'stripe_billing_customer_id' => 'cus_otro'] as $campo => $valor) {
            $this->putJson('/api/fraccionamiento', [$campo => $valor])->assertUnprocessable();
        }
        $this->assertSame($this->gratis->id, $this->fracc->fresh()->id_plan);
    }

    public function test_firma_invalida_no_activa_plan(): void
    {
        $this->postJson('/api/suscripcion/webhook', ['type' => 'invoice.paid'])->assertStatus(400);
        $this->assertDatabaseCount('suscripciones', 0);
    }

    public function test_factura_pagada_activa_plan_sin_duplicar_por_reentrega(): void
    {
        $remote = $this->remota($this->intento());
        $this->gateway()->shouldReceive('subscription')->with('sub_fixly')->andReturn($remote);
        $this->evento($remote['latest_invoice'], 'invoice.paid')->assertOk();
        $this->evento($remote['latest_invoice'], 'invoice.paid')->assertOk();
        $this->assertDatabaseCount('suscripciones', 1);
        $this->assertDatabaseCount('pagos_suscripcion', 1);
        $this->assertDatabaseCount('historial_suscripciones', 1);
        $this->assertSame($this->pro->id, $this->fracc->fresh()->id_plan);
        $this->assertTrue($this->fracc->fresh()->plan_expires_at->isFuture());
    }

    public function test_renovacion_extiende_periodo_y_evento_atrasado_no_lo_reduce(): void
    {
        $attempt = $this->intento();
        $primera = $this->remota($attempt);
        $segunda = $this->remota($attempt, 'in_renovacion', 2);
        $actual = $primera;
        $this->gateway()->shouldReceive('subscription')->andReturnUsing(function () use (&$actual) { return $actual; });
        $this->evento($primera)->assertOk();
        $actual = $segunda;
        $this->evento($segunda['latest_invoice'], 'invoice.paid')->assertOk();
        $fin = $this->fracc->fresh()->plan_expires_at->timestamp;
        $this->evento($primera['latest_invoice'], 'invoice.paid')->assertOk();
        $this->assertSame($fin, $this->fracc->fresh()->plan_expires_at->timestamp);
        $this->assertDatabaseCount('pagos_suscripcion', 2);
    }

    public function test_pago_fallido_no_extiende_periodo_y_vencimiento_aplica_plan_gratis(): void
    {
        $attempt = $this->intento();
        $actual = $this->remota($attempt);
        $this->gateway()->shouldReceive('subscription')->andReturnUsing(function () use (&$actual) { return $actual; });
        $this->evento($actual)->assertOk();
        $fin = $this->fracc->fresh()->plan_expires_at;
        $actual['status'] = 'past_due';
        $actual['latest_invoice']['id'] = 'in_fallida';
        $actual['latest_invoice']['status'] = 'open';
        $actual['latest_invoice']['amount_paid'] = 0;
        $this->evento($actual['latest_invoice'], 'invoice.payment_failed')->assertOk();
        $this->assertSame($fin->timestamp, $this->fracc->fresh()->plan_expires_at->timestamp);
        $this->travelTo($fin->copy()->addSecond());
        $this->getJson('/api/suscripcion')->assertOk()->assertJsonPath('plan.slug', 'gratis');
        $this->assertSame('gratis', app(PlanService::class)->planVigente($this->fracc->fresh())->slug);
        $this->assertDatabaseCount('pagos_suscripcion', 1);
    }

    public static function modosCancelacion(): array
    {
        return ['clasico' => [true], 'flexible' => [false]];
    }

    #[DataProvider('modosCancelacion')]
    public function test_cancelacion_conserva_periodo_pagado_y_desactiva_renovacion(bool $alFinal): void
    {
        $remote = $this->remota($this->intento());
        $remote['cancel_at_period_end'] = $alFinal;
        $remote['canceled_at'] = now()->timestamp;
        $remote['cancel_at'] = $remote['latest_invoice']['lines']['data'][0]['period']['end'];
        $remote['cancellation_details'] = ['feedback' => 'too_expensive', 'comment' => 'El precio supera el presupuesto.', 'reason' => 'cancellation_requested'];
        $this->gateway()->shouldReceive('subscription')->andReturn($remote);
        $this->evento($remote)->assertOk();
        $this->travel(1)->minutes();
        $this->evento($remote)->assertOk();
        $this->assertDatabaseCount('cancelaciones', 1);
        $this->assertDatabaseHas('cancelaciones', [
            'id_suscripcion' => \App\Models\Suscripcion::firstOrFail()->id,
            'id_fraccionamiento' => $this->fracc->id,
            'motivo_categoria' => 'precio',
            'efectiva_al_vencer' => true,
            'fecha_cancelacion' => \Carbon\Carbon::createFromTimestamp($remote['canceled_at'], config('app.timezone'))->toDateTimeString(),
            'fecha_efectiva' => $this->fracc->fresh()->plan_expires_at->toDateString(),
            'cancelado_por' => null,
        ]);
        $detalle = json_decode(\Illuminate\Support\Facades\DB::table('cancelaciones')->value('detalle'), true);
        $this->assertSame($remote['cancellation_details'], $detalle['cancellation_details']);
        $this->getJson('/api/suscripcion')->assertOk()->assertJsonPath('suscripcion.renovacion_automatica', false)->assertJsonPath('plan.slug', 'pro');
        $this->postJson('/api/suscripcion/checkout', ['id_plan' => $this->pro->id])->assertStatus(409);
    }

    #[DataProvider('modosCancelacion')]
    public function test_cancelacion_final_no_duplica_solicitud_y_vencimiento_aplica_gratis(bool $alFinal): void
    {
        $actual = $this->remota($this->intento());
        $actual['cancel_at_period_end'] = $alFinal;
        $actual['canceled_at'] = now()->timestamp;
        $actual['cancel_at'] = $actual['latest_invoice']['lines']['data'][0]['period']['end'];
        $this->gateway()->shouldReceive('subscription')->andReturnUsing(function () use (&$actual) { return $actual; });
        $this->evento($actual)->assertOk();
        $this->travelTo($this->fracc->fresh()->plan_expires_at->addSecond());
        $actual['status'] = 'canceled';
        $actual['ended_at'] = $actual['cancel_at'];
        $this->evento($actual, 'customer.subscription.deleted')->assertOk();
        $this->assertDatabaseCount('cancelaciones', 1);
        $this->getJson('/api/suscripcion')->assertOk()->assertJsonPath('plan.slug', 'gratis');
    }

    #[DataProvider('modosCancelacion')]
    public function test_reactivar_y_volver_a_cancelar_conserva_ambas_solicitudes(bool $alFinal): void
    {
        $actual = $this->remota($this->intento());
        $actual['cancel_at_period_end'] = $alFinal;
        $actual['cancel_at'] = $actual['latest_invoice']['lines']['data'][0]['period']['end'];
        $actual['canceled_at'] = now()->timestamp;
        $this->gateway()->shouldReceive('subscription')->andReturnUsing(function () use (&$actual) { return $actual; });
        $this->evento($actual)->assertOk();
        $actual['cancel_at_period_end'] = false;
        $actual['cancel_at'] = null;
        $actual['canceled_at'] = null;
        $this->evento($actual)->assertOk();
        $this->getJson('/api/suscripcion')->assertOk()->assertJsonPath('suscripcion.renovacion_automatica', true);
        $this->travel(1)->minutes();
        $actual['cancel_at_period_end'] = $alFinal;
        $actual['cancel_at'] = $actual['latest_invoice']['lines']['data'][0]['period']['end'];
        $actual['canceled_at'] = now()->timestamp;
        $this->evento($actual)->assertOk();
        $this->evento($actual)->assertOk();
        $this->assertDatabaseCount('cancelaciones', 2);
    }

    #[DataProvider('modosCancelacion')]
    public function test_reconciliar_recupera_cancelacion_sin_webhook_y_no_duplica(bool $alFinal): void
    {
        $intento = $this->intento();
        $remote = $this->remota($intento);
        $remote['cancel_at_period_end'] = $alFinal;
        $remote['cancel_at'] = $remote['latest_invoice']['lines']['data'][0]['period']['end'];
        $remote['canceled_at'] = now()->timestamp;
        $remote['cancellation_details'] = ['feedback' => 'switched_service'];
        $mock = $this->gateway();
        $mock->shouldReceive('session')->andReturn($this->sesionConfirmada($intento));
        $mock->shouldReceive('subscription')->andReturn($remote);
        $this->postJson('/api/suscripcion/reconciliar')->assertOk()->assertJsonPath('suscripcion.renovacion_automatica', false);
        $this->evento($remote)->assertOk();
        $this->assertDatabaseCount('cancelaciones', 1);
        $this->assertDatabaseHas('cancelaciones', ['motivo_categoria' => 'cambio_plataforma']);
    }

    public function test_cancelacion_inmediata_sin_motivo_registra_fecha_real_y_no_duplica(): void
    {
        $remote = $this->remota($this->intento());
        $remote['status'] = 'canceled';
        $remote['canceled_at'] = now()->timestamp;
        $remote['ended_at'] = now()->timestamp;
        $this->gateway()->shouldReceive('subscription')->andReturn($remote);
        $this->evento($remote, 'customer.subscription.deleted')->assertOk();
        $this->evento($remote, 'customer.subscription.deleted')->assertOk();
        $this->assertDatabaseCount('cancelaciones', 1);
        $this->assertDatabaseHas('cancelaciones', [
            'motivo_categoria' => 'otro', 'efectiva_al_vencer' => false,
            'fecha_efectiva' => now()->toDateString(), 'cancelado_por' => null,
        ]);
    }

    public function test_no_acepta_factura_de_otro_cliente_o_monto(): void
    {
        $remote = $this->remota($this->intento());
        $remote['latest_invoice']['amount_paid'] = 1;
        $this->gateway()->shouldReceive('subscription')->andReturn($remote);
        $this->evento($remote)->assertStatus(500);
        $this->assertDatabaseCount('pagos_suscripcion', 0);
        $this->assertSame($this->gratis->id, $this->fracc->fresh()->id_plan);
    }

    public function test_estado_y_portal_solo_usan_cliente_del_fraccionamiento_autenticado(): void
    {
        $this->intento();
        $otra = Fraccionamiento::create(['nombre' => 'Otra', 'id_plan' => $this->gratis->id, 'activo' => true]);
        $otra->forceFill(['stripe_billing_customer_id' => 'cus_otra'])->save();
        $this->gateway()->shouldReceive('portal')->once()->with('cus_fixly', Mockery::type('string'))->andReturn('https://billing.stripe.com/prueba');
        $this->postJson('/api/suscripcion/portal', ['customer' => 'cus_otra'])->assertOk();
        $this->getJson('/api/suscripcion')->assertOk()->assertJsonPath('fraccionamiento.id', $this->fracc->id)->assertJsonMissing(['stripe_billing_customer_id' => 'cus_fixly']);
    }

    public function test_volver_con_url_de_exito_no_activa_plan(): void
    {
        $this->intento();
        $this->getJson('/api/suscripcion?resultado=exito&session_id=cs_falsa')
            ->assertOk()->assertJsonPath('plan.slug', 'gratis')->assertJsonPath('suscripcion', null);
    }

    public function test_reintento_tras_fallo_de_red_conserva_parametros_y_clave(): void
    {
        $mock = $this->gateway();
        $mock->shouldReceive('customer')->once()->andReturn('cus_fixly');
        $primera = null;
        $llamadas = 0;
        $mock->shouldReceive('checkout')->twice()->andReturnUsing(function ($params, $key) use (&$primera, &$llamadas) {
            if ($llamadas++ === 0) {
                $primera = [$params, $key];
                throw \Stripe\Exception\ApiConnectionException::factory('Fallo simulado');
            }
            $this->assertSame($primera, [$params, $key]);
            return ['id' => 'cs_recuperada', 'status' => 'open', 'url' => 'https://checkout.stripe.com/prueba'];
        });
        $this->postJson('/api/suscripcion/checkout', ['id_plan' => $this->pro->id])->assertStatus(502);
        $this->postJson('/api/suscripcion/checkout', ['id_plan' => $this->pro->id])->assertOk();
        $this->assertDatabaseCount('checkouts_suscripcion', 1);
    }

    public function test_no_activa_suscripcion_con_cliente_de_otro_fraccionamiento(): void
    {
        $remote = $this->remota($this->intento());
        $remote['customer'] = 'cus_ajeno';
        $this->gateway()->shouldReceive('subscription')->andReturn($remote);
        $this->evento($remote)->assertStatus(500);
        $this->assertDatabaseCount('suscripciones', 0);
        $this->assertSame($this->gratis->id, $this->fracc->fresh()->id_plan);
    }

    public function test_checkout_completo_sin_factura_pagada_no_activa_plan(): void
    {
        $attempt = $this->intento();
        $remote = $this->remota($attempt);
        $remote['status'] = 'incomplete';
        $remote['latest_invoice']['status'] = 'open';
        $remote['latest_invoice']['amount_paid'] = 0;
        $this->gateway()->shouldReceive('subscription')->andReturn($remote);
        $this->evento(['subscription' => 'sub_fixly', 'metadata' => ['fixly_checkout' => $attempt->clave]], 'checkout.session.completed')->assertOk();
        $this->assertSame($this->gratis->id, $this->fracc->fresh()->id_plan);
        $this->assertDatabaseCount('pagos_suscripcion', 0);
    }

    public function test_catalogo_excluye_planes_inactivos_y_usa_precio_real(): void
    {
        Plan::create(['nombre' => 'Oculto', 'slug' => 'oculto', 'precio' => 99, 'activo' => false]);
        $this->getJson('/api/planes')->assertOk()->assertJsonCount(2)->assertJsonPath('1.precio', '3599.00');
    }
}
