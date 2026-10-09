<?php
namespace App\Services;
use Stripe\StripeClient;
use Stripe\Webhook;
use Illuminate\Support\Facades\Log;
class StripeConnectGateway {
    private function client(): StripeClient {
        $key = config('services.stripe.secret');
        abort_unless(is_string($key) && trim($key) !== '', 503, 'Falta configurar Stripe para recibir pagos.');
        return new StripeClient(trim($key));
    }
    public function livemode(): bool {
        $key = config('services.stripe.secret');
        abort_unless(is_string($key) && preg_match('/^(sk|rk)_(test|live)_/', $key), 503, 'La clave de Stripe no identifica un entorno válido.');
        return str_contains($key, '_live_');
    }
    public function crearCuenta(array $params, string $clave): array {
        $anterior = null;
        $aviso = 'We recommend building your integration using Accounts v2. See https://docs.stripe.com/api/v2/core/accounts';
        $anterior = set_error_handler(static function (int $nivel, string $mensaje, string $archivo, int $linea) use (&$anterior, $aviso) {
            // Este aviso del SDK no implica que haya fallado la creación de la cuenta.
            if ($nivel === E_USER_WARNING && $mensaje === $aviso && str_ends_with(str_replace('\\', '/', $archivo), '/stripe/stripe-php/lib/ApiRequestor.php')) {
                Log::notice('Stripe recomienda Accounts v2 para nuevas integraciones.');
                return true;
            }
            // Delegar cualquier otro error al manejador original de Laravel.
            return $anterior ? $anterior($nivel, $mensaje, $archivo, $linea) : false;
        });
        try {
            return $this->client()->accounts->create($params, ['idempotency_key' => $clave])->toArray();
        } finally {
            restore_error_handler();
        }
    }
    public function cuenta(string $id): array { return $this->client()->accounts->retrieve($id)->toArray(); }
    public function enlace(string $id): string {
        $frontend = rtrim(config('services.stripe_billing.frontend_url'), '/');
        abort_unless(filter_var($frontend, FILTER_VALIDATE_URL) && (!$this->livemode() || str_starts_with($frontend, 'https://')), 503, 'Configura FRONTEND_URL con el dominio de Fixly.');
        return $this->client()->accountLinks->create([
            'account' => $id, 'type' => 'account_onboarding',
            'refresh_url' => $frontend.'/fraccionamiento?stripe=reintentar',
            'return_url' => $frontend.'/fraccionamiento?stripe=regreso',
        ])->url;
    }
    public function evento(string $body, ?string $signature): array {
        return Webhook::constructEvent($body, $signature ?? '', config('services.stripe.connect_webhook_secret'))->toArray();
    }
}
