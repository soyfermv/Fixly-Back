<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConceptoPago extends Model
{
    protected $table = 'concepto_pago';

    protected $fillable = [
        'nombre',
        'descripcion',
        'monto_base',
        'periodicidad',
        'dia_cobro',
        'recargo',
        'dias_gracia',
        'id_fraccionamiento',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'monto_base'  => 'decimal:2',
            'recargo'     => 'decimal:2',
            'dia_cobro'   => 'integer',
            'dias_gracia' => 'integer',
            'activo'      => 'boolean',
        ];
    }

    public function fraccionamiento()
    {
        return $this->belongsTo(Fraccionamiento::class, 'id_fraccionamiento');
    }

    public function cargos()
    {
        return $this->hasMany(Cargo::class, 'id_concepto_pago');
    }

    public function lotes()
    {
        return $this->belongsToMany(
            Lote::class, 
            'lote_concepto', 
            'id_concepto_pago', 
            'id_lote'
        )->withPivot('activo');
    }
}