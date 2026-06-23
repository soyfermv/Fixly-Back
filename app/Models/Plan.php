<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $table = 'planes';

    protected $fillable = [
        'nombre',
        'slug',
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

    public function features()
    {
        return $this->hasMany(PlanFeature::class, 'id_plan');
    }

    
    public function modulos()
    {
        return $this->belongsToMany(
            Modulo::class,
            'plan_modulo',
            'id_plan',
            'id_modulo'
        )->withPivot('value');  // agregar withPivot
    }

    public function fraccionamientos()
    {
        return $this->hasMany(Fraccionamiento::class, 'id_plan');
    }
}