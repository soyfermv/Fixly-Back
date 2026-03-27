<?php

namespace App\Http\Controllers;

use App\Models\Fraccionamiento;
use App\Models\Bitacora; // 1. Importamos el modelo
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FraccionamientoController extends Controller
{
    // GET — obtener los datos del fraccionamiento del usuario autenticado
    public function show(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $fraccionamiento = Fraccionamiento::findOrFail($usuario->id_fraccionamiento);

        return response()->json($fraccionamiento);
    }

    // PUT — actualizar los datos del fraccionamiento
    public function update(Request $request): JsonResponse
    {
        $request->validate([
            'nombre'             => 'sometimes|string',
            'direccion'          => 'nullable|string',
            'ciudad'             => 'nullable|string',
            'estado'             => 'nullable|string',
            'municipio'          => 'nullable|string',
            'colonia'            => 'nullable|string',
            'codigo_postal'      => 'nullable|string|max:10',
            'telefono_contacto'  => 'nullable|string',
            'email_contacto'     => 'nullable|email',
            'id_plan'            => 'nullable|integer',
            'activo'             => 'nullable|boolean',
        ]);

        $usuario = $request->user();
        $fraccionamiento = Fraccionamiento::findOrFail($usuario->id_fraccionamiento);
        
        // Realizamos la actualización
        $fraccionamiento->update($request->all());

        // 2. Registro de edición en Bitácora
        Bitacora::registrar(2, "Se actualizaron los datos generales del fraccionamiento: {$fraccionamiento->nombre}");

        return response()->json([
            'message'         => 'Fraccionamiento actualizado correctamente',
            'fraccionamiento' => $fraccionamiento,
        ]);
    }
}