<?php
namespace App\Services;
use App\Models\{CuentaStripe, Fraccionamiento, Usuario};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\InvalidRequestException;
use UnexpectedValueException;
class StripeConnectService {
    public function __construct(private StripeConnectGateway $stripe) {}
    private function autorizar(Usuario $usuario): void {
        abort_unless($usuario->activo && (int) $usuario->id_rol === 1 && $usuario->id_fraccionamiento, 403);
    }
    public function estado(Usuario $usuario): array {
        $this->autorizar($usuario);
        $cuenta = CuentaStripe::where('id_fraccionamiento', $usuario->id_fraccionamiento)->where('livemode', $this->stripe->livemode())->first();
        return $this->resumen($cuenta);
    }
    public function onboarding(Usuario $usuario): array {
        $this->autorizar($usuario);
        $live = $this->stripe->livemode();
        $cuenta = DB::transaction(function () use ($usuario, $live) {
            Fraccionamiento::whereKey($usuario->id_fraccionamiento)->lockForUpdate()->firstOrFail();
            return CuentaStripe::firstOrCreate(['id_fraccionamiento' => $usuario->id_fraccionamiento, 'livemode' => $live], ['clave' => (string) Str::uuid()]);
        });
        // Guardar el intento antes de llamar a Stripe para recuperar respuestas perdidas.
        if (!$cuenta->stripe_account_id) {
            abort_if($cuenta->created_at->lt(now()->subHours(23)), 409, 'La creación de cuenta requiere revisión antes de reintentar.');
            try {
                $remote = $this->crearCuenta($cuenta);
            } catch (InvalidRequestException $e) {
                // Solo este rechazo confirma que no se creó una cuenta en el intento anterior.
                $repetida = strtolower((string) ($e->getHttpHeaders()['Idempotent-Replayed'] ?? 'false')) === 'true';
                if ($e->getHttpStatus() !== 400 || !$repetida || $e->getMessage() !== "You can only create new accounts if you've signed up for Connect, which you can do at https://dashboard.stripe.com/connect.") {
                    throw $e;
                }
                $cuenta = DB::transaction(function () use ($cuenta) {
                    $actual = CuentaStripe::whereKey($cuenta->id)->lockForUpdate()->firstOrFail();
                    // Otro proceso puede haber renovado la clave o conectado la cuenta.
                    if (!$actual->stripe_account_id && $actual->clave === $cuenta->clave) {
                        $actual->update(['clave' => (string) Str::uuid()]);
                    }
                    return $actual;
                });
                Log::notice('Se recuperó el intento rechazado por falta de Connect.', ['cuenta_local_id' => $cuenta->id, 'request_id' => $e->getRequestId()]);
                // Persistir la clave antes del único nuevo intento; una respuesta perdida la conserva.
                if (!$cuenta->stripe_account_id) $remote = $this->crearCuenta($cuenta);
            }
            if (!$cuenta->stripe_account_id) $this->sincronizar($cuenta, $remote);
        }
        return ['url' => $this->stripe->enlace($cuenta->fresh()->stripe_account_id)];
    }
    private function crearCuenta(CuentaStripe $cuenta): array {
        return $this->stripe->crearCuenta([
            'country' => 'MX',
            'controller' => ['fees' => ['payer' => 'account'], 'losses' => ['payments' => 'stripe'], 'requirement_collection' => 'stripe', 'stripe_dashboard' => ['type' => 'full']],
            'metadata' => ['fraccionamiento_id' => (string) $cuenta->id_fraccionamiento, 'fixly_clave' => $cuenta->clave, 'fixly_entorno' => $cuenta->livemode ? 'live' : 'test'],
        ], 'connect-'.$cuenta->clave);
    }
    public function reconciliar(Usuario $usuario): array {
        $this->autorizar($usuario);
        $cuenta = CuentaStripe::where('id_fraccionamiento', $usuario->id_fraccionamiento)->where('livemode', $this->stripe->livemode())->first();
        if ($cuenta?->stripe_account_id) $this->sincronizar($cuenta, $this->stripe->cuenta($cuenta->stripe_account_id));
        return $this->resumen($cuenta?->fresh());
    }
    public function cuentaParaCobro(int $fraccionamientoId): CuentaStripe {
        $cuenta = CuentaStripe::where('id_fraccionamiento', $fraccionamientoId)
            ->where('livemode', $this->stripe->livemode())->first();
        abort_unless($cuenta?->stripe_account_id, 409, 'El administrador debe conectar la cuenta del fraccionamiento para recibir cuotas con tarjeta.');
        // El estado del proveedor puede haber cambiado desde el último acceso al panel.
        $this->sincronizar($cuenta, $this->stripe->cuenta($cuenta->stripe_account_id));
        abort_unless($cuenta->charges_enabled, 409, 'Stripe aún no habilita los cobros del fraccionamiento.');
        return $cuenta;
    }
    public function procesarEvento(array $event): void {
        if (($event['type'] ?? '') !== 'account.updated') return;
        if ((bool) ($event['livemode'] ?? false) !== $this->stripe->livemode()) return;
        $remote = $event['data']['object'];
        $cuenta = CuentaStripe::where('stripe_account_id', $remote['id'])->where('livemode', (bool) $event['livemode'])->first();
        // Consultar estado actual: un evento atrasado no debe revertir capacidades.
        if ($cuenta) $this->sincronizar($cuenta, $this->stripe->cuenta($cuenta->stripe_account_id));
    }
    private function sincronizar(CuentaStripe $cuenta, array $remote): void {
        if (($remote['metadata']['fixly_entorno'] ?? '') !== ($cuenta->livemode ? 'live' : 'test') || ($remote['metadata']['fixly_clave'] ?? '') !== $cuenta->clave || ($remote['metadata']['fraccionamiento_id'] ?? '') !== (string) $cuenta->id_fraccionamiento || ($cuenta->stripe_account_id && $cuenta->stripe_account_id !== $remote['id'])) {
            throw new UnexpectedValueException('La cuenta Stripe no corresponde al fraccionamiento y entorno.');
        }
        if (($remote['controller']['fees']['payer'] ?? '') !== 'account' || ($remote['controller']['losses']['payments'] ?? '') !== 'stripe' || ($remote['controller']['stripe_dashboard']['type'] ?? '') !== 'full') {
            throw new UnexpectedValueException('La configuración de cuenta no corresponde a los costos acordados.');
        }
        $cuenta->update(['stripe_account_id' => $remote['id'], 'charges_enabled' => (bool) ($remote['charges_enabled'] ?? false), 'payouts_enabled' => (bool) ($remote['payouts_enabled'] ?? false), 'details_submitted' => (bool) ($remote['details_submitted'] ?? false), 'requirements' => $remote['requirements'] ?? [], 'sincronizado_at' => now()]);
    }
    private function resumen(?CuentaStripe $cuenta): array {
        $requisitos = $cuenta?->requirements ?? [];
        $pendientes = array_values(array_unique(array_merge(
            $requisitos['currently_due'] ?? [], $requisitos['past_due'] ?? []
        )));
        return [
            'conectada' => (bool) $cuenta?->stripe_account_id,
            'charges_enabled' => (bool) $cuenta?->charges_enabled,
            'payouts_enabled' => (bool) $cuenta?->payouts_enabled,
            'details_submitted' => (bool) $cuenta?->details_submitted,
            'pendientes' => $pendientes,
            'en_revision' => !empty($requisitos['pending_verification']),
            'livemode' => $this->stripe->livemode(),
        ];
    }
}
