<?php

namespace App\Http\Controllers;

use App\Models\Fraccionamiento;
use App\Models\Bitacora;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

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
            'telefono_emergencia'   => 'nullable|string|max:15',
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
    
    public function subirPlano(Request $request): JsonResponse
    {
        $request->validate([
            'plano' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $usuario = $request->user();
        $fraccionamiento = Fraccionamiento::findOrFail($usuario->id_fraccionamiento);

        $cloudinary = new \App\Services\CloudinaryService();

        if ($fraccionamiento->plano_imagen) {
            $cloudinary->eliminar($fraccionamiento->plano_imagen);
        }

        $url = $cloudinary->subir($request->file('plano'), 'planos');
        Bitacora::registrar(2, "Se actualizó el plano del fraccionamiento: {$fraccionamiento->nombre}");
        $fraccionamiento->update(['plano_imagen' => $url]);

        return response()->json([
            'message'      => 'Plano actualizado correctamente',
            'plano_imagen' => $url,
        ]);


        
    }
}