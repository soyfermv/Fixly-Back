<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TipoReporte extends Model
{
    protected $table = 'tipo_reporte';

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