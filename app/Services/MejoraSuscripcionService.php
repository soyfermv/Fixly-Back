<?php

namespace App\Services;

use App\Models\{CheckoutSuscripcion, Fraccionamiento, MejoraSuscripcion, Plan, Suscripcion, Usuario};
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use UnexpectedValueException;

class MejoraSuscripcionService
{
    public function __construct(private StripeBillingGateway $stripe) {}

    public function cotizar(Usuario $usuario, Plan $plan): array
    {
        return DB::transaction(function () use ($usuario, $plan) {
            $fracc = Fraccionamiento::whereKey($usuario->id_fraccionamiento)->lockForUpdate()->firstOrFail();
            $suscripcion = Suscripcion::where('id_fraccionamiento', $fracc->id)->latest('id')->first();
            abort_unless($suscripcion && $suscripcion->paid_until?->isFuture(), 409, 'Necesitas una suscripción con periodo pagado vigente.');
            $intento = CheckoutSuscripcion::where('stripe_subscription_id', $suscripcion->stripe_subscription_id)->firstOrFail();
            abort_if(MejoraSuscripcion::where('id_checkout', $intento->id)->whereIn('estado', ['enviando', 'pendiente'])->exists(), 409,
                'Hay una mejora pendiente. Actualiza el estado antes de solicitar otra.');
            $actual = $this->contrato($intento);
            $centavos = (int) round((float) $plan->precio * 100);
            abort_unless($plan->activo && $plan->id !== $actual['id_plan'] && $centavos > $actual['monto_centavos'], 422,
                'Selecciona un plan superior al contratado.');
            $remote = $this->stripe->subscription($suscripcion->stripe_subscription_id);
            $this->validarDisponible($remote, $intento, $actual);
            $item = $remote['items']['data'][0];
            $fecha = now()->timestamp;
            abort_unless(($item['current_period_end'] ?? 0) > $fecha + 60, 409, 'Espera a la renovación para cambiar el plan.');
            $precio = $this->stripe->precioMejora($plan->id, $plan->nombre, $centavos);
            $params = [
                'items' => [['id' => $item['id'], 'price' => $precio, 'quantity' => 1]],
                'proration_behavior' => 'always_invoice', 'proration_date' => $fecha,
                'payment_behavior' => 'pending_if_incomplete', 'expand' => ['latest_invoice'],
            ];
            $invoice = $this->stripe->previsualizarMejora($remote['id'], $params);
            $datos = [
                'subscription' => $remote['id'], 'customer' => $remote['customer'],
                'item' => $item['id'], 'precio_anterior' => $item['price']['id'], 'precio_nuevo' => $precio,
                'monto_centavos' => $centavos, 'proration_date' => $fecha,
                'periodo_fin' => $item['current_period_end'], 'factura_anterior' => $remote['latest_invoice']['id'],
                'params' => $params,
            ];
            $datos['lineas'] = $this->lineas($invoice, $datos);
            $datos['cobro_centavos'] = $invoice['amount_due'];
            $this->validarImporte($invoice, $datos);
            abort_unless($datos['cobro_centavos'] > 0, 409, 'La mejora no genera un cobro inmediato. Intenta después de la renovación.');
            MejoraSuscripcion::where('id_checkout', $intento->id)->where('estado', 'cotizada')->update(['estado' => 'sustituida']);
            $mejora = MejoraSuscripcion::create([
                'clave' => (string) Str::uuid(), 'id_checkout' => $intento->id,
                'id_fraccionamiento' => $fracc->id, 'id_plan_anterior' => $actual['id_plan'], 'id_plan' => $plan->id,
                'id_usuario' => $usuario->id, 'datos' => $datos,
                'expira_at' => Carbon::createFromTimestamp(min($fecha + 600, $item['current_period_end'] - 30), config('app.timezone')),
            ]);
            return $this->resumen($mejora);
        });
    }

