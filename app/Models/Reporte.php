<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reporte extends Model
{
    protected $fillable = [
        'id_usuario',
        'id_fraccionamiento',
        'id_lote',
        'id_tipo_reporte',
        'titulo',
        'descripcion',
        'fecha_reporte',
        'imagen',
        'estatus',
        'activo',
    ];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function lote()
    {
        return $this->belongsTo(Lote::class, 'id_lote');
    }

    public function tipoReporte()
    {
        return $this->belongsTo(TipoReporte::class, 'id_tipo_reporte');
    }

    public function seguimientos() // 👈 agrega esta
    {
        return $this->hasMany(SeguimientoReporte::class, 'id_reporte');
    }
}