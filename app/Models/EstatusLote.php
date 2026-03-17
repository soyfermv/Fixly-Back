<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EstatusLote extends Model
{
    protected $table = 'estatus_lotes';

    protected $fillable = [
        'nombre',
    ];

    public function lotes()
    {
        return $this->hasMany(Lote::class, 'id_statuslote');
    }
}