<?php

namespace App\Http\Controllers;

use App\Models\Cargo;
use App\Services\StripePagoService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\SignatureVerificationException;
use UnexpectedValueException;

class StripePagoController extends Controller
{
    public function createIntent(Request $request, StripePagoService $stripePagoService): JsonResponse
    {
        $request->validate([
            'id_cargo' => ['required', 'integer'],
        ]);

        $usuario = $request->user();
        if ((int) $usuario->id_rol !== 2) {
            return response()->json([
                'message' => 'Solo un residente puede iniciar un pago con tarjeta.',
            ], 403);
        }

        return DB::transaction(function () use ($request, $usuario, $stripePagoService) {
            $cargo = Cargo::with('usuario')
                ->whereKey($request->integer('id_cargo'))
                ->where('id_usuario', $usuario->id)
                ->where('id_fraccionamiento', $usuario->id_fraccionamiento)
                ->where('activo', true)
                ->whereIn('estatus', ['pendiente', 'vencido', 'pagado'])
                ->lockForUpdate()
                ->first();

            if (!$cargo) {
                return response()->json([
                    'message' => 'Cargo no encontrado o no pertenece al residente autenticado.',
                ], 404);
            }

            if ($cargo->estatus === 'pagado' || $cargo->pagos()->where('activo', true)->exists()) {
                return response()->json([
                    'status' => 'succeeded',
                    'message' => 'Este cargo ya tiene un pago registrado.',
                ]);
            }

            try {
                // El estado local puede estar atrasado si no llegó el webhook.
                $paymentIntent = $cargo->stripe_payment_intent_id
                    ? $stripePagoService->retrievePaymentIntent($cargo->stripe_payment_intent_id)
                    : null;
                if (!$paymentIntent || $paymentIntent->status === 'canceled') {
                    $paymentIntent = $stripePagoService->createPaymentIntent($cargo);
                    $cargo->update([
                        'stripe_payment_intent_id' => $paymentIntent->id,
                        'stripe_payment_status' => $paymentIntent->status,
                    ]);
                }
                if ($paymentIntent->status === 'succeeded') {
                    $stripePagoService->confirmSuccessfulPayment($paymentIntent);
                    return response()->json(['status' => 'succeeded', 'message' => 'El pago ya fue confirmado.']);
                }
                $cargo->update(['stripe_payment_status' => $paymentIntent->status]);
                if (!in_array($paymentIntent->status, ['requires_payment_method', 'requires_confirmation', 'requires_action'], true)) {
                    return response()->json([
                        'status' => $paymentIntent->status,
                        'message' => 'Tu pago está pendiente de confirmación. No realices otro pago.',
                    ]);
                }
            } catch (\Throwable $exception) {
                Log::error('No se pudo crear el PaymentIntent de Stripe.', [
                    'cargo_id' => $cargo->id,
                    'exception' => $exception->getMessage(),
                ]);

                return response()->json([
                    'message' => 'No fue posible iniciar el pago con tarjeta.',
                ], 502);
            }

            return response()->json([
                'payment_intent_id' => $paymentIntent->id,
                'client_secret' => $paymentIntent->client_secret,
                'amount' => $cargo->total_a_pagar,
                'currency' => 'mxn',
                'status' => $paymentIntent->status,
            ]);
        });
    }

    public function webhook(Request $request, StripePagoService $stripePagoService): JsonResponse
    {
        try {
            $event = $stripePagoService->verifyWebhook(
                $request->getContent(),
                $request->header('Stripe-Signature')
            );
        } catch (UnexpectedValueException|SignatureVerificationException $exception) {
            Log::warning('Webhook de Stripe rechazado.', [
                'exception' => $exception->getMessage(),
            ]);

            return response()->json(['message' => 'Webhook inválido.'], 400);
        }

        try {
            $paymentIntent = $event->data->object;

            if ($event->type === 'payment_intent.succeeded') {
                $stripePagoService->confirmSuccessfulPayment($paymentIntent);
            } elseif (in_array($event->type, [
                'payment_intent.payment_failed',
                'payment_intent.canceled',
            ], true)) {
                $stripePagoService->markPaymentIntentFailed($paymentIntent);
            }
        } catch (\Throwable $exception) {
            Log::error('No se pudo procesar el webhook de Stripe.', [
                'event_id' => $event->id,
                'exception' => $exception->getMessage(),
            ]);

            return response()->json(['message' => 'No se pudo procesar el evento.'], 422);
        }

        return response()->json(['received' => true]);
    }
}
