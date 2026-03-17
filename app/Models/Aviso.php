<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Aviso extends Model
{
    protected $table = 'avisos';

    protected $fillable = [
        'id_usuario',
        'id_fraccionamiento',
        'id_rol',
        'titulo',
        'descripcion',
        'fecha',
        'fecha_expiracion',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'fecha'            => 'datetime',
            'fecha_expiracion' => 'datetime',
            'activo'           => 'boolean',
        ];
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function fraccionamiento()
    {
        return $this->belongsTo(Fraccionamiento::class, 'id_fraccionamiento');
    }

    public function rol()
    {
        return $this->belongsTo(Rol::class, 'id_rol');
    }
}