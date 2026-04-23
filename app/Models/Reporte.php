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

    protected $appends = ['imagen_url'];

    protected function casts(): array
    {
        return [
            'fecha_reporte' => 'date',
            'activo'        => 'boolean',
        ];
    }

    public function getImagenUrlAttribute()
    {
        return $this->imagen
            ? asset('storage/' . $this->imagen)
            : null;
    }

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

    public function seguimientos()
    {
        return $this->hasMany(SeguimientoReporte::class, 'id_reporte')
            ->orderBy('created_at', 'asc');
    }
}