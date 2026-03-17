<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoteUsuario extends Model
{
    protected $table = 'lotes_usuarios';

    protected $fillable = [
        'id_lote',
        'id_usuario',
        'id_tipo_residente',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function lote()
    {
        return $this->belongsTo(Lote::class, 'id_lote');
    }

    public function usuario()
    {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function tipoResidente()
    {
        return $this->belongsTo(TipoResidente::class, 'id_tipo_residente');
    }
}
