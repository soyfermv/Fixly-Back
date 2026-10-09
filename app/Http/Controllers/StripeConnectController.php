<?php
namespace App\Http\Controllers;
use App\Services\{StripeConnectService, StripeConnectGateway, StripePagoService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\SignatureVerificationException;
use UnexpectedValueException;
class StripeConnectController extends Controller {
    private function responder(callable $accion) {
        try { return response()->json($accion()); }
        catch (ApiErrorException $e) {
            // Registrar el diagnóstico sin incluir el cuerpo ni los encabezados de la solicitud.
            $motivo = preg_replace('/\b(?:sk|rk|pk)_(?:test|live)_[A-Za-z0-9_]+\b|\b[A-Za-z0-9_]+_secret_[A-Za-z0-9_]+\b/', '[REDACTADO]', $e->getMessage());
            Log::warning('No se pudo consultar Stripe Connect.', [
                'tipo' => get_class($e),
                'motivo' => $motivo,
                'codigo' => $e->getStripeCode(),
                'estado_http' => $e->getHttpStatus(),
                'request_id' => $e->getRequestId(),
                'respuesta_repetida' => strtolower((string) ($e->getHttpHeaders()['Idempotent-Replayed'] ?? 'false')) === 'true',
            ]);
            return response()->json(['message' => 'No se pudo consultar Stripe. Actualiza el estado antes de reintentar.'], 502);
        }
        catch (UnexpectedValueException $e) { Log::error('Cuenta Stripe inconsistente.', ['motivo' => $e->getMessage()]); return response()->json(['message' => 'La cuenta Stripe requiere revisión.'], 409); }
    }
    public function show(Request $r, StripeConnectService $s) { return $this->responder(fn () => $s->estado($r->user())); }
    public function onboarding(Request $r, StripeConnectService $s) { return $this->responder(fn () => $s->onboarding($r->user())); }
    public function reconciliar(Request $r, StripeConnectService $s) { return $this->responder(fn () => $s->reconciliar($r->user())); }
    public function webhook(Request $r, StripeConnectGateway $g, StripeConnectService $s, StripePagoService $pagos) {
        try { $event = $g->evento($r->getContent(), $r->header('Stripe-Signature')); }
        catch (UnexpectedValueException|SignatureVerificationException $e) { return response()->json(['message' => 'Webhook inválido.'], 400); }
        try {
            $s->procesarEvento($event);
            $pagos->procesarEvento(\Stripe\Event::constructFrom($event), true);
        }
        catch (\Throwable $e) { Log::error('No se pudo procesar evento Connect.', ['event_id' => $event['id'], 'tipo' => get_class($e)]); return response()->json(['message' => 'Evento pendiente de procesamiento.'], 500); }
        return response()->json(['received' => true]);
    }
}
