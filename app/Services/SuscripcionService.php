<?php

namespace App\Services;

use App\Models\CheckoutSuscripcion;
use App\Models\Fraccionamiento;
use App\Models\Plan;
use App\Models\Suscripcion;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use UnexpectedValueException;

class SuscripcionService
{
    public function __construct(private StripeBillingGateway $stripe, private PlanService $planes) {}

    public function checkout(Usuario $usuario, Plan $plan): array
    {
        abort_unless($plan->activo && (float) $plan->precio > 0, 422, 'Selecciona un plan de pago activo.');
        abort_unless(config('services.stripe_billing.webhook_secret'), 503, 'Configura el webhook de facturación antes de contratar.');

        // La clave y los parámetros se guardan antes de llamar a Checkout para poder reintentar.
        $intento = DB::transaction(function () use ($usuario, $plan) {
            $fracc = Fraccionamiento::whereKey($usuario->id_fraccionamiento)->lockForUpdate()->firstOrFail();
            $actual = Suscripcion::where('id_fraccionamiento', $fracc->id)->latest('id')->first();
            abort_if($actual && (!in_array($actual->stripe_status, ['canceled', 'incomplete_expired'], true)
                || $actual->paid_until?->isFuture()), 409,
                'Ya tienes una suscripción. Adminístrala antes de contratar otro plan.');

            $pendiente = CheckoutSuscripcion::where('id_fraccionamiento', $fracc->id)
                ->where('estado', 'pendiente')->latest('id')->first();
            if ($pendiente) {
                if ($pendiente->stripe_session_id) {
                    $session = $this->stripe->session($pendiente->stripe_session_id);
                    if ($session['status'] === 'expired') {
                        $pendiente->update(['estado' => 'expirado']);
                        $pendiente = null;
                    } else {
                        abort_if($session['status'] === 'complete', 409, 'Tu contratación se está confirmando. Actualiza el estado en unos momentos.');
                    }
                }
                if ($pendiente) {
                    abort_if((int) $pendiente->id_plan !== $plan->id, 409,
                        'Tienes una contratación pendiente de otro plan. Complétala o espera a que expire (24 horas).');
                    return $pendiente;
                }
            }

            if (!$fracc->stripe_billing_customer_id) {
                // Los parámetros estables permiten recuperar el cliente tras un fallo de red.
                $customer = $this->stripe->customer([
                    'metadata' => ['fixly_fraccionamiento' => (string) $fracc->id],
                ], 'fixly-customer-' . $fracc->id);
                $fracc->forceFill(['stripe_billing_customer_id' => $customer])->save();
            }

            $clave = (string) Str::uuid();
            $metadata = ['fixly_checkout' => $clave, 'fixly_fraccionamiento' => (string) $fracc->id, 'fixly_plan' => (string) $plan->id];
            $expira = now()->addDay();
            $centavos = (int) round((float) $plan->precio * 100);
            $url = $this->frontendUrl();

            return CheckoutSuscripcion::create([
                'clave' => $clave,
                'id_fraccionamiento' => $fracc->id,
                'id_plan' => $plan->id,
                'monto_centavos' => $centavos,
                'expira_at' => $expira,
                'parametros' => [
                    'mode' => 'subscription',
                    'customer' => $fracc->stripe_billing_customer_id,
                    'client_reference_id' => (string) $fracc->id,
                    'payment_method_types' => ['card'],
                    'line_items' => [[
                        'price_data' => [
                            'currency' => 'mxn',
                            'unit_amount' => $centavos,
                            'recurring' => ['interval' => 'month'],
                            'product_data' => ['name' => 'Fixly - ' . $plan->nombre],
                        ],
                        'quantity' => 1,
                    ]],
                    'metadata' => $metadata,
                    'subscription_data' => ['metadata' => $metadata],
                    'success_url' => $url . '/pago-suscripcion?resultado=exito&session_id={CHECKOUT_SESSION_ID}',
                    'cancel_url' => $url . '/pago-suscripcion?resultado=cancelado&plan=' . $plan->id,
                    'locale' => 'es',
                ],
            ]);
        });

        $session = $intento->stripe_session_id
            ? $this->stripe->session($intento->stripe_session_id)
            : ($this->stripe->recuperarSession($intento->parametros['customer'], $intento->clave)
                ?? $this->stripe->checkout($intento->parametros, 'fixly-checkout-' . $intento->clave));
        $intento->update([
            'stripe_session_id' => $session['id'],
            'expira_at' => isset($session['expires_at']) ? Carbon::createFromTimestampUTC($session['expires_at']) : $intento->expira_at,
        ]);
        abort_unless($session['status'] === 'open' && !empty($session['url']), 409, 'La contratación ya fue completada o expiró. Consulta el estado de tu suscripción.');

        return ['url' => $session['url']];
    }

