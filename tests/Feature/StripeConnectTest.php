<?php
namespace Tests\Feature;
use App\Models\{CuentaStripe, Fraccionamiento, Rol, Usuario};
use App\Services\StripeConnectGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
class StripeConnectTest extends TestCase {
    use RefreshDatabase;
    private Usuario $usuario;
    private $stripe;
    protected function setUp(): void {
        parent::setUp();
        $f = Fraccionamiento::create(['nombre' => 'Prueba', 'activo' => true]);
        $r = Rol::create(['nombre' => 'Administrador', 'descripcion' => 'Prueba']);
        $this->usuario = Usuario::create(['id_fraccionamiento' => $f->id, 'id_rol' => $r->id, 'nombre' => 'Prueba', 'email' => 'connect@example.com', 'password' => 'password', 'activo' => true]);
        $this->stripe = \Mockery::mock(StripeConnectGateway::class);
        $this->stripe->shouldReceive('livemode')->andReturn(false);
        $this->app->instance(StripeConnectGateway::class, $this->stripe);
        Sanctum::actingAs($this->usuario);
    }
    private function remote(CuentaStripe $c, bool $enabled = false): array {
        return ['id' => 'acct_prueba', 'metadata' => ['fraccionamiento_id' => (string) $c->id_fraccionamiento, 'fixly_clave' => $c->clave, 'fixly_entorno' => 'test'], 'controller' => ['fees' => ['payer' => 'account'], 'losses' => ['payments' => 'stripe'], 'stripe_dashboard' => ['type' => 'full']], 'charges_enabled' => $enabled, 'payouts_enabled' => $enabled, 'details_submitted' => $enabled, 'requirements' => ['currently_due' => $enabled ? [] : ['external_account']]];
    }
    public function test_onboarding_no_duplica_cuenta_y_reconcilia_estado_real(): void {
        $this->stripe->shouldReceive('crearCuenta')->once()->withArgs(function ($p, $key) {
            $this->assertSame('account', $p['controller']['fees']['payer']);
            $this->assertSame('stripe', $p['controller']['losses']['payments']);
            $this->assertSame('connect-'.CuentaStripe::sole()->clave, $key);
            return true;
        })->andReturnUsing(fn () => $this->remote(CuentaStripe::sole()));
        $this->stripe->shouldReceive('enlace')->twice()->with('acct_prueba')->andReturn('https://connect.stripe.com/prueba');
        $this->postJson('/api/stripe-connect/onboarding')->assertOk()->assertJsonPath('url', 'https://connect.stripe.com/prueba');
        $this->postJson('/api/stripe-connect/onboarding')->assertOk();
        $this->assertDatabaseCount('cuentas_stripe', 1);
        $this->getJson('/api/stripe-connect')->assertOk()->assertJsonPath('charges_enabled', false)->assertJsonMissingPath('clave');
        $this->stripe->shouldReceive('cuenta')->once()->with('acct_prueba')->andReturnUsing(fn () => $this->remote(CuentaStripe::sole(), true));
        $this->postJson('/api/stripe-connect/reconciliar')->assertOk()->assertJsonPath('charges_enabled', true);
    }
    public function test_respuesta_perdida_reutiliza_clave(): void {
        $keys = [];
        $this->stripe->shouldReceive('crearCuenta')->twice()->andReturnUsing(function ($p, $key) use (&$keys) {
            $keys[] = $key;
            if (count($keys) === 1) throw new \Stripe\Exception\ApiConnectionException('Respuesta perdida');
            return $this->remote(CuentaStripe::sole());
        });
        $this->stripe->shouldReceive('enlace')->once()->andReturn('https://connect.stripe.com/prueba');
        $this->postJson('/api/stripe-connect/onboarding')->assertStatus(502);
        $this->postJson('/api/stripe-connect/onboarding')->assertOk();
        $this->assertSame($keys[0], $keys[1]);
    }
    public function test_no_permite_costos_a_fixly_ni_cuentas_de_otro_fraccionamiento(): void {
        $this->stripe->shouldReceive('crearCuenta')->once()->andReturnUsing(function () {
            $remote = $this->remote(CuentaStripe::sole());
            $remote['controller']['fees']['payer'] = 'application';
            return $remote;
        });
        $this->postJson('/api/stripe-connect/onboarding')->assertStatus(409);
        $this->assertNull(CuentaStripe::sole()->stripe_account_id);
    }
    public function test_registra_diagnostico_sin_exponerlo_al_navegador(): void {
        \Illuminate\Support\Facades\Log::spy();
        $error = \Stripe\Exception\InvalidRequestException::factory(
            'Configura Connect. Clave sk_test_secretoSimulado', 400, null, null,
            ['Request-Id' => 'req_diagnostico', 'Idempotent-Replayed' => 'true'], 'invalid_request'
        );
        $this->stripe->shouldReceive('crearCuenta')->once()->andThrow($error);
        $this->postJson('/api/stripe-connect/onboarding')->assertStatus(502)->assertExactJson([
            'message' => 'No se pudo consultar Stripe. Actualiza el estado antes de reintentar.',
        ]);
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once()->with(
            'No se pudo consultar Stripe Connect.', \Mockery::on(fn ($contexto) =>
                $contexto['motivo'] === 'Configura Connect. Clave [REDACTADO]'
                && $contexto['codigo'] === 'invalid_request'
                && $contexto['estado_http'] === 400
                && $contexto['request_id'] === 'req_diagnostico'
                && $contexto['respuesta_repetida'] === true
                && !isset($contexto['body'], $contexto['headers'])
            )
        );
    }
    private function rechazoConnect(bool $repetido = true, int $status = 400): \Stripe\Exception\InvalidRequestException {
        return \Stripe\Exception\InvalidRequestException::factory(
            "You can only create new accounts if you've signed up for Connect, which you can do at https://dashboard.stripe.com/connect.",
            $status, null, null, ['Idempotent-Replayed' => $repetido ? 'true' : 'false']
        );
    }
    public function test_recupera_rechazo_guardado_con_nueva_clave_persistida(): void {
        $keys = [];
        $this->stripe->shouldReceive('crearCuenta')->twice()->andReturnUsing(function ($p, $key) use (&$keys) {
            $cuenta = CuentaStripe::sole();
            $this->assertSame('connect-'.$cuenta->clave, $key);
            $this->assertSame($cuenta->clave, $p['metadata']['fixly_clave']);
            $keys[] = $key;
            if (count($keys) === 1) throw $this->rechazoConnect();
            return $this->remote($cuenta);
        });
        $this->stripe->shouldReceive('enlace')->twice()->with('acct_prueba')->andReturn('https://connect.stripe.com/prueba');
        $this->postJson('/api/stripe-connect/onboarding')->assertOk();
        $this->postJson('/api/stripe-connect/onboarding')->assertOk();
        $this->assertNotSame($keys[0], $keys[1]);
        $this->assertDatabaseCount('cuentas_stripe', 1);
        $this->assertSame('acct_prueba', CuentaStripe::sole()->stripe_account_id);
    }
    public function test_respuesta_perdida_despues_de_recuperacion_conserva_nueva_clave(): void {
        $keys = [];
        $this->stripe->shouldReceive('crearCuenta')->times(3)->andReturnUsing(function ($p, $key) use (&$keys) {
            $keys[] = $key;
            if (count($keys) === 1) throw $this->rechazoConnect();
            if (count($keys) === 2) throw new \Stripe\Exception\ApiConnectionException('Respuesta perdida');
            return $this->remote(CuentaStripe::sole());
        });
        $this->stripe->shouldReceive('enlace')->once()->andReturn('https://connect.stripe.com/prueba');
        $this->postJson('/api/stripe-connect/onboarding')->assertStatus(502);
        $this->assertSame('connect-'.CuentaStripe::sole()->clave, $keys[1]);
        $this->postJson('/api/stripe-connect/onboarding')->assertOk();
        $this->assertNotSame($keys[0], $keys[1]);
        $this->assertSame($keys[1], $keys[2]);
        $this->assertDatabaseCount('cuentas_stripe', 1);
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('erroresSinRecuperacion')]
    public function test_no_renueva_clave_para_resultados_no_confirmados(string $mensaje, int $status, bool $repetido): void {
        $cuenta = CuentaStripe::create(['id_fraccionamiento' => $this->usuario->id_fraccionamiento, 'livemode' => false, 'clave' => (string) \Illuminate\Support\Str::uuid()]);
        $error = \Stripe\Exception\InvalidRequestException::factory($mensaje, $status, null, null, ['Idempotent-Replayed' => $repetido ? 'true' : 'false']);
        $this->stripe->shouldReceive('crearCuenta')->once()->andThrow($error);
        $this->postJson('/api/stripe-connect/onboarding')->assertStatus(502);
        $this->assertSame($cuenta->clave, $cuenta->fresh()->clave);
        $this->assertNull($cuenta->fresh()->stripe_account_id);
    }
    public static function erroresSinRecuperacion(): array {
        $conocido = "You can only create new accounts if you've signed up for Connect, which you can do at https://dashboard.stripe.com/connect.";
        return [
            'rechazo nuevo' => [$conocido, 400, false],
            'error del servidor' => [$conocido, 500, true],
            'parametro invalido' => ['Invalid parameter: country', 400, true],
            'conflicto' => [$conocido, 409, true],
        ];
    }
    public function test_reutiliza_clave_renovada_por_solicitud_concurrente(): void {
        $claveConcurrente = (string) \Illuminate\Support\Str::uuid();
        $llamadas = 0;
        $this->stripe->shouldReceive('crearCuenta')->twice()->andReturnUsing(function ($p, $key) use ($claveConcurrente, &$llamadas) {
            if (++$llamadas === 1) {
                // Simular que otra solicitud recupera el mismo rechazo antes de recibirlo aquí.
                CuentaStripe::sole()->update(['clave' => $claveConcurrente]);
                throw $this->rechazoConnect();
            }
            $this->assertSame('connect-'.$claveConcurrente, $key);
            return $this->remote(CuentaStripe::sole());
        });
        $this->stripe->shouldReceive('enlace')->once()->andReturn('https://connect.stripe.com/prueba');
        $this->postJson('/api/stripe-connect/onboarding')->assertOk();
        $this->assertSame($claveConcurrente, CuentaStripe::sole()->clave);
    }
    public function test_no_crea_otra_cuenta_si_solicitud_concurrente_ya_la_conecto(): void {
        $this->stripe->shouldReceive('crearCuenta')->once()->andReturnUsing(function () {
            CuentaStripe::sole()->update(['clave' => (string) \Illuminate\Support\Str::uuid(), 'stripe_account_id' => 'acct_concurrente']);
            throw $this->rechazoConnect();
        });
        $this->stripe->shouldReceive('enlace')->once()->with('acct_concurrente')->andReturn('https://connect.stripe.com/prueba');
        $this->postJson('/api/stripe-connect/onboarding')->assertOk();
        $this->assertSame('acct_concurrente', CuentaStripe::sole()->stripe_account_id);
    }
    public function test_solo_realiza_un_nuevo_intento_por_solicitud(): void {
        $keys = [];
        $this->stripe->shouldReceive('crearCuenta')->twice()->andReturnUsing(function ($p, $key) use (&$keys) {
            $keys[] = $key;
            throw $this->rechazoConnect();
        });
        $this->postJson('/api/stripe-connect/onboarding')->assertStatus(502);
        $this->assertCount(2, $keys);
        $this->assertSame('connect-'.CuentaStripe::sole()->clave, $keys[1]);
    }
    public function test_residente_no_puede_crear_cuenta(): void {
        $rol = Rol::create(['nombre' => 'Residente', 'descripcion' => 'Prueba']);
        $this->usuario->update(['id_rol' => $rol->id]);
        Sanctum::actingAs($this->usuario);
        $this->postJson('/api/stripe-connect/onboarding')->assertForbidden();
        $this->assertDatabaseCount('cuentas_stripe', 0);
    }
    public function test_documentos_pendientes_y_vencidos_permiten_continuar_en_la_misma_cuenta(): void {
        $cuenta = CuentaStripe::create([
            'id_fraccionamiento' => $this->usuario->id_fraccionamiento,
            'livemode' => false, 'clave' => (string) \Illuminate\Support\Str::uuid(),
            'stripe_account_id' => 'acct_prueba',
        ]);
        $remote = $this->remote($cuenta);
        $remote['requirements'] = [
            'currently_due' => ['individual.verification.document'],
            'past_due' => ['individual.verification.document', 'individual.verification.additional_document'],
            'pending_verification' => [],
        ];
        $this->stripe->shouldReceive('cuenta')->once()->with('acct_prueba')->andReturn($remote);
        $this->postJson('/api/stripe-connect/reconciliar')->assertOk()
            ->assertJsonPath('pendientes', ['individual.verification.document', 'individual.verification.additional_document'])
            ->assertJsonPath('en_revision', false);

        $this->stripe->shouldNotReceive('crearCuenta');
        $this->stripe->shouldReceive('enlace')->once()->with('acct_prueba')->andReturn('https://connect.stripe.com/verificar');
        $this->postJson('/api/stripe-connect/onboarding')->assertOk()
            ->assertJsonPath('url', 'https://connect.stripe.com/verificar');
        $this->assertDatabaseCount('cuentas_stripe', 1);
        $this->assertSame('acct_prueba', $cuenta->fresh()->stripe_account_id);
    }
    public function test_documentos_en_revision_no_se_reportan_como_pendientes_de_enviar(): void {
        $cuenta = CuentaStripe::create([
            'id_fraccionamiento' => $this->usuario->id_fraccionamiento,
            'livemode' => false, 'clave' => (string) \Illuminate\Support\Str::uuid(),
            'stripe_account_id' => 'acct_prueba',
        ]);
        $remote = $this->remote($cuenta);
        $remote['requirements'] = ['currently_due' => [], 'past_due' => [], 'pending_verification' => ['individual.verification.document']];
        $this->stripe->shouldReceive('cuenta')->once()->with('acct_prueba')->andReturn($remote);
        $this->postJson('/api/stripe-connect/reconciliar')->assertOk()
            ->assertJsonPath('pendientes', [])->assertJsonPath('en_revision', true);
    }
    /* removed obsolete dashboard and recovery tests */
    /*
    public function test_dashboard_login_sincroniza_y_devuelve_enlace_de_cuenta_conectada(): void {
        $cuenta = CuentaStripe::create([
            'id_fraccionamiento' => $this->usuario->id_fraccionamiento,
            'livemode' => false,
            'clave' => (string) \Illuminate\Support\Str::uuid(),
            'stripe_account_id' => 'acct_prueba',
        ]);
        $this->stripe->shouldReceive('cuenta')->once()->with('acct_prueba')->andReturn($this->remote($cuenta, true));
        $this->stripe->shouldReceive('enlaceDashboard')->once()->with('acct_prueba')->andReturn('https://dashboard.stripe.com/express/acct_prueba');

        $this->postJson('/api/stripe-connect/dashboard-login')
            ->assertOk()
            ->assertJsonPath('url', 'https://dashboard.stripe.com/express/acct_prueba');
    }
    */
    /*
    public function test_dashboard_login_no_crea_ni_usa_cuenta_de_otro_fraccionamiento(): void {
        $otro = Fraccionamiento::create(['nombre' => 'Otro', 'activo' => true]);
        CuentaStripe::create([
            'id_fraccionamiento' => $otro->id,
            'livemode' => false,
            'clave' => (string) \Illuminate\Support\Str::uuid(),
            'stripe_account_id' => 'acct_otro',
        ]);

        $this->postJson('/api/stripe-connect/dashboard-login')
            ->assertStatus(409)
            ->assertJsonPath('message', 'Primero conecta la cuenta del fraccionamiento con Stripe.');
    }
    public function test_reconectar_recupera_cuenta_existente_validada_por_metadata(): void {
        $clave = (string) \Illuminate\Support\Str::uuid();
        $remote = [
            'id' => 'acct_recuperada',
            'metadata' => ['fraccionamiento_id' => (string) $this->usuario->id_fraccionamiento, 'fixly_clave' => $clave, 'fixly_entorno' => 'test'],
            'controller' => ['fees' => ['payer' => 'account'], 'losses' => ['payments' => 'stripe'], 'stripe_dashboard' => ['type' => 'full']],
            'charges_enabled' => true, 'payouts_enabled' => true, 'details_submitted' => true, 'requirements' => ['currently_due' => []],
        ];
        $this->stripe->shouldReceive('cuenta')->once()->with('acct_recuperada')->andReturn($remote);

        $this->postJson('/api/stripe-connect/reconectar', ['stripe_account_id' => 'acct_recuperada'])
            ->assertOk()->assertJsonPath('conectada', true);
        $this->assertDatabaseHas('cuentas_stripe', [
            'id_fraccionamiento' => $this->usuario->id_fraccionamiento,
            'stripe_account_id' => 'acct_recuperada',
            'clave' => $clave,
        ]);
    }
    */
}
