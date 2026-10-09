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
            'fecha_vencimiento' => 'date',
            'activo'            => 'boolean',
        ];
    }

    // --- Relaciones ---

    public function conceptoPago()
    {
        return $this->belongsTo(ConceptoPago::class, 'id_concepto_pago');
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
                $this->saveQuietly();
            }
        }
    }

    /**
     * Calcula automáticamente si el cargo ya venció para sumar el recargo.
     */
    public function getTotalAPagarAttribute()
    {
        $hoy = Carbon::now();
        $vencimiento = Carbon::parse($this->fecha_vencimiento);

        // Si ya pasó la fecha y no está pagado, sumamos el recargo configurado
        if ($hoy->greaterThan($vencimiento) && $this->estatus !== 'pagado') {
            return $this->monto + $this->monto_recargo;
        }

        return $this->monto;
    }

    /**
     * Hace que 'total_a_pagar' sea visible en las respuestas JSON de la API.
     */
    protected $appends = ['total_a_pagar'];
}