    public function webhook(array $event): void
    {
        $tipo = $event['type'];
        $objeto = $event['data']['object'];
        $subscriptionId = null;
        if ($tipo === 'checkout.session.completed') {
            if (empty($objeto['metadata']['fixly_checkout'])) {
                return;
            }
            $subscriptionId = $objeto['subscription'] ?? null;
        } elseif (in_array($tipo, ['customer.subscription.created', 'customer.subscription.updated', 'customer.subscription.deleted', 'customer.subscription.pending_update_applied', 'customer.subscription.pending_update_expired'], true)) {
            if (empty($objeto['metadata']['fixly_checkout'])) {
                return;
            }
            $subscriptionId = $objeto['id'];
        } elseif (in_array($tipo, ['invoice.paid', 'invoice.payment_failed', 'invoice.payment_action_required'], true)) {
            $subscriptionId = $objeto['parent']['subscription_details']['subscription'] ?? $objeto['subscription'] ?? null;
        }
        if (!$subscriptionId) {
            return;
        }

        $this->sincronizarSuscripcion($subscriptionId, $tipo === 'invoice.paid' ? $objeto : null);
    }

    public function reconciliar(Usuario $usuario): array
    {
        $fracc = Fraccionamiento::findOrFail($usuario->id_fraccionamiento);
        // Solo se consultan sesiones guardadas del fraccionamiento autenticado.
        $intento = CheckoutSuscripcion::where('id_fraccionamiento', $fracc->id)->latest('id')->first();
        if (!$intento) {
            return $this->estado($usuario);
        }
        $session = $intento->stripe_session_id
            ? $this->stripe->session($intento->stripe_session_id)
            : $this->stripe->recuperarSession($fracc->stripe_billing_customer_id, $intento->clave);

        if (!$session) {
            return $this->estado($usuario);
        }
        if (($session['customer'] ?? null) !== $fracc->stripe_billing_customer_id
            || ($session['metadata']['fixly_checkout'] ?? null) !== $intento->clave
            || ($session['mode'] ?? null) !== 'subscription'
            || ($intento->stripe_session_id && $session['id'] !== $intento->stripe_session_id)) {
            throw new UnexpectedValueException('La sesión de Stripe no corresponde a esta contratación.');
        }
        if ($session['status'] === 'expired') {
            $intento->update(['estado' => 'expirado']);
        } elseif ($session['status'] === 'complete' && !empty($session['subscription'])) {
            // La URL de retorno no confirma nada: se valida la factura obtenida desde Stripe.
            $remote = $this->stripe->subscription($session['subscription']);
            if (($remote['metadata']['fixly_checkout'] ?? null) !== $intento->clave) {
                throw new UnexpectedValueException('La suscripción de Stripe pertenece a otra contratación.');
            }
            $this->sincronizarSuscripcion($session['subscription']);
            $intento->update(['stripe_session_id' => $session['id']]);
        }

        return $this->estado($usuario);
    }

