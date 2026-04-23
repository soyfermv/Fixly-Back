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
        'id_tipo_reporte', // 🚀 Inyectado de V2: Necesario para comisiones
        'titulo',
        'descripcion',
        'fecha_reporte',
        'imagen',
        'estatus',
        'activo',
    ];

    // 🚀 Mantenido de V1: Facilita mostrar imágenes en el Front
    protected $appends = ['imagen_url']; 

    protected function casts(): array
    {
        return [
            'fecha_reporte' => 'date',
            'activo'        => 'boolean',
        ];
    }

    // 🚀 Mantenido de V1: Accessor para la URL de la imagen
    public function getImagenUrlAttribute() 
    {
        return $this->imagen 
            ? asset('storage/' . $this->imagen) 
            : null;
    }

    // --- Relaciones ---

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

    /**
     * 🚀 Inyectado de V2: Relación con los montos de comisión y recargos
     */
    public function tipoReporte()
    {
        return $this->belongsTo(TipoReporte::class, 'id_tipo_reporte');
    }

    public function seguimientos()
    {
        // Mantenemos el orderBy de V1 para que el Front muestre el historial en orden
        return $this->hasMany(SeguimientoReporte::class, 'id_reporte')
            ->orderBy('created_at', 'asc'); 
    }
}