    public function confirmar(Usuario $usuario, string $clave): array
    {
        // Se persiste el intento antes de llamar a Stripe para recuperar respuestas perdidas.
        $mejora = DB::transaction(function () use ($usuario, $clave) {
            Fraccionamiento::whereKey($usuario->id_fraccionamiento)->lockForUpdate()->firstOrFail();
            $mejora = MejoraSuscripcion::where('clave', $clave)->where('id_fraccionamiento', $usuario->id_fraccionamiento)->firstOrFail();
            if (in_array($mejora->estado, ['aplicada', 'pendiente', 'enviando'], true)) {
                return $mejora;
            }
            abort_unless($mejora->estado === 'cotizada' && $mejora->expira_at->isFuture(), 409, 'La cotización venció. Consulta nuevamente el importe.');
            $intento = CheckoutSuscripcion::findOrFail($mejora->id_checkout);
            $datos = $mejora->datos;
            $remote = $this->stripe->subscription($datos['subscription']);
            $this->validarDisponible($remote, $intento, $this->contrato($intento));
            abort_unless($remote['items']['data'][0]['price']['id'] === $datos['precio_anterior']
                && $remote['items']['data'][0]['current_period_end'] === $datos['periodo_fin']
                && $remote['latest_invoice']['id'] === $datos['factura_anterior'], 409, 'La suscripción cambió. Solicita otra cotización.');
            $plan = Plan::findOrFail($mejora->id_plan);
            abort_unless($plan->activo && (int) round((float) $plan->precio * 100) === $datos['monto_centavos'], 409, 'El precio cambió. Solicita otra cotización.');
            $invoice = $this->stripe->previsualizarMejora($datos['subscription'], $datos['params']);
            $this->validarImporte($invoice, $datos);
            abort_unless($this->lineas($invoice, $datos) == $datos['lineas'], 409, 'El importe cambió. Solicita otra cotización.');
            $mejora->update(['estado' => 'enviando', 'enviado_at' => now()]);
            return $mejora;
        });

        if ($mejora->estado === 'enviando') {
            // Primero se intenta recuperar el resultado; reintentar conserva parámetros y clave.
            app(SuscripcionService::class)->sincronizarSuscripcion($mejora->datos['subscription']);
            $mejora->refresh();
            if ($mejora->estado === 'enviando') {
                abort_unless($mejora->enviado_at->greaterThan(now()->subHours(23))
                    && now()->timestamp < $mejora->datos['periodo_fin'], 409,
                    'La confirmación requiere revisión en Stripe. No se enviará otro cobro.');
                $this->stripe->actualizarSuscripcion($mejora->datos['subscription'], $mejora->datos['params'], 'fixly-mejora-' . $mejora->clave);
            }
        }
        app(SuscripcionService::class)->sincronizarSuscripcion($mejora->datos['subscription']);
        return app(SuscripcionService::class)->estado($usuario);
    }

    public function contrato(CheckoutSuscripcion $intento): array
    {
        $mejora = MejoraSuscripcion::where('id_checkout', $intento->id)->where('estado', 'aplicada')->latest('id')->first();
        return ['id_plan' => $mejora ? (int) $mejora->id_plan : (int) $intento->id_plan,
            'monto_centavos' => $mejora ? $mejora->datos['monto_centavos'] : (int) $intento->monto_centavos];
    }

