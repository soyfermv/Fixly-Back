<?php

namespace Tests\Unit;

use App\Services\StripePagoService;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class StripePagoConfigTest extends TestCase
{
    public function test_configuracion_ausente_devuelve_un_error_claro(): void
    {
        foreach ([null, '', '   ', []] as $secret) {
            config(['services.stripe.secret' => $secret]);
            try {
                StripePagoService::make();
                $this->fail('Debió rechazar la configuración vacía o inválida.');
            } catch (HttpException $exception) {
                $this->assertSame(503, $exception->getStatusCode());
                $this->assertStringContainsString('STRIPE_SECRET', $exception->getMessage());
            }
        }
    }
}
