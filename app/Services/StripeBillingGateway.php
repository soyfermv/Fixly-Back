<?php

namespace App\Services;

use Stripe\StripeClient;
use Stripe\Webhook;

class StripeBillingGateway
{
    private function client(): StripeClient
    {
        abort_unless(config('services.stripe_billing.secret'), 503, 'La facturación de Fixly aún no está configurada.');

        return new StripeClient([
            'api_key' => config('services.stripe_billing.secret'),
            'stripe_version' => '2026-08-26.dahlia',
            'max_network_retries' => 1,
        ]);
    }

    public function customer(array $params, string $key): string
    {
        return $this->client()->customers->create($params, ['idempotency_key' => $key])->id;
    }

    public function checkout(array $params, string $key): array
    {
        return $this->client()->checkout->sessions->create($params, ['idempotency_key' => $key])->toArray();
    }

    public function session(string $id): array
    {
        return $this->client()->checkout->sessions->retrieve($id)->toArray();
    }

    public function recuperarSession(string $customer, string $clave): ?array
    {
        // Recupera una respuesta perdida incluso después de caducar la clave de idempotencia.
        foreach ($this->client()->checkout->sessions->all(['customer' => $customer, 'limit' => 100])->autoPagingIterator() as $session) {
            if (($session->metadata->fixly_checkout ?? null) === $clave) {
                return $session->toArray();
            }
        }

        return null;
    }

    public function subscription(string $id): array
    {
        return $this->client()->subscriptions->retrieve($id, ['expand' => ['latest_invoice']])->toArray();
    }

    public function precioMejora(int $idPlan, string $nombre, int $centavos): string
    {
        return $this->client()->prices->create([
            'currency' => 'mxn', 'unit_amount' => $centavos, 'recurring' => ['interval' => 'month'],
            'product_data' => ['name' => 'Fixly - ' . $nombre],
        ], ['idempotency_key' => "fixly-precio-{$idPlan}-{$centavos}"])->id;
    }

    public function previsualizarMejora(string $subscription, array $params): array
    {
        return $this->client()->invoices->createPreview([
            'subscription' => $subscription,
            'subscription_details' => [
                'items' => $params['items'], 'proration_date' => $params['proration_date'],
                'proration_behavior' => 'always_invoice',
            ],
        ])->toArray();
    }

    public function actualizarSuscripcion(string $id, array $params, string $key): array
    {
        return $this->client()->subscriptions->update($id, $params, ['idempotency_key' => $key])->toArray();
    }

    public function facturasMejora(string $subscription, int $desde): iterable
    {
        foreach ($this->client()->invoices->all([
            'subscription' => $subscription, 'created' => ['gte' => $desde], 'limit' => 100,
        ])->autoPagingIterator() as $invoice) {
            yield $invoice->toArray();
        }
    }

    public function factura(string $id): array
    {
        return $this->client()->invoices->retrieve($id)->toArray();
    }

    public function portal(string $customer, string $returnUrl): string
    {
        $client = $this->client();
        // El portal permite cancelar al finalizar el periodo, sin cambiar precios o cantidades.
        $configuration = $client->billingPortal->configurations->create([
            'business_profile' => ['headline' => 'Administra tu suscripción a Fixly'],
            'features' => [
                'invoice_history' => ['enabled' => true],
                'payment_method_update' => ['enabled' => true],
                'subscription_cancel' => [
                    'enabled' => true, 'mode' => 'at_period_end', 'proration_behavior' => 'none',
                    'cancellation_reason' => [
                        'enabled' => true,
                        'options' => ['too_expensive', 'missing_features', 'switched_service', 'unused', 'customer_service', 'other'],
                    ],
                ],
                'subscription_update' => ['enabled' => false],
            ],
        ], ['idempotency_key' => 'fixly-portal-config-v2']);

        return $client->billingPortal->sessions->create([
            'customer' => $customer, 'return_url' => $returnUrl, 'configuration' => $configuration->id,
        ])->url;
    }

    public function event(string $payload, ?string $signature): array
    {
        $secret = config('services.stripe_billing.webhook_secret');
        abort_unless($secret, 503, 'El webhook de facturación aún no está configurado.');

        return Webhook::constructEvent($payload, $signature ?? '', $secret)->toArray();
    }
}
