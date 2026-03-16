<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SeguimientoReporte extends Model
{
    protected $table = 'seguimiento_reporte';

    protected $fillable = [
        'id_reporte',
        'id_usuario',
        'id_fraccionamiento',
        'comentario',
        'imagen',
        'estatus',
        'fecha_actualizacion',
    ];

    protected function casts(): array
    {
        return [
            'fecha_actualizacion' => 'datetime',
        ];
    }

    public function reporte()
    {
        return $this->belongsTo(Reporte::class, 'id_reporte');
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function fraccionamiento()
    {
        return $this->belongsTo(Fraccionamiento::class, 'id_fraccionamiento');
    }
}