    public function sincronizarSuscripcion(string $subscriptionId, ?array $facturaPagada = null): void
    {
        $remote = $this->stripe->subscription($subscriptionId);
        $clave = $remote['metadata']['fixly_checkout'] ?? null;
        if (!$clave) {
            return;
        }
        $intento = CheckoutSuscripcion::where('clave', $clave)->firstOrFail();

        DB::transaction(function () use ($intento, $subscriptionId, $facturaPagada) {
            $fracc = Fraccionamiento::whereKey($intento->id_fraccionamiento)->lockForUpdate()->firstOrFail();
            // Se consulta el estado actual bajo el bloqueo; un evento atrasado no revierte una renovación.
            $remote = $this->stripe->subscription($subscriptionId);
            $item = $remote['items']['data'][0] ?? [];
            if (($remote['customer'] ?? null) !== $fracc->stripe_billing_customer_id
                || ($remote['metadata']['fixly_checkout'] ?? null) !== $intento->clave
                || (int) ($remote['metadata']['fixly_plan'] ?? 0) !== (int) $intento->id_plan
                || (int) ($remote['metadata']['fixly_fraccionamiento'] ?? 0) !== $fracc->id
                || count($remote['items']['data'] ?? []) !== 1
                || (int) ($item['quantity'] ?? 0) !== 1
                || ($item['price']['currency'] ?? '') !== 'mxn'
                || ($item['price']['recurring']['interval'] ?? '') !== 'month'
                || (int) ($item['price']['recurring']['interval_count'] ?? 1) !== 1) {
                throw new UnexpectedValueException('La suscripción no coincide con la contratación de Fixly.');
            }
            if ($intento->stripe_subscription_id && $intento->stripe_subscription_id !== $subscriptionId) {
                throw new UnexpectedValueException('El intento ya corresponde a otra suscripción.');
            }
            $efectivo = app(MejoraSuscripcionService::class)->sincronizar($intento, $remote, $facturaPagada);
            if ((int) ($item['price']['unit_amount'] ?? 0) !== $efectivo['monto_centavos']) {
                throw new UnexpectedValueException('El precio de Stripe no coincide con el plan confirmado.');
            }
            $contrato = clone $intento;
            $contrato->forceFill($efectivo);
            $intento->update(['stripe_subscription_id' => $subscriptionId, 'estado' => 'completado']);

            $suscripcion = Suscripcion::firstOrCreate(['stripe_subscription_id' => $subscriptionId], [
                'id_fraccionamiento' => $fracc->id,
                'id_plan' => $intento->id_plan,
                'stripe_customer_id' => $remote['customer'],
                'estado' => 'vencida',
                'fecha_inicio' => now()->toDateString(),
                'fecha_vencimiento' => now()->toDateString(),
            ]);
            $suscripcion->id_plan = $efectivo['id_plan'];
            $facturas = [];
            if ($facturaPagada !== null) {
                $facturas[] = $facturaPagada;
            }
            if (is_array($remote['latest_invoice'] ?? null) && ($remote['latest_invoice']['status'] ?? '') === 'paid') {
                $facturas[] = $remote['latest_invoice'];
            }
            foreach ($facturas as $factura) {
                $this->registrarFactura($suscripcion, $contrato, $factura, $subscriptionId);
            }

            $status = $remote['status'];
            $this->registrarCancelacion($suscripcion, $remote);
            $suscripcion->stripe_status = $status;
            $suscripcion->renovacion_automatica = !$this->cancelacionProgramada($remote)
                && !in_array($status, ['canceled', 'incomplete_expired'], true);
            $suscripcion->estado = $status === 'canceled' ? 'cancelada'
                : ($suscripcion->paid_until?->isFuture() ? 'activa' : 'vencida');
            $suscripcion->save();

            // Una suscripción histórica no debe sustituir una contratación posterior.
            $posterior = CheckoutSuscripcion::where('id_fraccionamiento', $fracc->id)
                ->where('id', '>', $intento->id)->where('estado', 'completado')->exists();
            if (!$posterior && $suscripcion->paid_until) {
                $fracc->forceFill([
                    'id_plan' => $efectivo['id_plan'],
                    'plan_expires_at' => $suscripcion->paid_until,
                ])->save();
                $this->planes->clearCache($fracc);
            }
        });
    }

