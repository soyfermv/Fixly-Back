<?php

namespace App\Http\Controllers;

use App\Models\Fraccionamiento;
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
        $fraccionamiento->update($request->all());

        return response()->json([
            'message'         => 'Fraccionamiento actualizado correctamente',
            'fraccionamiento' => $fraccionamiento,
        ]);
    }
}
