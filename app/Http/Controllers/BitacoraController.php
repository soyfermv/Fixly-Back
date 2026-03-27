<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use Illuminate\Http\Request;

class BitacoraController extends Controller
{
    public function index()
    {
        // Traemos los logs con su usuario cargado
        $logs = Bitacora::with('usuario')->orderBy('fecha', 'desc')->get();

        $data = $logs->map(function ($log) {
            return [
                'id'             => $log->id,
                // Armamos el nombre completo aquí para que el Front no trabaje de más
                'nombre_usuario' => $log->usuario 
                    ? $log->usuario->nombre . ' ' . $log->usuario->apellido_paterno 
                    : 'Sistema',
                'descripcion'    => $log->descripcion,
                'fecha'          => $log->fecha,
            ];
        });

        return response()->json($data);
    }
}