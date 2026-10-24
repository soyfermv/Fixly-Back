<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lote extends Model
{
    protected $table = 'lotes';

    protected static function booted(): void
    {
        static::deleting(fn (self $lote) => $lote->asegurarEliminable());
    }

    public function asegurarEliminable(): void
    {
        abort_if($this->cargos()->exists() || $this->reportes()->whereNotNull('comision_aceptada_at')->exists(), 409,
            'Este lote tiene historial financiero y no se puede eliminar. Desactívalo para conservar sus pagos y comisiones.');
    }

    protected $fillable = [
        'numero',
        'manzana',
        'id_statuslote',
        'id_fraccionamiento',
        'tiene_adeudo',
        'coordenadas',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'tiene_adeudo' => 'boolean',
            'activo'       => 'boolean',
            'coordenadas'  => 'array',
        ];
    }

    public function fraccionamiento()
    {
        return $this->belongsTo(Fraccionamiento::class, 'id_fraccionamiento');
    }

    public function statusLote()
    {
        return $this->belongsTo(EstatusLote::class, 'id_statuslote');
    }

    public function usuarios()
    {
        return $this->belongsToMany(
            Usuario::class,
            'lotes_usuarios',
            'id_lote',
            'id_usuario'
        )->withPivot('id_tipo_residente', 'activo')
        ->withTimestamps();
    }

    public function propietario()
    {
        return $this->hasOne(LoteUsuario::class, 'id_lote')
            ->where('id_tipo_residente', 1) // dueño
            ->where('activo', true);
    }

    public function cargos()
    {
        return $this->hasMany(Cargo::class, 'id_lote');
    }

    public function reportes()
    {
        return $this->hasMany(Reporte::class, 'id_lote');
    }

    public function conceptos()
    {
        // Relaciona Lote con ConceptoPago a través de la tabla pivote lote_concepto
        return $this->belongsToMany(
            ConceptoPago::class, 
            'lote_concepto', 
            'id_lote', 
            'id_concepto_pago'
        )->withPivot('activo')->withTimestamps()->wherePivot('activo', true);
    }
}
