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

    // Comparte el concepto entre el seeder y los cargos, sin mezclar fraccionamientos.
    public static function paraReportes(int $fraccionamientoId): self
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($fraccionamientoId) {
            Fraccionamiento::whereKey($fraccionamientoId)->lockForUpdate()->firstOrFail();

            // Se conserva también la grafía del seeder anterior para reutilizar sus registros.
            $existente = static::where('id_fraccionamiento', $fraccionamientoId)
                ->whereIn('nombre', ['Comisión por gestion de reporte', 'Comisión por gestión de reporte'])
                ->orderBy('id')->first();

            return $existente ?? static::firstOrCreate([
                'id_fraccionamiento' => $fraccionamientoId,
                'nombre' => 'Comisión por gestión de reporte',
            ], [
                'descripcion' => 'Comisión generada por la gestión del reporte emitido.',
                'monto_base' => 0,
                'periodicidad' => 'unico',
                'dias_gracia' => 5,
                'recargo' => 0,
                'activo' => true,
            ]);
        });
    }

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