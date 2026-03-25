<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TipoResidente extends Model
{
    protected $table = 'tipos_residente';

    protected $fillable = [
        'nombre',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function lotesUsuarios()
    {
        return $this->hasMany(LoteUsuario::class, 'id_tipo_residente');
    }
    public function fraccionamiento()
    {
        return $this->belongsTo(Fraccionamiento::class, 'id_fraccionamiento');
    }
}