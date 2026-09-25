<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Services\StripeBillingGateway;
use App\Services\SuscripcionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\SignatureVerificationException;
use UnexpectedValueException;

class SuscripcionController extends Controller
{
    public function show(Request $request, SuscripcionService $service): JsonResponse
    {
        return response()->json($service->estado($request->user()));
    }

    public function checkout(Request $request, SuscripcionService $service): JsonResponse
    {
        $data = $request->validate(['id_plan' => 'required|integer|exists:planes,id']);
        try {
            return response()->json($service->checkout($request->user(), Plan::findOrFail($data['id_plan'])));
        } catch (ApiErrorException $exception) {
            Log::warning('Stripe no pudo iniciar la suscripción.', ['tipo' => get_class($exception)]);
            return response()->json(['message' => 'No se pudo abrir el pago. Intenta nuevamente; no se duplicará la contratación.'], 502);
        }
    }

    public function reconciliar(Request $request, SuscripcionService $service): JsonResponse
    {
        try {
            return response()->json($service->reconciliar($request->user()));
        } catch (ApiErrorException $exception) {
            Log::warning('No se pudo consultar la contratación en Stripe.', ['tipo' => get_class($exception)]);
            return response()->json(['message' => 'No se pudo consultar Stripe. Intenta actualizar el estado más tarde; no repitas el pago.'], 502);
        } catch (UnexpectedValueException $exception) {
            Log::error('La confirmación de la suscripción no coincide.', ['motivo' => $exception->getMessage()]);
            return response()->json(['message' => 'La confirmación de Stripe no coincide con la contratación. Requiere revisión; no repitas el pago.'], 409);
        }
    }

    public function cotizarMejora(Request $request, \App\Services\MejoraSuscripcionService $service): JsonResponse
    {
        $data = $request->validate(['id_plan' => 'required|integer|exists:planes,id']);
        return $this->respuestaMejora(fn () => $service->cotizar($request->user(), Plan::findOrFail($data['id_plan'])));
    }

    public function confirmarMejora(Request $request, \App\Services\MejoraSuscripcionService $service): JsonResponse
    {
        $data = $request->validate(['clave' => 'required|uuid']);
        return $this->respuestaMejora(fn () => $service->confirmar($request->user(), $data['clave']));
    }

    private function respuestaMejora(callable $accion): JsonResponse
    {
        try {
            return response()->json($accion());
        } catch (ApiErrorException $exception) {
            Log::warning('Stripe no pudo completar la mejora.', ['tipo' => get_class($exception)]);
            return response()->json(['message' => 'No se pudo confirmar la respuesta de Stripe. Actualiza el estado o reintenta la misma mejora; no contrates otra suscripción.'], 502);
        } catch (UnexpectedValueException $exception) {
            Log::error('No se pudo validar la mejora.', ['motivo' => $exception->getMessage()]);
            return response()->json(['message' => 'La mejora no coincide con la cotización. Actualiza el estado antes de continuar.'], 409);
        }
    }

    public function portal(Request $request, SuscripcionService $service): JsonResponse
    {
        try {
            return response()->json(['url' => $service->portal($request->user())]);
        } catch (ApiErrorException $exception) {
            Log::warning('Stripe no pudo abrir el portal de facturación.', ['tipo' => get_class($exception)]);
            return response()->json(['message' => 'No se pudo abrir la administración de la suscripción.'], 502);
        }
    }

    public function webhook(Request $request, StripeBillingGateway $stripe, SuscripcionService $service): JsonResponse
    {
        try {
            $event = $stripe->event($request->getContent(), $request->header('Stripe-Signature'));
        } catch (UnexpectedValueException|SignatureVerificationException $exception) {
            return response()->json(['message' => 'Firma de Stripe inválida.'], 400);
        }
        try {
            $service->webhook($event);
        } catch (\Throwable $exception) {
            Log::error('No se pudo sincronizar la suscripción de Fixly.', [
                'event_id' => $event['id'], 'tipo' => get_class($exception),
                'motivo_validacion' => $exception instanceof UnexpectedValueException ? $exception->getMessage() : null,
            ]);
            // Stripe reintentará la entrega; no se confirma un evento que no se pudo guardar.
            return response()->json(['message' => 'No fue posible procesar el evento.'], 500);
        }

        return response()->json(['received' => true]);
    }
}
