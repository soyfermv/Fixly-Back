<?php

namespace App\Http\Controllers;

use App\Models\Cargo;
use App\Services\StripePagoService;
use Illuminate\Http\{Request, JsonResponse};
use Illuminate\Support\Facades\Log;
use Stripe\Exception\{ApiErrorException, SignatureVerificationException};
use UnexpectedValueException;

class StripePagoController extends Controller
{
    public function createIntent(Request $request, StripePagoService $stripePagoService): JsonResponse
    {
        $request->validate(['id_cargo' => ['required', 'integer']]);
        $usuario = $request->user();
        if (!$usuario->activo || (int) $usuario->id_rol !== 2) {
            return response()->json(['message' => 'Solo un residente activo puede iniciar un pago con tarjeta.'], 403);
        }
        $cargo = Cargo::with('usuario')->whereKey($request->integer('id_cargo'))
            ->where('id_usuario', $usuario->id)->where('id_fraccionamiento', $usuario->id_fraccionamiento)
            ->where('activo', true)->whereIn('estatus', ['pendiente', 'vencido', 'pagado'])->first();
        if (!$cargo) {
            return response()->json(['message' => 'Cargo no encontrado o no pertenece al residente autenticado.'], 404);
        }
        try {
            return response()->json($stripePagoService->prepararPago($cargo));
        } catch (ApiErrorException|UnexpectedValueException $exception) {
            // No guardar client_secret, claves ni el cuerpo de la solicitud a Stripe.
            Log::error('No se pudo preparar el pago de Stripe.', [
                'cargo_id' => $cargo->id,
                'tipo' => get_class($exception),
                'request_id' => $exception instanceof ApiErrorException ? $exception->getRequestId() : null,
            ]);
            return response()->json(['message' => 'No fue posible iniciar el pago con tarjeta. Reintenta consultar este cargo antes de realizar otro pago.'], 502);
        }
    }

    public function webhook(Request $request, StripePagoService $stripePagoService): JsonResponse
    {
        try {
            $event = $stripePagoService->verifyWebhook($request->getContent(), $request->header('Stripe-Signature'));
        } catch (UnexpectedValueException|SignatureVerificationException $exception) {
            Log::warning('Webhook de Stripe rechazado.', ['tipo' => get_class($exception)]);
            return response()->json(['message' => 'Webhook inválido.'], 400);
        }
        try {
            $stripePagoService->procesarEvento($event);
        } catch (\Throwable $exception) {
            Log::error('No se pudo procesar el webhook de Stripe.', ['event_id' => $event->id, 'tipo' => get_class($exception)]);
            // Stripe debe reintentar cuando no se logró persistir la confirmación.
            return response()->json(['message' => 'No se pudo procesar el evento.'], 500);
        }
        return response()->json(['received' => true]);
    }
}
