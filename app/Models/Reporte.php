<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reporte extends Model
{
    protected $table = 'reportes';

    protected $fillable = [
        'id_usuario',
        'id_fraccionamiento',
        'id_lote',
        'titulo',
        'descripcion',
        'fecha_reporte',
        'imagen',
        'estatus',
        'activo',
    ];

    protected $appends = ['imagen_url']; // 👈 agregado

    protected function casts(): array
    {
        return [
            'fecha_reporte' => 'date',
            'activo'        => 'boolean',
        ];
    }

    public function getImagenUrlAttribute() // 👈 agregado
    {
        return $this->imagen 
            ? asset('storage/' . $this->imagen) 
            : null;
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function fraccionamiento()
    {
        return $this->belongsTo(Fraccionamiento::class, 'id_fraccionamiento');
    }

    public function lote()
    {
        return $this->belongsTo(Lote::class, 'id_lote');
    }

    public function seguimientos()
    {
        return $this->hasMany(SeguimientoReporte::class, 'id_reporte')
            ->orderBy('created_at', 'asc'); // cronológico como el front
    }
}