    // Se llama bajo el bloqueo del fraccionamiento usado por la sincronización normal.
    public function sincronizar(CheckoutSuscripcion $intento, array $remote, ?array $eventoFactura = null): array
    {
        $mejora = MejoraSuscripcion::where('id_checkout', $intento->id)->whereIn('estado', ['enviando', 'pendiente'])->latest('id')->first();
        if (!$mejora) return $this->contrato($intento);
        $datos = $mejora->datos;
        $invoice = $mejora->stripe_invoice_id
            ? $this->stripe->factura($mejora->stripe_invoice_id) : ($remote['latest_invoice'] ?? null);
        if (!$mejora->stripe_invoice_id && ($eventoFactura['billing_reason'] ?? '') === 'subscription_update') {
            $invoice = $this->stripe->factura($eventoFactura['id']);
        }
        if (!is_array($invoice) || ($invoice['id'] ?? '') === $datos['factura_anterior']) return $this->contrato($intento);
        // Una factura ajena o una renovación nunca confirma una mejora.
        if (!$mejora->stripe_invoice_id && ($invoice['billing_reason'] ?? '') !== 'subscription_update') {
            // Recupera la mejora aunque una renovación posterior ya sea la última factura.
            $invoice = null;
            foreach ($this->stripe->facturasMejora($datos['subscription'], $datos['proration_date']) as $candidata) {
                if (($candidata['billing_reason'] ?? '') !== 'subscription_update') continue;
                try {
                    $this->validarImporte($candidata, $datos);
                    if ($this->lineas($candidata, $datos) == $datos['lineas']) {
                        $invoice = $candidata;
                        break;
                    }
                } catch (UnexpectedValueException) {
                    continue;
                }
            }
            if (!$invoice) return $this->contrato($intento);
        }
        $this->validarImporte($invoice, $datos);
        if ($this->lineas($invoice, $datos) != $datos['lineas']) {
            throw new UnexpectedValueException('Las líneas de la mejora no coinciden con la cotización.');
        }
        $mejora->stripe_invoice_id = $invoice['id'];
        $mejora->estado = 'pendiente';
        $datos['url_pago'] = $invoice['hosted_invoice_url'] ?? null;
        $mejora->datos = $datos;
        if (($invoice['status'] ?? '') === 'void' && empty($remote['pending_update'])) {
            $mejora->estado = 'expirada';
        }
        if (($invoice['status'] ?? '') === 'paid') {
            $item = $remote['items']['data'][0];
            if ((int) ($invoice['amount_paid'] ?? -1) !== $datos['cobro_centavos']
                || ($item['id'] ?? '') !== $datos['item']
                || !empty($remote['pending_update']) || ($item['price']['id'] ?? '') !== $datos['precio_nuevo']
                || (int) ($item['price']['unit_amount'] ?? 0) !== $datos['monto_centavos']) {
                throw new UnexpectedValueException('Stripe aún no confirma el importe y la aplicación de la mejora.');
            }
            $suscripcion = Suscripcion::where('stripe_subscription_id', $remote['id'])->firstOrFail();
            $inicio = Carbon::createFromTimestampUTC($datos['proration_date'])->toDateString();
            $fin = Carbon::createFromTimestampUTC($datos['periodo_fin'])->toDateString();
            DB::table('pagos_suscripcion')->insert([
                'id_suscripcion' => $suscripcion->id, 'id_fraccionamiento' => $mejora->id_fraccionamiento,
                'id_plan' => $mejora->id_plan, 'monto' => $datos['cobro_centavos'] / 100, 'moneda' => 'MXN',
                'periodo_inicio' => $inicio, 'periodo_fin' => $fin, 'estado' => 'pagado',
                'stripe_invoice_id' => $invoice['id'], 'fecha_pago' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('historial_suscripciones')->insert([
                'id_fraccionamiento' => $mejora->id_fraccionamiento, 'id_suscripcion' => $suscripcion->id,
                'id_plan_anterior' => $mejora->id_plan_anterior, 'id_plan_nuevo' => $mejora->id_plan,
                'tipo_cambio' => 'upgrade', 'fecha_inicio_nueva' => $inicio, 'fecha_vencimiento_nueva' => $fin,
                'id_usuario_accion' => $mejora->id_usuario, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $mejora->estado = 'aplicada';
        }
        $mejora->save();
        return $this->contrato($intento);
    }

    private function validarDisponible(array $remote, CheckoutSuscripcion $intento, array $contrato): void
    {
        $item = $remote['items']['data'][0] ?? [];
        $fracc = Fraccionamiento::findOrFail($intento->id_fraccionamiento);
        $ultimaFactura = $remote['latest_invoice'] ?? [];
        $facturaAlCorriente = ($ultimaFactura['status'] ?? '') === 'paid'
            || (($ultimaFactura['status'] ?? '') === 'void'
                && MejoraSuscripcion::where('id_checkout', $intento->id)->where('estado', 'expirada')
                    ->where('stripe_invoice_id', $ultimaFactura['id'])->exists());
        abort_unless(($remote['customer'] ?? '') === $fracc->stripe_billing_customer_id
            && ($remote['metadata']['fixly_checkout'] ?? '') === $intento->clave
            && (int) ($remote['metadata']['fixly_fraccionamiento'] ?? 0) === (int) $fracc->id
            && (int) ($remote['metadata']['fixly_plan'] ?? 0) === (int) $intento->id_plan
            && ($remote['id'] ?? '') === $intento->stripe_subscription_id, 409, 'La suscripción no corresponde al fraccionamiento.');
        abort_unless(($remote['status'] ?? '') === 'active' && empty($remote['pending_update'])
            && empty($remote['cancel_at_period_end']) && empty($remote['cancel_at']) && empty($remote['schedule'])
            && empty($remote['pause_collection']) && empty($remote['discounts'])
            && empty($remote['automatic_tax']['enabled']) && empty($remote['default_tax_rates'])
            && ($remote['collection_method'] ?? '') === 'charge_automatically'
            && $facturaAlCorriente
            && count($remote['items']['data'] ?? []) === 1 && ($item['quantity'] ?? 0) === 1
            && empty($item['discounts']) && empty($item['tax_rates'])
            && ($item['price']['currency'] ?? '') === 'mxn'
            && ($item['price']['recurring']['interval'] ?? '') === 'month'
            && ($item['price']['recurring']['interval_count'] ?? 0) === 1
            && ($item['price']['unit_amount'] ?? 0) === $contrato['monto_centavos'], 409,
            'Para mejorar necesitas una suscripción mensual activa, al corriente y sin cancelación ni otros cambios pendientes.');
    }

    private function validarImporte(array $invoice, array $datos): void
    {
        $sub = $invoice['parent']['subscription_details']['subscription'] ?? $invoice['subscription'] ?? null;
        if (($invoice['customer'] ?? '') !== $datos['customer'] || $sub !== $datos['subscription']
            || ($invoice['currency'] ?? '') !== 'mxn' || ($invoice['amount_due'] ?? -1) !== $datos['cobro_centavos']
            || ($invoice['total'] ?? -1) !== $datos['cobro_centavos']
            || !empty($invoice['total_discount_amounts']) || !empty($invoice['total_taxes'])
            || !empty($invoice['starting_balance']) || !empty($invoice['ending_balance'])
            || !empty($invoice['lines']['has_more'])
            || array_sum(array_column($invoice['lines']['data'] ?? [], 'amount')) !== $datos['cobro_centavos']) {
            throw new UnexpectedValueException('La factura de mejora no coincide con el total autorizado.');
        }
    }

    private function lineas(array $invoice, array $datos): array
    {
        $resultado = [];
        foreach ($invoice['lines']['data'] ?? [] as $linea) {
            $parent = $linea['parent']['subscription_item_details'] ?? [];
            $price = $linea['pricing']['price_details']['price'] ?? $linea['price']['id'] ?? null;
            if (($parent['proration'] ?? $linea['proration'] ?? false) !== true
                || ($parent['subscription_item'] ?? $linea['subscription_item'] ?? '') !== $datos['item']
                || !in_array($price, [$datos['precio_anterior'], $datos['precio_nuevo']], true)
                || ($linea['period']['start'] ?? 0) !== $datos['proration_date']
                || ($linea['period']['end'] ?? 0) !== $datos['periodo_fin']
                || ($linea['quantity'] ?? 0) !== 1) {
                throw new UnexpectedValueException('La cotización contiene conceptos distintos al cambio proporcional de plan.');
            }
            $resultado[$price] = $linea['amount'];
        }
        if (count($invoice['lines']['data'] ?? []) !== 2 || count($resultado) !== 2
            || $resultado[$datos['precio_anterior']] > 0 || $resultado[$datos['precio_nuevo']] < 0) {
            throw new UnexpectedValueException('No se pudo verificar el crédito anterior y el importe del nuevo plan.');
        }
        ksort($resultado);
        return $resultado;
    }

    public function resumen(MejoraSuscripcion $mejora): array
    {
        return [
            'clave' => $mejora->clave, 'id_plan' => $mejora->id_plan, 'estado' => $mejora->estado,
            'cobro_centavos' => $mejora->datos['cobro_centavos'], 'mensualidad_centavos' => $mejora->datos['monto_centavos'],
            'credito_centavos' => -$mejora->datos['lineas'][$mejora->datos['precio_anterior']],
            'nuevo_periodo_centavos' => $mejora->datos['lineas'][$mejora->datos['precio_nuevo']],
            'renovacion' => Carbon::createFromTimestampUTC($mejora->datos['periodo_fin'])->toIso8601String(),
            'expira_at' => $mejora->expira_at->toIso8601String(), 'url_pago' => $mejora->datos['url_pago'] ?? null,
        ];
    }
}
