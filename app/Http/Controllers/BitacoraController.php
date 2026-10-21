<?php

namespace App\Http\Controllers;

use App\Models\Bitacora;
use Illuminate\Http\Request;

class BitacoraController extends Controller
{
    public function index(Request $request)
    {
        $logs = Bitacora::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with('usuario')->orderBy('fecha', 'desc')->get();

        $data = $logs->map(function ($log) {
            return [
                'id'             => $log->id,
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
