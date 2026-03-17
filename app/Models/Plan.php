<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $table = 'planes';

    protected $fillable = [
        'nombre',
        'descripcion',
        'precio',
        'max_lotes',
        'max_usuarios',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo'       => 'boolean',
            'precio'       => 'decimal:2',
            'max_lotes'    => 'integer',
            'max_usuarios' => 'integer',
        ];
    }

    public function modulos()
    {
        return $this->belongsToMany(
            Modulo::class,
            'plan_modulo',
            'id_plan',
            'id_modulo'
        );
    }

    public function fraccionamientos()
    {
        return $this->hasMany(Fraccionamiento::class, 'id_plan');
    }
}