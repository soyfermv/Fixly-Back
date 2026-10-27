<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TipoReporte extends Model
{
    protected $table = 'tipo_reporte';

    protected $appends = ['es_catalogo_base'];

    public function getEsCatalogoBaseAttribute(): bool
    {
        return $this->id_fraccionamiento === null;
    }

    public function scopeDisponiblesPara($query, int $fraccionamiento): void
    {
        $query->where(fn ($scope) => $scope->whereNull('id_fraccionamiento')->orWhere('id_fraccionamiento', $fraccionamiento));
    }

    protected $fillable = [
        'nombre',
        'descripcion',
        'comision',
        'recargo',
        'dias_vencimiento',
        'activo',
    ];

    public function reportes()
    {
        return $this->hasMany(Reporte::class, 'id_tipo_reporte');
    }
}
