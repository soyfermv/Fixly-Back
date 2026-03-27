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
     * MÉTODO PARA REGISTRAR MOVIMIENTOS
     * Ahora fusiona el tipo de acción con la descripción
     */
    public static function registrar($tipo, $descripcion)
    {
        $user = Auth::user();
        
        // 2. Mapeo interno: convertimos el número a texto
        $acciones = [
            1 => 'REGISTRO',
            2 => 'EDICIÓN',
            3 => 'ELIMINACIÓN'
        ];

        $prefijo = $acciones[$tipo] ?? 'MOVIMIENTO';

        return self::create([
            'id_usuario'         => $user->id,
            'id_fraccionamiento' => $user->id_fraccionamiento, 
            'descripcion'        => "[$prefijo] - $descripcion",
            'fecha'              => now(),
        ]);
    }
}