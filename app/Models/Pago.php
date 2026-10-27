<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pago extends Model
{
    protected $table = 'pagos';

    protected $fillable = [
        'id_cargo',
        'id_usuario',
        'id_fraccionamiento',
        'monto',
        'fecha_pago',
        'metodo_pago',
        'referencia',
        'email',
        'estatus',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'monto'      => 'decimal:2',
            'fecha_pago' => 'datetime',
            'activo'     => 'boolean',
        ];
    }

    public function cargo()
    {
        return $this->belongsTo(Cargo::class, 'id_cargo');
    }

    public function asegurarManual(): void
    {
        abort_if(strtolower((string) $this->metodo_pago) === 'stripe'
            || str_starts_with((string) $this->referencia, 'pi_')
            || ($this->cargo?->stripe_payment_intent_id && $this->cargo?->stripe_payment_status !== 'canceled')
            || IntentoPagoStripe::where('id_cargo', $this->id_cargo)->where('estatus', 'succeeded')->exists(), 409,
            'Un pago de Stripe no puede editarse ni anularse localmente. Requiere un proceso de reembolso y conciliación.');
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function fraccionamiento()
    {
        return $this->belongsTo(Fraccionamiento::class, 'id_fraccionamiento');
    }

    // acceder al concepto de pago a través del cargo
    public function conceptoPago()
    {
        return $this->hasOneThrough(
            ConceptoPago::class,
            Cargo::class,
            'id',
            'id',
            'id_cargo',
            'id_concepto_pago'
        );
    }
}
