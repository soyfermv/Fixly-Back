<?php
namespace Tests\Feature;
use App\Services\StripeConnectGateway;
use Illuminate\Support\Facades\Log;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Tests\TestCase;
class StripeConnectGatewayTest extends TestCase {
    private $original;
    protected function setUp(): void {
        parent::setUp();
        config(['services.stripe.secret' => 'sk_test_simulada']);
        $this->original = ApiRequestor::httpClient();
    }
    protected function tearDown(): void {
        ApiRequestor::setHttpClient($this->original);
        parent::tearDown();
    }
    private function respuesta(string $notice, int $code = 200): void {
        $mock = \Mockery::mock(ClientInterface::class);
        $body = $code === 200 ? ['id' => 'acct_simulada', 'object' => 'account'] : ['error' => ['type' => 'invalid_request_error', 'message' => 'Error real']];
        $mock->shouldReceive('request')->once()->withArgs(function ($method, $url, $headers) {
            $this->assertSame('post', $method);
            $this->assertContains('Idempotency-Key: misma-clave', $headers);
            return true;
        })->andReturn([json_encode($body), $code, ['stripe-notice' => $notice]]);
        ApiRequestor::setHttpClient($mock);
    }
    public function test_aviso_informativo_no_interrumpe_respuesta_y_restaura_manejador(): void {
        Log::spy();
        $this->respuesta('We recommend building your integration using Accounts v2. See https://docs.stripe.com/api/v2/core/accounts');
        $handler = static function ($nivel, $mensaje) { throw new \ErrorException($mensaje, 0, $nivel); };
        set_error_handler($handler);
        try {
            $result = (new StripeConnectGateway())->crearCuenta([], 'misma-clave');
            $this->assertSame('acct_simulada', $result['id']);
            $actual = set_error_handler($handler);
            restore_error_handler();
            $this->assertSame($handler, $actual);
            Log::shouldHaveReceived('notice')->once();
        } finally { restore_error_handler(); }
    }
    public function test_otra_advertencia_no_se_oculta(): void {
        $this->respuesta('Advertencia diferente');
        $handler = static function ($nivel, $mensaje) { throw new \ErrorException($mensaje, 0, $nivel); };
        set_error_handler($handler);
        try {
            $this->expectException(\ErrorException::class);
            $this->expectExceptionMessage('Advertencia diferente');
            (new StripeConnectGateway())->crearCuenta([], 'misma-clave');
        } finally { restore_error_handler(); }
    }
    public function test_error_real_de_stripe_no_se_oculta(): void {
        $this->respuesta('We recommend building your integration using Accounts v2. See https://docs.stripe.com/api/v2/core/accounts', 400);
        $this->expectException(\Stripe\Exception\InvalidRequestException::class);
        (new StripeConnectGateway())->crearCuenta([], 'misma-clave');
    }
}
