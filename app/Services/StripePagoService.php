<?php

namespace App\Services;

use App\Models\Cargo;
use App\Models\Bitacora;
use App\Models\Notificacion;
use App\Models\Pago;
use App\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Stripe\PaymentIntent;
use Stripe\StripeClient;
use Stripe\Webhook;
use UnexpectedValueException;
use Stripe\Exception\SignatureVerificationException;

class StripePagoService
{
    private readonly StripeClient $stripe;

    public function __construct(?StripeClient $stripe = null)
    {
        if ($stripe !== null) {
            $this->stripe = $stripe;
            return;
        }

        $secret = config('services.stripe.secret');
        abort_unless(is_string($secret) && trim($secret) !== '', 503,
            'Falta configurar STRIPE_SECRET en el backend para los pagos de residentes.');

        $this->stripe = new StripeClient(trim($secret));
    }

    public static function make(): self
    {
        return new self();
    }

    public function createPaymentIntent(Cargo $cargo): PaymentIntent
    {
        $amountInCents = (int) round(((float) $cargo->total_a_pagar) * 100);

        return $this->stripe->paymentIntents->create([
            'amount' => $amountInCents,
            'currency' => 'mxn',
            'automatic_payment_methods' => ['enabled' => true],
            'receipt_email' => $cargo->usuario?->email,
            'metadata' => [
                'cargo_id' => (string) $cargo->id,
                'usuario_id' => (string) $cargo->id_usuario,
                'fraccionamiento_id' => (string) $cargo->id_fraccionamiento,
            ],
        ], [
            'idempotency_key' => 'cargo-' . $cargo->id . '-attempt-' . Str::uuid()->toString(),
        ]);
    }

    public function retrievePaymentIntent(string $paymentIntentId): PaymentIntent
    {
        return $this->stripe->paymentIntents->retrieve($paymentIntentId);
    }

    public function confirmSuccessfulPayment(PaymentIntent $paymentIntent): void
    {
        if ($paymentIntent->status !== 'succeeded') {
            throw new UnexpectedValueException('Stripe todavía no ha confirmado el pago.');
        }
        $cargoId = $paymentIntent->metadata->cargo_id ?? null;

        if (!$cargoId) {
            throw new UnexpectedValueException('El PaymentIntent no contiene cargo_id.');
        }

        DB::transaction(function () use ($paymentIntent, $cargoId) {
            $cargo = Cargo::whereKey($cargoId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($cargo->stripe_payment_intent_id !== $paymentIntent->id) {
                throw new UnexpectedValueException('El PaymentIntent no coincide con el cargo.');
            }

            $paymentIntentAmount = (int) $paymentIntent->amount;
            if ((int) $paymentIntent->amount_received !== $paymentIntentAmount) {
                throw new UnexpectedValueException('El importe confirmado no coincide con el cargo.');
            }

            $existingPayment = Pago::where('id_cargo', $cargo->id)
                ->where('activo', true)
                ->first();

            if ($existingPayment) {
                $cargo->update([
                    'stripe_payment_status' => 'succeeded',
                    'estatus' => 'pagado',
                ]);
                return;
            }

            $pago = Pago::create([
                'id_cargo' => $cargo->id,
                'id_usuario' => $cargo->id_usuario,
                'id_fraccionamiento' => $cargo->id_fraccionamiento,
                'monto' => $paymentIntentAmount / 100,
                'metodo_pago' => 'stripe',
                'referencia' => $paymentIntent->id,
                'email' => $cargo->usuario?->email,
                'fecha_pago' => now(),
                'estatus' => 'pagado',
                'activo' => true,
            ]);

            $concepto = $cargo->conceptoPago?->nombre ?? 'Comisión por reporte';
            $lote = $cargo->lote?->numero ?? 'N/A';
            $dueño = Usuario::whereHas('lotes', function ($query) use ($cargo) {
                $query->where('lotes.id', $cargo->id_lote);
            })->first();
            $nombreDueño = $dueño
                ? trim("{$dueño->nombre} {$dueño->apellido_paterno}")
                : 'N/A';

            Usuario::where('id_fraccionamiento', $cargo->id_fraccionamiento)
                ->where('id_rol', 1)
                ->each(function (Usuario $admin) use ($concepto, $pago, $lote, $nombreDueño) {
                    Notificacion::crearDePagoParaAdmin(
                        idAdmin: $admin->id,
                        concepto: $concepto,
                        monto: (float) $pago->monto,
                        lote: $lote,
                        dueño: $nombreDueño
                    );
                });

            Bitacora::registrar(
                1,
                "Se registró un pago de $ {$pago->monto} via stripe para '{$concepto}' del lote {$lote} perteneciente a {$nombreDueño}",
                $cargo->id_fraccionamiento,
                $cargo->id_usuario
            );

            $cargo->update([
                'estatus' => 'pagado',
                'stripe_payment_status' => 'succeeded',
            ]);
        });
    }

    public function markPaymentIntentFailed(PaymentIntent $paymentIntent): void
    {
        $cargoId = $paymentIntent->metadata->cargo_id ?? null;

        if (!$cargoId) {
            return;
        }

        Cargo::whereKey($cargoId)
            ->where('stripe_payment_intent_id', $paymentIntent->id)
            ->update([
                'stripe_payment_status' => $paymentIntent->status,
                'stripe_payment_intent_id' => null,
            ]);
    }

    public function verifyWebhook(string $payload, ?string $signature): \Stripe\Event
    {
        return Webhook::constructEvent(
            $payload,
            $signature ?? '',
            config('services.stripe.webhook_secret')
        );
    }

    public static function isInvalidWebhook(\Throwable $exception): bool
    {
        return $exception instanceof UnexpectedValueException
            || $exception instanceof SignatureVerificationException;
    }
}
