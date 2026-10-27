<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConceptoPago extends Model
{
    protected $table = 'concepto_pago';

    protected $appends = ['es_automatico_reporte'];

    public function getEsAutomaticoReporteAttribute(): bool
    {
        $nombre = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii(trim($this->nombre ?? '')));
        return in_array($nombre, ['comision por gestion de reporte', 'comision por reporte', 'comision por ayuda a domicilio', 'servicios a domicilio'], true)
            || (array_key_exists('tiene_cargos_reporte', $this->attributes)
                ? (bool) $this->attributes['tiene_cargos_reporte']
                : $this->cargos()->where('origen', 'reporte')->exists());
    }

    public function asegurarManual(): void
    {
        abort_if($this->es_automatico_reporte, 409, 'Este concepto es automático. La comisión se genera al resolver el reporte y no admite cambios ni asignaciones manuales.');
    }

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
            'monto_base' => 'decimal:2', 'recargo' => 'decimal:2', 'dia_cobro' => 'integer',
            'dias_gracia' => 'integer', 'activo' => 'boolean',
        ];
    }

    public static function paraComisionDomicilio(int $fraccionamientoId): self
    {
        return \Illuminate\Support\Facades\DB::transaction(function () use ($fraccionamientoId) {
            Fraccionamiento::whereKey($fraccionamientoId)->lockForUpdate()->firstOrFail();
            return self::firstOrCreate(['id_fraccionamiento' => $fraccionamientoId, 'nombre' => 'Comisión por ayuda a domicilio'], [
                'descripcion' => 'Comisión aceptada al solicitar ayuda, adicional al costo del servicio.',
                'monto_base' => 0, 'periodicidad' => 'unico', 'dias_gracia' => 15, 'recargo' => 0, 'activo' => true,
            ]);
        });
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
        )->withPivot('activo')->withTimestamps();
    }
}
