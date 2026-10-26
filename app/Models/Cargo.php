<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Cargo extends Model
{
    protected $table = 'cargos';

    protected $fillable = [
        'id_reporte',
        'id_concepto_pago',
        'id_lote',
        'id_usuario',
        'id_fraccionamiento',
        'monto',
        'pago_total',
        'monto_recargo',
        'fecha_emision',
        'fecha_vencimiento',
        'estatus',
        'activo',
        'origen',
        'recargo_aplicado_hasta', 'periodo_cobro',
        'stripe_payment_intent_id',
        'stripe_payment_status',
    ];

    protected function casts(): array
    {
        return [
            'monto'             => 'decimal:2',
            'pago_total'        => 'decimal:2',
            'monto_recargo'     => 'decimal:2',
            'fecha_emision'     => 'datetime',
            'fecha_vencimiento' => 'date:Y-m-d',
            'activo'            => 'boolean',
            'recargo_aplicado_hasta' => 'date',
            'periodo_cobro' => 'date',
        ];
    }

    // --- Relaciones ---

    public function conceptoPago()
    {
        return $this->belongsTo(ConceptoPago::class, 'id_concepto_pago');
    }

    public function reporte()
    {
        return $this->belongsTo(Reporte::class, 'id_reporte');
    }

    public function lote()
    {
        return $this->belongsTo(Lote::class, 'id_lote');
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function fraccionamiento()
    {
        return $this->belongsTo(Fraccionamiento::class, 'id_fraccionamiento');
    }

    public function pagos()
    {
        return $this->hasMany(Pago::class, 'id_cargo');
    }

    /** Debe llamarse con el cargo bloqueado dentro de una transacción. */
    public function asegurarEditable(): void
    {
        abort_if($this->origen === 'reporte', 409,
            'La comisión de un reporte no puede modificarse ni eliminarse desde Finanzas. Se conserva el importe y su historial.');
        abort_if($this->estatus === 'pagado' || $this->pagos()->exists(), 409,
            'Este cargo tiene historial de pagos y no puede modificarse ni eliminarse.');
        abort_if(IntentoPagoStripe::where('id_cargo', $this->id)->where('estatus', '!=', 'canceled')->exists()
            || ($this->stripe_payment_intent_id && $this->stripe_payment_status !== 'canceled'), 409,
            'El cargo tiene un pago con tarjeta en proceso. Consulta su estado antes de modificarlo.');
    }

    public static function calcularFechaVencimiento($fechaEmision, ConceptoPago $concepto): Carbon
    {
        $fechaEmision = Carbon::parse($fechaEmision);
        $diaCobro = max(1, (int) ($concepto->dia_cobro ?? 1));
        $fecha = $fechaEmision->copy()->startOfMonth();

        if ($fechaEmision->day > $diaCobro) {
            $fecha->addMonthNoOverflow();
        }

        $diaCobro = min($diaCobro, $fecha->daysInMonth);

        return $fecha
            ->day($diaCobro)
            ->addDays((int) ($concepto->dias_gracia ?? 0))
            ->startOfDay();
    }

    public function recalcularFechaVencimiento(?ConceptoPago $concepto = null): void
    {
        $concepto ??= $this->conceptoPago;

        if ($concepto) {
            $this->fecha_vencimiento = self::calcularFechaVencimiento(
                $this->fecha_emision ?? now(),
                $concepto
            )->toDateString();
        }
    }

    public function sincronizarEstatusPorVencimiento(): void
    {
        if (in_array($this->estatus, ['pagado', 'cancelado'], true) || !$this->fecha_vencimiento) {
            return;
        }

        $estatus = Carbon::today()->greaterThan(Carbon::parse($this->fecha_vencimiento))
            ? 'vencido'
            : 'pendiente';

        if ($this->estatus !== $estatus) {
            $this->estatus = $estatus;
            if ($this->exists) {
                $actualizado = static::whereKey($this->id)->where('activo', true)
                    ->whereIn('estatus', ['pendiente', 'vencido'])
                    ->where('estatus', $this->getRawOriginal('estatus'))
                    ->where('fecha_vencimiento', $this->getRawOriginal('fecha_vencimiento'))
                    ->update(['estatus' => $estatus]);
                if (!$actualizado) $this->refresh();
                else $this->syncOriginalAttribute('estatus');
            }
        }
    }

    /**
     * Calcula automáticamente si el cargo ya venció para sumar el recargo.
     */
    public function getTotalAPagarAttribute()
    {
        if ($this->estatus === 'pagado' && $this->exists) {
            $pago = $this->pagos->first(fn ($pago) => $pago->activo && $pago->estatus === 'pagado');
            if ($pago) return $pago->monto;
        }
        $hoy = Carbon::today();
        $vencimiento = Carbon::parse($this->fecha_vencimiento);

        // El día de vencimiento completo se puede pagar sin recargo; comienza al día siguiente.
        if ($this->fecha_vencimiento && $hoy->greaterThan($vencimiento)
            && !in_array($this->estatus, ['pagado', 'cancelado'], true)) {
            return $this->monto + $this->monto_recargo;
        }

        return $this->monto;
    }

    /**
     * Hace que 'total_a_pagar' sea visible en las respuestas JSON de la API.
     */
    protected $appends = ['total_a_pagar'];
}
