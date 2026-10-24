<?php

namespace Tests\Feature;

use App\Models\{Cargo, CuentaStripe, IntentoPagoStripe, Usuario};
use App\Services\StripeConnectGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Notification};
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;

class StripePagoConnectTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $residente;
    private Cargo $cargo;
    private CuentaStripe $cuenta;
    private $httpOriginal;
    private $transport;
    private int $peticiones = 0;
    private int $nivelPrueba;
    private bool $habilitada = true;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.stripe.secret' => 'sk_test_simulada', 'services.stripe.key' => 'pk_test_simulada',
            'services.stripe.webhook_secret' => 'whsec_plataforma', 'services.stripe.connect_webhook_secret' => 'whsec_connect']);
        Notification::fake();
        $f = DB::table('fraccionamientos')->insertGetId(['nombre' => 'Prueba', 'activo' => true]);
        DB::table('roles')->insert([['id' => 1, 'nombre' => 'Administrador', 'descripcion' => 'Prueba'], ['id' => 2, 'nombre' => 'Residente', 'descripcion' => 'Prueba']]);
        $this->residente = Usuario::create(['id_fraccionamiento' => $f, 'id_rol' => 2, 'nombre' => 'Prueba', 'email' => 'cuotas@example.com', 'password' => 'password', 'activo' => true]);
        $s = DB::table('status_lote')->insertGetId(['nombre' => 'Activo']);
        $lote = DB::table('lotes')->insertGetId(['numero' => 'A-1', 'manzana' => 'A', 'id_statuslote' => $s, 'id_fraccionamiento' => $f, 'activo' => true]);
        $this->cargo = Cargo::create(['id_lote' => $lote, 'id_usuario' => $this->residente->id, 'id_fraccionamiento' => $f,
            'monto' => 100, 'pago_total' => 100, 'monto_recargo' => 0, 'origen' => 'periodico',
            'fecha_emision' => now(), 'fecha_vencimiento' => now()->addDay(), 'estatus' => 'pendiente', 'activo' => true]);
        $this->cuenta = CuentaStripe::create(['id_fraccionamiento' => $f, 'livemode' => false, 'clave' => (string) Str::uuid(),
            'stripe_account_id' => 'acct_fraccionamiento', 'charges_enabled' => true, 'payouts_enabled' => false]);
        $gateway = \Mockery::mock(StripeConnectGateway::class)->makePartial();
        $gateway->shouldReceive('livemode')->andReturn(false);
        $gateway->shouldReceive('cuenta')->with('acct_fraccionamiento')->andReturnUsing(fn () => [
            'id' => $this->cuenta->stripe_account_id,
            'metadata' => ['fixly_entorno' => 'test', 'fixly_clave' => $this->cuenta->clave, 'fraccionamiento_id' => (string) $f],
            'controller' => ['fees' => ['payer' => 'account'], 'losses' => ['payments' => 'stripe'], 'stripe_dashboard' => ['type' => 'full']],
            'charges_enabled' => $this->habilitada, 'payouts_enabled' => false, 'details_submitted' => true,
        ]);
        $this->app->instance(StripeConnectGateway::class, $gateway);
        $this->httpOriginal = ApiRequestor::httpClient();
        $http = \Mockery::mock(ClientInterface::class);
        $http->shouldReceive('request')->andReturnUsing(function ($method, $url, $headers, $params) {
            $this->peticiones++;
            $this->assertSame($this->nivelPrueba, DB::transactionLevel(), 'La llamada a Stripe debe ocurrir después de persistir el intento.');
            if (!$this->transport) throw new \RuntimeException('Petición inesperada a Stripe.');
            return ($this->transport)($method, $url, $headers, $params);
        });
        ApiRequestor::setHttpClient($http);
        $this->nivelPrueba = DB::transactionLevel();
        Sanctum::actingAs($this->residente);
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient($this->httpOriginal);
        parent::tearDown();
    }

    private function pi(array $params, string $id = 'pi_cuota', string $status = 'requires_payment_method'): array
    {
        return ['id' => $id, 'object' => 'payment_intent', 'status' => $status, 'amount' => $params['amount'],
            'amount_received' => $status === 'succeeded' ? $params['amount'] : 0, 'currency' => 'mxn', 'livemode' => false,
            'client_secret' => $id.'_secret_simulada', 'application_fee_amount' => $params['application_fee_amount'] ?? null,
            'metadata' => $params['metadata']];
    }

    public function test_aviso_de_tarjeta_identifica_al_pagador_en_un_lote_compartido(): void
    {
        $anterior = $this->residente;
        $pagador = Usuario::create(['id_fraccionamiento' => $anterior->id_fraccionamiento, 'id_rol' => 2,
            'nombre' => 'Pagador', 'email' => 'pagador@example.com', 'password' => 'password', 'activo' => true]);
        $admin = Usuario::create(['id_fraccionamiento' => $anterior->id_fraccionamiento, 'id_rol' => 1,
            'nombre' => 'Admin', 'email' => 'admin.shared@example.com', 'password' => 'password', 'activo' => true]);
        $tipo = \App\Models\TipoResidente::create(['nombre' => 'Propietario', 'activo' => true]);
        foreach ([$anterior, $pagador] as $persona) {
            \App\Models\LoteUsuario::create(['id_lote' => $this->cargo->id_lote, 'id_usuario' => $persona->id,
                'id_tipo_residente' => $tipo->id, 'activo' => true]);
        }
        $this->residente = $pagador;
        $this->cargo->update(['id_usuario' => $pagador->id]);
        Sanctum::actingAs($pagador);
        $pi = null;
        $this->transport = function ($m, $u, $h, $p) use (&$pi) {
            if ($m === 'post') $pi = $this->pi($p);
            return $this->respuesta($pi);
        };
        $this->iniciar()->assertOk();
        $pi['status'] = 'succeeded'; $pi['amount_received'] = 10000;
        $this->evento($pi)->assertOk();
        $aviso = \App\Models\Notificacion::where('id_usuario', $admin->id)->latest('id')->firstOrFail();
        $this->assertStringContainsString('perteneciente a Pagador', $aviso->descripcion);
        $this->assertDatabaseHas('pagos', ['id_cargo' => $this->cargo->id, 'id_usuario' => $pagador->id, 'monto' => 100]);
    }

    private function respuesta(array $pi): array { return [json_encode($pi), 200, []]; }
    private function iniciar(): \Illuminate\Testing\TestResponse { return $this->postJson('/api/pagos/stripe/intent', ['id_cargo' => $this->cargo->id]); }
    private function evento(array $pi, string $tipo = 'payment_intent.succeeded', ?string $cuenta = 'acct_fraccionamiento', bool $live = false): \Illuminate\Testing\TestResponse
    {
        $data = ['id' => 'evt_prueba', 'object' => 'event', 'type' => $tipo, 'livemode' => $live, 'data' => ['object' => $pi]];
        if ($cuenta !== null) $data['account'] = $cuenta;
        $body = json_encode($data);
        $t = time();
        $secreto = $cuenta === null ? 'whsec_plataforma' : 'whsec_connect';
        $sig = 't='.$t.',v1='.hash_hmac('sha256', $t.'.'.$body, $secreto);
        return $this->call('POST', $cuenta === null ? '/api/pagos/stripe/webhook' : '/api/stripe-connect/webhook', [], [], [],
            ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $sig], $body);
    }

    public function test_cuota_utiliza_cuenta_propia_sin_comision_e_ignora_importe_del_cliente(): void
    {
        $this->transport = function ($method, $url, $headers, $params) {
            $this->assertSame('post', $method);
            $this->assertContains('Stripe-Account: acct_fraccionamiento', $headers);
            $this->assertSame(10000, $params['amount']);
            $this->assertSame(0, $params['application_fee_amount']);
            $intento = IntentoPagoStripe::sole();
            $this->assertContains('Idempotency-Key: cargo-'.$this->cargo->id.'-attempt-'.$intento->clave, $headers);
            $this->assertSame($intento->clave, $params['metadata']['fixly_intento']);
            return $this->respuesta($this->pi($params));
        };
        $this->postJson('/api/pagos/stripe/intent', ['id_cargo' => $this->cargo->id, 'amount' => 1, 'stripe_account_id' => 'acct_ajena'])
            ->assertOk()->assertJsonPath('stripe_account_id', 'acct_fraccionamiento')->assertJsonPath('publishable_key', 'pk_test_simulada')->assertJsonPath('amount', 100);
        $this->assertDatabaseCount('intentos_pago_stripe', 1);
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_comision_de_reporte_permanece_en_fixly_sin_exigir_connect(): void
    {
        $this->cargo->update(['origen' => 'reporte']);
        $this->cuenta->delete();
        $this->transport = function ($method, $url, $headers, $params) {
            $this->assertNotContains('Stripe-Account: acct_fraccionamiento', $headers);
            $this->assertArrayNotHasKey('application_fee_amount', $params);
            return $this->respuesta($this->pi($params, 'pi_reporte'));
        };
        $this->iniciar()->assertOk()->assertJsonPath('stripe_account_id', null);
        $this->assertNull(IntentoPagoStripe::sole()->stripe_account_id);
    }

    public function test_reporte_historico_se_reconoce_por_concepto(): void
    {
        $concepto = DB::table('concepto_pago')->insertGetId(['nombre' => 'Comisión por gestion de reporte', 'id_fraccionamiento' => $this->cargo->id_fraccionamiento,
            'monto_base' => 100, 'periodicidad' => 'unico', 'activo' => true]);
        $this->cargo->update(['id_concepto_pago' => $concepto]);
        $this->cuenta->delete();
        $this->transport = fn ($m, $u, $h, $p) => $this->respuesta($this->pi($p));
        $this->iniciar()->assertOk()->assertJsonPath('stripe_account_id', null);
    }

    public function test_cuota_sin_cuenta_o_sin_cobros_habilitados_no_recae_en_fixly(): void
    {
        $this->habilitada = false;
        $this->iniciar()->assertStatus(409);
        $this->cuenta->delete();
        $this->iniciar()->assertStatus(409);
        $this->assertSame(0, $this->peticiones);
        $this->assertDatabaseCount('intentos_pago_stripe', 0);
    }

    public function test_respuesta_perdida_reutiliza_clave_y_quote_persistidos(): void
    {
        $paramsOriginales = null;
        $headersOriginales = null;
        $this->transport = function ($m, $u, $h, $p) use (&$paramsOriginales, &$headersOriginales) {
            if ($this->peticiones === 1) {
                $paramsOriginales = $p; $headersOriginales = $h;
                throw new \Stripe\Exception\ApiConnectionException('Respuesta perdida');
            }
            $this->assertSame($paramsOriginales, $p);
            $this->assertSame(array_values(array_filter($headersOriginales, fn ($v) => str_starts_with($v, 'Idempotency-Key:'))),
                array_values(array_filter($h, fn ($v) => str_starts_with($v, 'Idempotency-Key:'))));
            return $this->respuesta($this->pi($p));
        };
        $this->iniciar()->assertStatus(502);
        $this->assertNull(IntentoPagoStripe::sole()->stripe_payment_intent_id);
        // La API impide editar importes mientras hay un intento abierto.
        $this->residente->update(['email' => 'nuevo@example.com']);
        $this->iniciar()->assertOk()->assertJsonPath('amount', 100);
        $this->assertDatabaseCount('intentos_pago_stripe', 1);
    }

    public function test_webhook_conectado_confirma_pago_y_reintentos_no_duplican(): void
    {
        $this->postJson('/api/push/subscribe', ['endpoint' => 'https://push.example.com/prueba',
            'keys' => ['auth' => 'simulada', 'p256dh' => 'simulada']])->assertOk();
        $pi = null;
        $this->transport = function ($method, $u, $headers, $params) use (&$pi) {
            $this->assertContains('Stripe-Account: acct_fraccionamiento', $headers);
            if ($method === 'post') $pi = $this->pi($params);
            return $this->respuesta($pi);
        };
        $this->iniciar()->assertOk();
        $pi['status'] = 'succeeded'; $pi['amount_received'] = 10000;
        $this->evento($pi)->assertOk();
        $this->evento($pi)->assertOk();
        $this->iniciar()->assertOk()->assertJsonPath('status', 'succeeded')->assertJsonMissingPath('client_secret');
        $this->assertDatabaseHas('pagos', ['id_cargo' => $this->cargo->id, 'monto' => 100, 'referencia' => 'pi_cuota']);
        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseHas('cargos', ['id' => $this->cargo->id, 'estatus' => 'pagado']);
        Notification::assertSentToTimes($this->residente, \App\Notifications\PagoConfirmadoNotification::class, 1);
    }

    public function test_pago_se_recupera_por_consulta_si_falta_webhook(): void
    {
        $pi = null;
        $this->transport = function ($m, $u, $h, $p) use (&$pi) {
            if ($m === 'post') $pi = $this->pi($p);
            return $this->respuesta($pi);
        };
        $this->iniciar()->assertOk();
        $pi['status'] = 'succeeded'; $pi['amount_received'] = 10000;
        $this->iniciar()->assertOk()->assertJsonPath('status', 'succeeded')->assertJsonMissingPath('client_secret');
        $this->assertDatabaseCount('pagos', 1);
    }

    public function test_tarjeta_rechazada_reutiliza_intent_y_evento_atrasado_no_revierte_pago(): void
    {
        $pi = null;
        $this->transport = function ($m, $u, $h, $p) use (&$pi) {
            if ($m === 'post') $pi = $this->pi($p);
            return $this->respuesta($pi);
        };
        $this->iniciar()->assertOk();
        $eventoFallido = $pi;
        $this->evento($eventoFallido, 'payment_intent.payment_failed')->assertOk();
        $this->iniciar()->assertOk()->assertJsonPath('payment_intent_id', 'pi_cuota');
        $this->assertDatabaseCount('intentos_pago_stripe', 1);
        $pi['status'] = 'succeeded'; $pi['amount_received'] = 10000;
        $this->evento($pi)->assertOk();
        $this->evento($eventoFallido, 'payment_intent.payment_failed')->assertOk();
        $this->assertDatabaseHas('cargos', ['id' => $this->cargo->id, 'estatus' => 'pagado', 'stripe_payment_status' => 'succeeded']);
        $this->assertDatabaseCount('pagos', 1);
    }

    public function test_evento_de_otra_cuenta_no_paga_y_entorno_ajeno_se_ignora(): void
    {
        $pi = null;
        $this->transport = function ($m, $u, $h, $p) use (&$pi) { $pi = $this->pi($p); return $this->respuesta($pi); };
        $this->iniciar()->assertOk();
        $pi['status'] = 'succeeded'; $pi['amount_received'] = 10000;
        $this->evento($pi, 'payment_intent.succeeded', 'acct_ajena')->assertStatus(500);
        $this->evento($pi, 'payment_intent.succeeded', 'acct_fraccionamiento', true)->assertOk();
        $this->assertSame(1, $this->peticiones);
        $this->assertDatabaseCount('pagos', 0);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('datosIncorrectos')]
    public function test_datos_del_proveedor_inconsistentes_no_registran_pago(string $campo, mixed $valor): void
    {
        $pi = null;
        $this->transport = function ($m, $u, $h, $p) use (&$pi) {
            if ($m === 'post') $pi = $this->pi($p);
            return $this->respuesta($pi);
        };
        $this->iniciar()->assertOk();
        $pi['status'] = 'succeeded'; $pi['amount_received'] = 10000;
        if (str_starts_with($campo, 'metadata.')) $pi['metadata'][substr($campo, 9)] = $valor;
        else $pi[$campo] = $valor;
        $this->evento($pi)->assertStatus(500);
        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseHas('cargos', ['id' => $this->cargo->id, 'estatus' => 'pendiente']);
    }
    public static function datosIncorrectos(): array
    {
        return [
            ['amount', 1], ['amount_received', 1], ['currency', 'usd'], ['livemode', true],
            ['application_fee_amount', 50], ['metadata.usuario_id', '999'], ['metadata.fraccionamiento_id', '999'],
        ];
    }

    public function test_intento_procesando_no_expone_formulario(): void
    {
        $this->transport = fn ($m, $u, $h, $p) => $this->respuesta($this->pi($p, 'pi_procesando', 'processing'));
        $this->iniciar()->assertOk()->assertJsonPath('status', 'processing')->assertJsonMissingPath('client_secret');
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_intento_sin_respuesta_mayor_a_23_horas_no_crea_otro(): void
    {
        $this->transport = fn () => throw new \Stripe\Exception\ApiConnectionException('Respuesta perdida');
        $this->iniciar()->assertStatus(502);
        $intento = IntentoPagoStripe::sole();
        $intento->update(['created_at' => now()->subHours(24)]);
        $this->iniciar()->assertStatus(409);
        $this->assertSame(1, $this->peticiones);
        $this->assertSame($intento->clave, $intento->fresh()->clave);
    }

    public function test_solo_intent_cancelado_permite_un_nuevo_intento(): void
    {
        $pi = null; $creados = 0; $keys = [];
        $this->transport = function ($m, $u, $h, $p) use (&$pi, &$creados, &$keys) {
            if ($m === 'post') {
                $pi = $this->pi($p, 'pi_intento_'.++$creados);
                $keys[] = IntentoPagoStripe::latest('id')->first()->clave;
            }
            return $this->respuesta($pi);
        };
        $this->iniciar()->assertOk();
        $pi['status'] = 'canceled';
        $this->evento($pi, 'payment_intent.canceled')->assertOk();
        $this->iniciar()->assertOk()->assertJsonPath('payment_intent_id', 'pi_intento_2');
        $this->assertNotSame($keys[0], $keys[1]);
        $this->assertDatabaseCount('intentos_pago_stripe', 2);
    }

    public function test_otro_residente_o_fraccionamiento_no_pueden_iniciar_el_cargo(): void
    {
        $ajeno = Usuario::create(['id_fraccionamiento' => $this->residente->id_fraccionamiento, 'id_rol' => 2, 'nombre' => 'Otro', 'email' => 'otro@example.com', 'password' => 'password', 'activo' => true]);
        Sanctum::actingAs($ajeno);
        $this->iniciar()->assertNotFound();
        $this->assertSame(0, $this->peticiones);
        $this->assertDatabaseCount('intentos_pago_stripe', 0);
    }

    public function test_webhook_sin_firma_valida_no_actualiza_datos(): void
    {
        $this->postJson('/api/stripe-connect/webhook', ['type' => 'payment_intent.succeeded'])->assertStatus(400);
        $this->postJson('/api/pagos/stripe/webhook', ['type' => 'payment_intent.succeeded'])->assertStatus(400);
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_pago_manual_no_compite_con_intento_de_tarjeta(): void
    {
        $this->transport = fn ($m, $u, $h, $p) => $this->respuesta($this->pi($p));
        $this->iniciar()->assertOk();
        $admin = Usuario::create(['id_fraccionamiento' => $this->residente->id_fraccionamiento, 'id_rol' => 1, 'nombre' => 'Admin', 'email' => 'admin@example.com', 'password' => 'password', 'activo' => true]);
        Sanctum::actingAs($admin);
        $this->postJson('/api/pagos', ['id_cargo' => $this->cargo->id, 'monto' => 100, 'metodo_pago' => 'efectivo'])->assertStatus(422);
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_webhook_recupera_id_del_intento_cuya_respuesta_se_perdio(): void
    {
        $pi = null;
        $this->transport = function ($m, $u, $h, $p) use (&$pi) {
            if ($m === 'post') {
                $pi = $this->pi($p, 'pi_respuesta_perdida', 'succeeded');
                throw new \Stripe\Exception\ApiConnectionException('Respuesta perdida');
            }
            return $this->respuesta($pi);
        };
        $this->iniciar()->assertStatus(502);
        $this->assertNull(IntentoPagoStripe::sole()->stripe_payment_intent_id);
        $this->evento($pi)->assertOk();
        $this->assertSame('pi_respuesta_perdida', IntentoPagoStripe::sole()->stripe_payment_intent_id);
        $this->assertDatabaseCount('pagos', 1);
    }

    public function test_webhook_de_reporte_se_confirma_en_la_plataforma(): void
    {
        $this->cargo->update(['origen' => 'reporte']);
        $pi = null;
        $this->transport = function ($m, $u, $h, $p) use (&$pi) {
            $this->assertNotContains('Stripe-Account: acct_fraccionamiento', $h);
            if ($m === 'post') $pi = $this->pi($p, 'pi_reporte');
            return $this->respuesta($pi);
        };
        $this->iniciar()->assertOk();
        $pi['status'] = 'succeeded'; $pi['amount_received'] = 10000;
        $this->evento($pi, 'payment_intent.succeeded', null)->assertOk();
        $this->assertDatabaseHas('pagos', ['referencia' => 'pi_reporte', 'monto' => 100]);
        $this->assertNull(IntentoPagoStripe::sole()->stripe_account_id);
    }

    public function test_respuesta_atrasada_no_reabre_formulario_si_webhook_ya_confirmo(): void
    {
        $pi = null;
        $this->transport = function ($m, $u, $h, $p) use (&$pi) {
            if ($m === 'post') {
                $pendiente = $this->pi($p);
                $pi = $this->pi($p, 'pi_cuota', 'succeeded');
                $this->evento($pi)->assertOk();
                return $this->respuesta($pendiente);
            }
            return $this->respuesta($pi);
        };
        $this->iniciar()->assertOk()->assertJsonPath('status', 'succeeded')->assertJsonMissingPath('client_secret');
        $this->assertDatabaseCount('pagos', 1);
        $this->assertSame('succeeded', IntentoPagoStripe::sole()->estatus);
    }

    public function test_solicitud_concurrente_reutiliza_el_intento_antes_de_recibir_respuesta(): void
    {
        $keys = [];
        $this->transport = function ($m, $u, $h, $p) use (&$keys) {
            $keys[] = IntentoPagoStripe::sole()->clave;
            if ($this->peticiones === 1) $this->iniciar()->assertOk();
            return $this->respuesta($this->pi($p));
        };
        $this->iniciar()->assertOk();
        $this->assertCount(2, $keys);
        $this->assertSame($keys[0], $keys[1]);
        $this->assertDatabaseCount('intentos_pago_stripe', 1);
    }

    public function test_cambio_de_entorno_no_crea_otro_intento_para_el_mismo_cargo(): void
    {
        $this->transport = fn ($m, $u, $h, $p) => $this->respuesta($this->pi($p));
        $this->iniciar()->assertOk();
        config(['services.stripe.secret' => 'sk_live_simulada', 'services.stripe.key' => 'pk_live_simulada']);
        $this->iniciar()->assertStatus(409);
        $this->assertSame(1, $this->peticiones);
        $this->assertDatabaseCount('intentos_pago_stripe', 1);
    }

    public function test_cruzar_vencimiento_cancela_intento_antes_de_renovar_importe(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-10-10 23:58:00', 'America/Mexico_City'));
        $this->cargo->update(['fecha_vencimiento' => '2026-10-10', 'monto_recargo' => 5]);
        $intentos = [];
        $cancelaciones = 0;
        $this->transport = function ($m, $u, $h, $p) use (&$intentos, &$cancelaciones) {
            if (str_ends_with($u, '/cancel')) {
                $cancelaciones++;
                $this->assertContains('Stripe-Account: acct_fraccionamiento', $h);
                $intentos['pi_1']['status'] = 'canceled';
                return $this->respuesta($intentos['pi_1']);
            }
            if ($m === 'post') {
                $id = 'pi_'.(count($intentos) + 1);
                if ($id === 'pi_2') $this->assertSame('canceled', $intentos['pi_1']['status']);
                $intentos[$id] = $this->pi($p, $id);
                return $this->respuesta($intentos[$id]);
            }
            return $this->respuesta($intentos[basename($u)]);
        };
        $this->iniciar()->assertOk()->assertJsonPath('amount', 100);
        $this->travelTo(\Carbon\Carbon::parse('2026-10-11 00:00:00', 'America/Mexico_City'));
        $this->iniciar()->assertOk()->assertJsonPath('amount', 105)->assertJsonPath('amount_updated', true)
            ->assertJsonPath('payment_intent_id', 'pi_2');
        $this->assertSame(1, $cancelaciones);
        $this->iniciar()->assertOk()->assertJsonPath('payment_intent_id', 'pi_2');
        $this->assertDatabaseCount('intentos_pago_stripe', 2);
        $this->assertDatabaseCount('pagos', 0);
        $intentos['pi_2']['status'] = 'succeeded';
        $intentos['pi_2']['amount_received'] = 10500;
        $this->evento($intentos['pi_2'])->assertOk();
        $this->assertDatabaseHas('pagos', ['id_cargo' => $this->cargo->id, 'monto' => 105]);
        $this->assertEquals(105, $this->cargo->fresh()->total_a_pagar);
    }

    public function test_cambio_de_dia_no_sustituye_pago_en_proceso(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-10-10 23:58:00', 'America/Mexico_City'));
        $this->cargo->update(['fecha_vencimiento' => '2026-10-10', 'monto_recargo' => 5]);
        $pi = null;
        $this->transport = function ($m, $u, $h, $p) use (&$pi) {
            $this->assertFalse(str_ends_with($u, '/cancel'));
            if ($m === 'post') $pi = $this->pi($p);
            return $this->respuesta($pi);
        };
        $this->iniciar()->assertOk();
        $pi['status'] = 'processing';
        $this->travelTo(\Carbon\Carbon::parse('2026-10-11 00:02:00', 'America/Mexico_City'));
        $this->iniciar()->assertOk()->assertJsonPath('status', 'processing')->assertJsonMissingPath('client_secret');
        $pi['status'] = 'succeeded';
        $pi['amount_received'] = 10000;
        $this->iniciar()->assertOk()->assertJsonPath('status', 'succeeded');
        $this->assertDatabaseCount('intentos_pago_stripe', 1);
        $this->assertDatabaseHas('pagos', ['monto' => 100]);
    }

    public function test_cancelacion_fallida_no_crea_otro_intento(): void
    {
        $pi = null;
        $this->transport = function ($m, $u, $h, $p) use (&$pi) {
            if (str_ends_with($u, '/cancel')) throw new \Stripe\Exception\ApiConnectionException('Sin respuesta');
            if ($m === 'post') $pi = $this->pi($p);
            return $this->respuesta($pi);
        };
        $this->iniciar()->assertOk();
        $this->cargo->update(['fecha_vencimiento' => now()->subDay(), 'monto_recargo' => 5]);
        $this->iniciar()->assertStatus(502);
        $this->assertDatabaseCount('intentos_pago_stripe', 1);
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_comision_sin_lote_se_puede_cobrar(): void
    {
        $this->cargo->update(['origen' => 'reporte', 'id_lote' => null]);
        $this->transport = fn ($m, $u, $h, $p) => $this->respuesta($this->pi($p));
        $this->getJson('/api/cargos')->assertOk()->assertJsonPath('0.id_lote', null);
        $this->iniciar()->assertOk()->assertJsonPath('amount', 100)->assertJsonPath('stripe_account_id', null);
    }

    public function test_conciliacion_tardia_conserva_fecha_de_operacion_y_centavos(): void
    {
        $this->cargo->update(['monto' => 100.25]);
        $pi = null;
        $this->transport = function ($m, $u, $h, $p) use (&$pi) {
            if ($m === 'post') $pi = $this->pi($p);
            return $this->respuesta($pi);
        };
        $this->iniciar()->assertOk()->assertJsonPath('amount', 100.25);
        $fechaReal = now()->subDays(2)->setTime(23, 59, 0);
        $pi['status'] = 'succeeded';
        $pi['amount_received'] = 10025;
        $pi['latest_charge'] = ['id' => 'ch_prueba', 'object' => 'charge', 'created' => $fechaReal->timestamp];
        $this->iniciar()->assertOk()->assertJsonPath('status', 'succeeded');
        $pago = \App\Models\Pago::sole();
        $this->assertSame('100.25', $pago->monto);
        $this->assertSame($fechaReal->toDateTimeString(), $pago->fecha_pago->toDateTimeString());
        $this->iniciar()->assertOk();
        $this->assertDatabaseCount('pagos', 1);
        $this->assertEquals(100.25, $this->cargo->fresh()->total_a_pagar);
    }

    public function test_confirmacion_concurrente_a_cancelacion_no_duplica_cobro(): void
    {
        $pi = null;
        $this->transport = function ($m, $u, $h, $p) use (&$pi) {
            if (str_ends_with($u, '/cancel')) {
                $pi['status'] = 'succeeded';
                $pi['amount_received'] = 10000;
                throw new \Stripe\Exception\InvalidRequestException('Ya fue aprobado');
            }
            if ($m === 'post') $pi = $this->pi($p);
            return $this->respuesta($pi);
        };
        $this->iniciar()->assertOk();
        $this->cargo->update(['fecha_vencimiento' => now()->subDay(), 'monto_recargo' => 5]);
        $this->iniciar()->assertOk()->assertJsonPath('status', 'succeeded')->assertJsonMissingPath('client_secret');
        $this->assertDatabaseCount('intentos_pago_stripe', 1);
        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseHas('pagos', ['monto' => 100]);
    }
}
