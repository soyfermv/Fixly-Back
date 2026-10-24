<?php

namespace App\Services;

use App\Models\{Bitacora, Cargo, IntentoPagoStripe, Notificacion, Pago, Usuario};
use App\Notifications\PagoConfirmadoNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Stripe\{Event, PaymentIntent, StripeClient, Webhook};
use Stripe\Exception\SignatureVerificationException;
use UnexpectedValueException;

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

    private function livemode(): bool
    {
        $secret = config('services.stripe.secret');
        abort_unless(is_string($secret) && preg_match('/^(sk|rk)_(test|live)_/', trim($secret)), 503,
            'La clave de Stripe no identifica un entorno válido.');
        return str_contains($secret, '_live_');
    }

    public function prepararPago(Cargo $solicitado, bool $permitirRenovacion = true): array
    {
        // El intento debe quedar confirmado en BD antes de enviar una operación a Stripe.
        [$cargo, $intento] = DB::transaction(function () use ($solicitado) {
            $cargo = Cargo::whereKey($solicitado->id)
                ->where('id_usuario', $solicitado->id_usuario)
                ->where('id_fraccionamiento', $solicitado->id_fraccionamiento)
                ->where('activo', true)->whereIn('estatus', ['pendiente', 'vencido', 'pagado'])
                ->lockForUpdate()->firstOrFail();
            if ($cargo->estatus === 'pagado' || $cargo->pagos()->where('activo', true)->exists()) {
                return [$cargo, null];
            }
            $intento = IntentoPagoStripe::where('id_cargo', $cargo->id)->latest('id')->first();
            if ($intento && $intento->estatus !== 'canceled') {
                abort_unless($intento->livemode === $this->livemode(), 409,
                    'El cargo tiene un intento en otro entorno de Stripe y requiere revisión.');
                return [$cargo, $intento];
            }
            // Los intents anteriores a Connect permanecen en su cuenta original de Fixly.
            if (!$intento && $cargo->stripe_payment_intent_id) {
                return [$cargo, $this->registrarIntento($cargo, null, true)];
            }
            $cuentaId = null;
            if (!$this->esComisionReporte($cargo)) {
                $cuentaId = app(StripeConnectService::class)->cuentaParaCobro($cargo->id_fraccionamiento)->stripe_account_id;
            }
            return [$cargo, $this->registrarIntento($cargo, $cuentaId)];
        });
        if (!$intento) {
            return ['status' => 'succeeded', 'message' => 'Este cargo ya tiene un pago registrado.'];
        }
        if ($intento->stripe_payment_intent_id) {
            $pi = $intento->stripe_account_id
                ? $this->retrievePaymentIntent($intento->stripe_payment_intent_id, $intento->stripe_account_id)
                : $this->retrievePaymentIntent($intento->stripe_payment_intent_id);
        } else {
            abort_if($intento->created_at->lt(now()->subHours(23)), 409,
                'El intento de pago requiere revisión antes de reintentar. No realices otro pago.');
            $pi = $this->createPaymentIntent($cargo, $intento);
        }
        $this->guardarEstado($pi, $intento);
        $intento = $intento->fresh();
        if ($intento->estatus === 'canceled' && $pi->status !== 'canceled') {
            return $permitirRenovacion ? $this->prepararPago($solicitado, false)
                : ['status' => 'canceled', 'message' => 'El formulario fue actualizado. Vuelve a consultar el cargo.'];
        }
        if ($pi->status !== 'succeeded' && $intento->estatus === 'succeeded') {
            return ['status' => 'succeeded', 'message' => 'El pago ya fue confirmado.'];
        }
        if ($pi->status === 'succeeded') {
            $this->confirmSuccessfulPayment($pi, $intento->stripe_account_id);
            return ['status' => 'succeeded', 'message' => 'El pago ya fue confirmado.'];
        }
        // Un formulario abierto no congela una cuota antes de enviarla al banco.
        // Nunca sustituir un pago que ya está procesándose o esperando autenticación.
        $importeActual = (int) round((float) $cargo->fresh()->total_a_pagar * 100);
        $vencido = $cargo->fecha_vencimiento && now()->startOfDay()->gt($cargo->fecha_vencimiento);
        if ((!$intento->legacy || $vencido) && $importeActual !== $intento->importe_centavos
            && in_array($pi->status, ['requires_payment_method', 'requires_confirmation'], true)) {
            abort_unless($permitirRenovacion, 409, 'El importe cambió nuevamente. Vuelve a consultar el cargo.');
            try {
                $pi = $this->cancelarIntentoVencido($intento);
            } catch (\Stripe\Exception\InvalidRequestException $exception) {
                // Puede haberse confirmado en otra pestaña mientras intentábamos cancelarlo.
                $pi = $this->retrievePaymentIntent($pi->id, $intento->stripe_account_id);
                if (in_array($pi->status, ['requires_payment_method', 'requires_confirmation'], true)) throw $exception;
            }
            $this->guardarEstado($pi, $intento);
            if ($pi->status === 'succeeded') {
                $this->confirmSuccessfulPayment($pi, $intento->stripe_account_id);
                return ['status' => 'succeeded', 'message' => 'El pago ya fue confirmado.'];
            }
            if ($pi->status === 'canceled') {
                $resultado = $this->prepararPago($solicitado, false);
                $resultado['amount_updated'] = true;
                return $resultado;
            }
            // Si el banco comenzó a procesarlo, se conserva ese intento y su importe.
        }
        if (!in_array($pi->status, ['requires_payment_method', 'requires_confirmation', 'requires_action'], true)) {
            return ['status' => $pi->status, 'message' => 'Tu pago está pendiente de confirmación. No realices otro pago.'];
        }
        $key = config('services.stripe.key');
        abort_unless(is_string($key) && preg_match('/^pk_(test|live)_/', trim($key)), 503,
            'Falta configurar STRIPE_KEY en el backend para mostrar el formulario de pago.');
        abort_unless(str_contains($key, '_live_') === $intento->livemode, 503,
            'Las claves de Stripe deben pertenecer al mismo entorno.');
        return [
            'payment_intent_id' => $pi->id,
            'client_secret' => $pi->client_secret,
            'amount' => $intento->importe_centavos / 100,
            'currency' => $intento->moneda,
            'status' => $pi->status,
            'stripe_account_id' => $intento->stripe_account_id,
            'publishable_key' => trim($key),
        ];
    }

    private function esComisionReporte(Cargo $cargo): bool
    {
        // Se conservan los cargos históricos que no tenían vínculo con el reporte.
        return $cargo->origen === 'reporte' || $cargo->id_reporte !== null
            || in_array($cargo->conceptoPago?->nombre, ['Comisión por gestion de reporte', 'Comisión por gestión de reporte'], true);
    }

    private function registrarIntento(Cargo $cargo, ?string $cuentaId, bool $legacy = false): IntentoPagoStripe
    {
        $importe = (int) round(((float) $cargo->total_a_pagar) * 100);
        abort_unless($legacy || $importe > 0, 422, 'El cargo debe tener un importe mayor a cero.');
        return IntentoPagoStripe::create([
            'id_cargo' => $cargo->id,
            'clave' => (string) Str::uuid(),
            'livemode' => $this->livemode(),
            'legacy' => $legacy,
            'stripe_account_id' => $cuentaId,
            'stripe_payment_intent_id' => $legacy ? $cargo->stripe_payment_intent_id : null,
            'importe_centavos' => $importe,
            'moneda' => 'mxn',
            'email_recibo' => $cargo->usuario?->email,
            'estatus' => $legacy ? 'verificando_historico' : 'creando',
        ]);
    }

    public function createPaymentIntent(Cargo $cargo, IntentoPagoStripe $intento): PaymentIntent
    {
        $params = [
            'amount' => $intento->importe_centavos,
            'currency' => $intento->moneda,
            'automatic_payment_methods' => ['enabled' => true, 'allow_redirects' => 'never'],
            'receipt_email' => $intento->email_recibo,
            'metadata' => [
                'cargo_id' => (string) $cargo->id,
                'usuario_id' => (string) $cargo->id_usuario,
                'fraccionamiento_id' => (string) $cargo->id_fraccionamiento,
                'fixly_intento' => $intento->clave,
            ],
        ];
        $options = ['idempotency_key' => 'cargo-'.$cargo->id.'-attempt-'.$intento->clave];
        if ($intento->stripe_account_id) {
            $options['stripe_account'] = $intento->stripe_account_id;
            // También evita una comisión configurada mediante reglas de precios de la plataforma.
            $params['application_fee_amount'] = 0;
        }
        return $this->stripe->paymentIntents->create($params, $options);
    }

    public function retrievePaymentIntent(string $paymentIntentId, ?string $cuentaId = null): PaymentIntent
    {
        return $this->stripe->paymentIntents->retrieve($paymentIntentId, ['expand' => ['latest_charge']], $cuentaId ? ['stripe_account' => $cuentaId] : []);
    }

    public function cancelarIntentoVencido(IntentoPagoStripe $intento): PaymentIntent
    {
        $options = ['idempotency_key' => 'actualizar-importe-'.$intento->clave];
        if ($intento->stripe_account_id) $options['stripe_account'] = $intento->stripe_account_id;
        return $this->stripe->paymentIntents->cancel($intento->stripe_payment_intent_id,
            ['cancellation_reason' => 'abandoned'], $options);
    }

    private function validarPaymentIntent(PaymentIntent $pi, IntentoPagoStripe $intento, Cargo $cargo): void
    {
        $data = $pi->toArray();
        $meta = $data['metadata'] ?? [];
        $historicoSinVerificar = $intento->legacy && $intento->estatus === 'verificando_historico';
        if (($intento->stripe_payment_intent_id && $intento->stripe_payment_intent_id !== $pi->id)
            || (int) ($data['amount'] ?? 0) <= 0
            || (!$historicoSinVerificar && (int) $data['amount'] !== $intento->importe_centavos)
            || ($data['currency'] ?? '') !== $intento->moneda
            || (string) ($meta['cargo_id'] ?? '') !== (string) $cargo->id) {
            throw new UnexpectedValueException('Stripe no coincide con el cargo y el importe del intento.');
        }
        if (!$intento->legacy && ((!array_key_exists('livemode', $data) || (bool) $data['livemode'] !== $intento->livemode)
            || ($meta['fixly_intento'] ?? '') !== $intento->clave
            || (string) ($meta['usuario_id'] ?? '') !== (string) $cargo->id_usuario
            || (string) ($meta['fraccionamiento_id'] ?? '') !== (string) $cargo->id_fraccionamiento)) {
            throw new UnexpectedValueException('Stripe no coincide con el propietario o entorno del intento.');
        }
        if ($intento->legacy && array_key_exists('livemode', $data) && (bool) $data['livemode'] !== $intento->livemode) {
            throw new UnexpectedValueException('El pago histórico pertenece a otro entorno de Stripe.');
        }
        if ($intento->legacy && ((isset($meta['usuario_id']) && (string) $meta['usuario_id'] !== (string) $cargo->id_usuario)
            || (isset($meta['fraccionamiento_id']) && (string) $meta['fraccionamiento_id'] !== (string) $cargo->id_fraccionamiento))) {
            throw new UnexpectedValueException('El pago histórico no corresponde al propietario del cargo.');
        }
        if ($intento->stripe_account_id && (int) ($data['application_fee_amount'] ?? 0) !== 0) {
            throw new UnexpectedValueException('El cobro contiene una comisión adicional de plataforma.');
        }
    }

    private function guardarEstado(PaymentIntent $pi, IntentoPagoStripe $seleccionado): void
    {
        DB::transaction(function () use ($pi, $seleccionado) {
            $cargo = Cargo::whereKey($seleccionado->id_cargo)->lockForUpdate()->firstOrFail();
            $intento = IntentoPagoStripe::whereKey($seleccionado->id)->lockForUpdate()->firstOrFail();
            $this->validarPaymentIntent($pi, $intento, $cargo);
            // Una respuesta atrasada no debe deshacer la confirmación de un webhook concurrente.
            if ($intento->estatus === 'succeeded' && $pi->status !== 'succeeded') return;
            if ($intento->estatus === 'canceled' && $pi->status !== 'canceled') return;
            // Antes no se guardaba la cotización: recuperarla del intent original verificado.
            $importe = $intento->legacy && $intento->estatus === 'verificando_historico' ? (int) $pi->amount : $intento->importe_centavos;
            $intento->update(['stripe_payment_intent_id' => $pi->id, 'estatus' => $pi->status, 'importe_centavos' => $importe]);
            $ultimo = IntentoPagoStripe::where('id_cargo', $cargo->id)->latest('id')->value('id');
            if ($ultimo === $intento->id && $cargo->estatus !== 'pagado') {
                $cargo->update(['stripe_payment_intent_id' => $pi->id, 'stripe_payment_status' => $pi->status]);
            }
        });
    }

    private function resolverIntento(PaymentIntent $pi, ?string $cuentaId): IntentoPagoStripe
    {
        $meta = $pi->toArray()['metadata'] ?? [];
        $cargoId = $meta['cargo_id'] ?? null;
        if (!$cargoId) throw new UnexpectedValueException('El PaymentIntent no contiene cargo_id.');
        return DB::transaction(function () use ($pi, $cuentaId, $cargoId, $meta) {
            $cargo = Cargo::whereKey($cargoId)->lockForUpdate()->firstOrFail();
            $intento = !empty($meta['fixly_intento'])
                ? IntentoPagoStripe::where('clave', $meta['fixly_intento'])->where('id_cargo', $cargo->id)->first()
                : IntentoPagoStripe::where('stripe_payment_intent_id', $pi->id)->where('id_cargo', $cargo->id)->first();
            if (!$intento && $cuentaId === null && empty($meta['fixly_intento']) && $cargo->stripe_payment_intent_id === $pi->id) {
                $intento = $this->registrarIntento($cargo, null, true);
            }
            if (!$intento || $intento->stripe_account_id !== $cuentaId || $intento->livemode !== $this->livemode()) {
                throw new UnexpectedValueException('La cuenta o el entorno del evento no coincide con el intento de pago.');
            }
            $this->validarPaymentIntent($pi, $intento, $cargo);
            return $intento;
        });
    }

    public function confirmSuccessfulPayment(PaymentIntent $pi, ?string $cuentaId = null, ?int $fechaEvento = null): void
    {
        if ($pi->status !== 'succeeded') throw new UnexpectedValueException('Stripe todavía no ha confirmado el pago.');
        $intento = $this->resolverIntento($pi, $cuentaId);
        $importe = $intento->legacy && $intento->estatus === 'verificando_historico' ? (int) $pi->amount : $intento->importe_centavos;
        if ((int) $pi->amount_received !== $importe) {
            throw new UnexpectedValueException('El importe recibido no coincide con el intento de pago.');
        }
        // Fecha de la operación del proveedor, no la de una conciliación tardía.
        $fechaOperacion = $pi->toArray()['latest_charge']['created'] ?? $fechaEvento;
        $fechaPago = $fechaOperacion ? \Carbon\Carbon::createFromTimestamp($fechaOperacion, config('app.timezone')) : now();
        DB::transaction(function () use ($pi, $intento, $fechaPago) {
            $cargo = Cargo::whereKey($intento->id_cargo)->lockForUpdate()->firstOrFail();
            $actual = IntentoPagoStripe::whereKey($intento->id)->lockForUpdate()->firstOrFail();
            $this->validarPaymentIntent($pi, $actual, $cargo);
            $importe = $actual->legacy && $actual->estatus === 'verificando_historico' ? (int) $pi->amount : $actual->importe_centavos;
            $actual->update(['stripe_payment_intent_id' => $pi->id, 'estatus' => 'succeeded', 'importe_centavos' => $importe]);
            $existente = $cargo->pagos()->where('activo', true)->first();
            if ($existente) {
                if ($existente->metodo_pago !== 'stripe' || $existente->referencia !== $pi->id) {
                    throw new UnexpectedValueException('El cargo tiene otro pago y requiere conciliación.');
                }
                $cargo->update(['stripe_payment_status' => 'succeeded', 'estatus' => 'pagado']);
                return;
            }
            $pago = Pago::create([
                'id_cargo' => $cargo->id, 'id_usuario' => $cargo->id_usuario,
                'id_fraccionamiento' => $cargo->id_fraccionamiento,
                'monto' => $actual->importe_centavos / 100, 'metodo_pago' => 'stripe',
                'referencia' => $pi->id, 'email' => $actual->email_recibo,
                'fecha_pago' => $fechaPago, 'estatus' => 'pagado', 'activo' => true,
            ]);
            $concepto = $cargo->conceptoPago?->nombre ?? 'Comisión por reporte';
            $lote = $cargo->lote?->numero ?? 'N/A';
            $dueño = Usuario::whereHas('lotes', fn ($query) => $query->where('lotes.id', $cargo->id_lote))->first();
            $nombreDueño = $dueño ? trim("{$dueño->nombre} {$dueño->apellido_paterno}") : 'N/A';
            Usuario::where('id_fraccionamiento', $cargo->id_fraccionamiento)->where('id_rol', 1)
                ->each(function (Usuario $admin) use ($concepto, $pago, $lote, $nombreDueño) {
                    Notificacion::crearDePagoParaAdmin(idAdmin: $admin->id, concepto: $concepto,
                        monto: (float) $pago->monto, lote: $lote, dueño: $nombreDueño);
                    $admin->notify(new PagoConfirmadoNotification("{$concepto} (Lote {$lote})", (float) $pago->monto));
                });
            $cargo->usuario?->notify(new PagoConfirmadoNotification($concepto, (float) $pago->monto));
            Bitacora::registrar(1,
                "Se registró un pago de $ {$pago->monto} via stripe para '{$concepto}' del lote {$lote} perteneciente a {$nombreDueño}",
                $cargo->id_fraccionamiento, $cargo->id_usuario);
            $cargo->update(['estatus' => 'pagado', 'stripe_payment_intent_id' => $pi->id, 'stripe_payment_status' => 'succeeded']);
        });
    }

    public function markPaymentIntentFailed(PaymentIntent $pi, ?string $cuentaId = null): void
    {
        $intento = $this->resolverIntento($pi, $cuentaId);
        // Un rechazo de tarjeta conserva el mismo intent; solo uno cancelado permite crear otro.
        $this->guardarEstado($pi, $intento);
    }

    public function procesarEvento(Event $event, bool $conectado = false): void
    {
        if (!in_array($event->type, ['payment_intent.succeeded', 'payment_intent.payment_failed', 'payment_intent.canceled'], true)) return;
        $data = $event->toArray();
        if ((bool) ($data['livemode'] ?? false) !== $this->livemode()) return;
        $cuentaId = $data['account'] ?? null;
        if ($conectado !== ($cuentaId !== null)) throw new UnexpectedValueException('El evento llegó al webhook de otro contexto de cuenta.');
        $piEvento = $event->data->object;
        if (empty($piEvento->toArray()['metadata']['cargo_id'])) return;
        $intento = $this->resolverIntento($piEvento, $cuentaId);
        // Leer el estado actual para evitar que un evento atrasado revierta un pago confirmado.
        $pi = $this->retrievePaymentIntent($piEvento->id, $cuentaId);
        if ($pi->status === 'succeeded') {
            $this->confirmSuccessfulPayment($pi, $cuentaId, $event->type === 'payment_intent.succeeded' ? ($data['created'] ?? null) : null);
        } else {
            $this->guardarEstado($pi, $intento);
        }
    }

    public function verifyWebhook(string $payload, ?string $signature): Event
    {
        return Webhook::constructEvent($payload, $signature ?? '', config('services.stripe.webhook_secret'));
    }

    public static function isInvalidWebhook(\Throwable $exception): bool
    {
        return $exception instanceof UnexpectedValueException || $exception instanceof SignatureVerificationException;
    }
}