    private function cancelacionProgramada(array $remote): bool
    {
        // El portal en modo flexible usa cancel_at sin activar cancel_at_period_end.
        return (bool) ($remote['cancel_at_period_end'] ?? false) || !empty($remote['cancel_at']);
    }

    private function registrarCancelacion(Suscripcion $suscripcion, array $remote): void
    {
        $alVencer = $this->cancelacionProgramada($remote);
        if (!$alVencer && $remote['status'] !== 'canceled') {
            return;
        }

        // El bloqueo del fraccionamiento serializa webhooks y reconciliaciones.
        $consulta = DB::table('cancelaciones')->where('id_suscripcion', $suscripcion->id);
        $solicitada = !empty($remote['canceled_at'])
            ? Carbon::createFromTimestamp($remote['canceled_at'], config('app.timezone'))
            : null;
        if ($solicitada) {
            if ((clone $consulta)->where('fecha_cancelacion', $solicitada)->exists()) {
                return;
            }
        } elseif (!$suscripcion->renovacion_automatica && (clone $consulta)->exists()) {
            // Compatibilidad con respuestas antiguas que no incluyen canceled_at.
            return;
        }
        $solicitada ??= now();
        $fin = $alVencer
            ? ($remote['cancel_at'] ?? $remote['items']['data'][0]['current_period_end'] ?? $suscripcion->paid_until?->timestamp)
            : ($remote['ended_at'] ?? $remote['canceled_at'] ?? $solicitada->timestamp);
        if (!$fin) {
            throw new UnexpectedValueException('Stripe no indica la fecha efectiva de la cancelación.');
        }
        $detalles = $remote['cancellation_details'] ?? [];
        $categoria = match ($detalles['feedback'] ?? null) {
            'too_expensive' => 'precio',
            'missing_features', 'too_complex', 'low_quality' => 'funcionalidades',
            'customer_service' => 'soporte',
            'unused' => 'proyecto_terminado',
            'switched_service' => 'cambio_plataforma',
            default => 'otro',
        };
        DB::table('cancelaciones')->insert([
            'id_suscripcion' => $suscripcion->id,
            'id_fraccionamiento' => $suscripcion->id_fraccionamiento,
            'motivo_categoria' => $categoria,
            'detalle' => json_encode(['origen' => 'stripe', 'cancellation_details' => $detalles], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'efectiva_al_vencer' => $alVencer,
            'fecha_cancelacion' => $solicitada,
            'fecha_efectiva' => Carbon::createFromTimestamp($fin, config('app.timezone'))->toDateString(),
            // Stripe no identifica al usuario de Fixly que realizó la acción en su portal.
            'cancelado_por' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function registrarFactura(Suscripcion $suscripcion, CheckoutSuscripcion $intento, array $factura, string $subscriptionId): void
    {
        $invoiceSubscription = $factura['parent']['subscription_details']['subscription'] ?? $factura['subscription'] ?? null;
        // Las facturas ya validadas conservan el plan y el importe originales.
        if (DB::table('pagos_suscripcion')->where('stripe_invoice_id', $factura['id'])
            ->where('id_suscripcion', $suscripcion->id)->exists()) {
            return;
        }
        if (($factura['status'] ?? '') !== 'paid' || $invoiceSubscription !== $subscriptionId
            || ($factura['customer'] ?? '') !== $suscripcion->stripe_customer_id
            || ($factura['currency'] ?? '') !== 'mxn'
            || (int) ($factura['amount_paid'] ?? 0) !== (int) $intento->monto_centavos) {
            throw new UnexpectedValueException('La factura no coincide con el importe mensual contratado.');
        }
        $lineas = $factura['lines']['data'] ?? [];
        if (count($lineas) !== 1 || empty($lineas[0]['period']['end']) || empty($lineas[0]['period']['start'])) {
            throw new UnexpectedValueException('La factura no contiene un único periodo mensual.');
        }
        $inicio = Carbon::createFromTimestamp($lineas[0]['period']['start'], config('app.timezone'));
        $fin = Carbon::createFromTimestamp($lineas[0]['period']['end'], config('app.timezone'));
        if ($fin->lessThanOrEqualTo($inicio)) {
            throw new UnexpectedValueException('El periodo de la factura es inválido.');
        }
        $existe = DB::table('pagos_suscripcion')->where('stripe_invoice_id', $factura['id'])->exists();
        if (!$existe) {
            DB::table('pagos_suscripcion')->insert([
                'id_suscripcion' => $suscripcion->id,
                'id_fraccionamiento' => $suscripcion->id_fraccionamiento,
                'id_plan' => $suscripcion->id_plan,
                'monto' => $factura['amount_paid'] / 100,
                'moneda' => 'MXN',
                'periodo_inicio' => $inicio->toDateString(),
                'periodo_fin' => $fin->toDateString(),
                'estado' => 'pagado',
                'stripe_invoice_id' => $factura['id'],
                'fecha_pago' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('historial_suscripciones')->insert([
                'id_fraccionamiento' => $suscripcion->id_fraccionamiento,
                'id_suscripcion' => $suscripcion->id,
                'id_plan_nuevo' => $suscripcion->id_plan,
                'tipo_cambio' => $suscripcion->paid_until ? 'renovacion' : 'alta',
                'fecha_inicio_nueva' => $inicio->toDateString(),
                'fecha_vencimiento_nueva' => $fin->toDateString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        if (!$suscripcion->paid_until || $fin->greaterThan($suscripcion->paid_until)) {
            $suscripcion->paid_until = $fin;
            $suscripcion->fecha_inicio = $inicio->toDateString();
            $suscripcion->fecha_vencimiento = $fin->toDateString();
        }
    }

    public function estado(Usuario $usuario): array
    {
        $fracc = Fraccionamiento::findOrFail($usuario->id_fraccionamiento);
        $plan = $this->planes->planVigente($fracc);
        $suscripcion = Suscripcion::where('id_fraccionamiento', $fracc->id)->latest('id')->first();
        $pendiente = CheckoutSuscripcion::where('id_fraccionamiento', $fracc->id)->where('estado', 'pendiente')->latest('id')->first();

        $mejora = \App\Models\MejoraSuscripcion::where('id_fraccionamiento', $fracc->id)
            ->whereIn('estado', ['enviando', 'pendiente'])->latest('id')->first();

        return [
            'mejora_pendiente' => $mejora ? app(MejoraSuscripcionService::class)->resumen($mejora) : null,
            'fraccionamiento' => array_merge($fracc->toArray(), ['id_plan' => $plan?->id]),
            'plan' => $plan ? array_merge($plan->toArray(), [
                'features' => $plan->features()->with('feature')->get()->mapWithKeys(fn ($pf) => [$pf->feature->key => $pf->value]),
            ]) : null,
            'suscripcion' => $suscripcion ? [
                'estado' => $suscripcion->stripe_status,
                'renovacion_automatica' => $suscripcion->renovacion_automatica,
                'pagado_hasta' => $suscripcion->paid_until?->toIso8601String(),
                'id_plan' => $suscripcion->id_plan,
            ] : null,
            'checkout_pendiente' => $pendiente ? ['id_plan' => $pendiente->id_plan, 'expira_at' => $pendiente->expira_at->toIso8601String()] : null,
            'puede_gestionar' => (bool) $fracc->stripe_billing_customer_id,
            'pagos' => DB::table('pagos_suscripcion')->where('id_fraccionamiento', $fracc->id)
                ->orderByDesc('fecha_pago')->limit(12)->get(['monto', 'moneda', 'estado', 'periodo_inicio', 'periodo_fin', 'fecha_pago']),
        ];
    }

    public function portal(Usuario $usuario): string
    {
        $fracc = Fraccionamiento::findOrFail($usuario->id_fraccionamiento);
        abort_unless($fracc->stripe_billing_customer_id, 422, 'Todavía no tienes una cuenta de facturación.');

        return $this->stripe->portal($fracc->stripe_billing_customer_id, $this->frontendUrl() . '/pago-suscripcion');
    }

    private function frontendUrl(): string
    {
        return rtrim(config('services.stripe_billing.frontend_url'), '/');
    }
}
