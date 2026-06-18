<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AlertaPanico extends Model
{
    protected $table = 'alertas_panico';

    protected $fillable = [
        'id_usuario',
        'id_fraccionamiento',
        'id_lote',
        'estatus',
    ];

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function lote()
    {
        return $this->belongsTo(Lote::class, 'id_lote');
    }

    public function fraccionamiento()
    {
        return $this->belongsTo(Fraccionamiento::class, 'id_fraccionamiento');
    }
}