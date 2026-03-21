<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Permiso extends Model
{
    protected $table = 'permisos';

    protected $fillable = [
        'nombre',
        'clave',
        'id_modulo',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function roles()
    {
        return $this->belongsToMany(
            Rol::class,
            'roles_permisos',
            'id_permiso',
            'id_rol'
        );
    }
    public function modulo()
    {
        return $this->belongsTo(Modulo::class, 'id_modulo');
    }
}