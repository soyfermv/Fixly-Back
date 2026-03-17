<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lote extends Model
{
    protected $table = 'lotes';

    protected $fillable = [
        'numero',
        'manzana',
        'observaciones',
        'id_statuslote',
        'id_fraccionamiento',
        'tiene_adeudo',
        'coordenadas',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'tiene_adeudo' => 'boolean',
            'activo'       => 'boolean',
            'coordenadas'  => 'array', // convierte automático JSON string ↔ array
        ];
    }

    public function fraccionamiento()
    {
        return $this->belongsTo(Fraccionamiento::class, 'id_fraccionamiento');
    }

    public function statusLote()
    {
        return $this->belongsTo(EstatusLote::class, 'id_statuslote');
    }

    public function usuarios()
    {
        return $this->belongsToMany(
            Usuario::class,
            'lotes_usuarios',
            'id_lote',
            'id_usuario'
        )->withPivot('id_tipo_residente', 'activo')
        ->withTimestamps();
    }

    public function propietario()
    {
        return $this->usuarios()
            ->wherePivot('id_tipo_residente', 1) // 1 = propietario
            ->first();
    }

    public function cargos()
    {
        return $this->hasMany(Cargo::class, 'id_lote');
    }

    public function reportes()
    {
        return $this->hasMany(Reporte::class, 'id_lote');
    }
}