<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class Bitacora extends Model
{
    protected $table = 'bitacora';
    
    protected $fillable = [
        'id_usuario', 
        'id_fraccionamiento', 
        'descripcion', 
        'fecha'
    ];

    public $timestamps = true;

    // Relaciones
    public function usuario() {
        return $this->belongsTo(Usuario::class, 'id_usuario');
    }

    public function fraccionamiento() {
        return $this->belongsTo(Fraccionamiento::class, 'id_fraccionamiento');
    }

    /**
     * Ajustado para soportar Jobs automáticos donde no hay sesión de usuario.
     */
    public static function registrar($tipo,$descripcion, $id_fracc = null,$idUsuario = null)
    {
        $user = Auth::user();$acciones = [
            1 => 'REGISTRO',
            2 => 'EDICIÓN',
            3 => 'ELIMINACIÓN'
        ];

        $prefijo = $acciones[$tipo] ?? 'MOVIMIENTO';

        return self::create([
            // Si no hay usuario en sesión ni proporcionado, asigna 0 (Sistema) para evitar NOT NULL error
            'id_usuario'         => $idUsuario ?? ($user ? $user->id : 0), 'id_fraccionamiento' =>$id_fracc ?? ($user ? $user->id_fraccionamiento : null), 
            'descripcion'        => "[$prefijo] -$descripcion",
            'fecha'              => now(),
        ]);
    }
}
