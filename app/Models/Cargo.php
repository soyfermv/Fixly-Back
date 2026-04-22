<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class Cargo extends Model
{
    protected $table = 'cargos';

    protected $fillable = [
        'id_concepto_pago',
        'id_lote',
        'id_usuario',
        'id_fraccionamiento',
        'monto',
        'monto_recargo',
        'fecha_emision',
        'fecha_vencimiento',
        'estatus',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'monto'            => 'decimal:2',
            'monto_recargo'    => 'decimal:2',
            'fecha_emision'    => 'datetime',
            'fecha_vencimiento'=> 'date',
            'activo'           => 'boolean',
        ];
    }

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

    public function getTotalAPagarAttribute()
    {
        $hoy = Carbon::now();
        $vencimiento = Carbon::parse($this->fecha_vencimiento);

        if ($hoy->greaterThan($vencimiento) && $this->estatus !== 'pagado') {
            return $this->monto + $this->monto_recargo;
        }

        return $this->monto;
    }

    protected $appends = ['total_a_pagar'];
}