<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EstatusLote extends Model
{
    protected $table = 'status_lote';

    protected $fillable = [
        'nombre',
    ];

    public function lotes()
    {
        return $this->hasMany(Lote::class, 'id_statuslote');
    }
}