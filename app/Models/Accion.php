<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Accion extends Model
{
    protected $table = 'acciones';

    protected $fillable = [
        'nombre',
        'id_fraccionamiento',
    ];

    public function fraccionamiento()
    {
        return $this->belongsTo(Fraccionamiento::class, 'id_fraccionamiento');
    }

    public function bitacoras()
    {
        return $this->hasMany(Bitacora::class, 'id_accion');
    }
}