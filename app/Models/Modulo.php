<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Modulo extends Model
{
    protected $table = 'modulos';

    protected $fillable = [
        'nombre',
        'descripcion',
        'activo',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function planes()
    {
        return $this->belongsToMany(
            Plan::class,
            'plan_modulo',
            'id_modulo',
            'id_plan'
        );
    }
}