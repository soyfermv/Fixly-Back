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
            'nombre'                => 'sometimes|string',
            'direccion'             => 'nullable|string',
            'ciudad'                => 'nullable|string',
            'estado'                => 'nullable|string',
            'municipio'             => 'nullable|string',
            'colonia'               => 'nullable|string',
            'codigo_postal'         => 'nullable|string|max:10',
            'telefono_contacto'     => 'nullable|string',
            'email_contacto'        => 'nullable|email',
            'telefono_emergencia'   => 'nullable|string|max:15',
            'id_plan'               => 'prohibited',
            'plan_expires_at'       => 'prohibited',
            'stripe_billing_customer_id' => 'prohibited',
            'activo'                => 'nullable|boolean',
        ]);

        $usuario = $request->user();
        $fraccionamiento = Fraccionamiento::findOrFail($usuario->id_fraccionamiento);

        $fraccionamiento->update($request->except(['id_plan', 'plan_expires_at', 'stripe_billing_customer_id']));

        Bitacora::registrar(2, "Se actualizaron los datos generales del fraccionamiento: {$fraccionamiento->nombre}");

        return response()->json([
            'message'         => 'Fraccionamiento actualizado correctamente',
            'fraccionamiento' => $fraccionamiento,
        ]);
    }

    // POST — subir imagen promocional del fraccionamiento
    public function subirImagen(Request $request): JsonResponse
    {
        $request->validate([
            'imagen' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $usuario = $request->user();
        $fraccionamiento = Fraccionamiento::findOrFail($usuario->id_fraccionamiento);

        $cloudinary = new \App\Services\CloudinaryService();

        if ($fraccionamiento->imagen) {
            $cloudinary->eliminar($fraccionamiento->imagen);
        }

        $url = $cloudinary->subir($request->file('imagen'), 'fraccionamientos');
        $fraccionamiento->update(['imagen' => $url]);

        Bitacora::registrar(2, "Se actualizó la imagen del fraccionamiento: {$fraccionamiento->nombre}");

        return response()->json([
            'message' => 'Imagen actualizada correctamente',
            'imagen'  => $url,
        ]);
    }

    // POST — subir plano del fraccionamiento
    public function subirPlano(Request $request): JsonResponse
    {
        $request->validate([
            'plano' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
        ], [
            'plano.uploaded' => 'El servidor no pudo recibir el plano. Su límite de carga por archivo es '.ini_get('upload_max_filesize').'. Reduce el peso de la imagen y vuelve a intentarlo.',
            'plano.max' => 'El plano pesa demasiado. El tamaño máximo permitido es de 5 MB.',
            'plano.required' => 'Selecciona una imagen para el plano.',
            'plano.image' => 'El archivo del plano debe ser una imagen válida.',
            'plano.mimes' => 'Selecciona un plano en formato JPG, PNG o WEBP.',
        ]);

        $usuario = $request->user();
        $fraccionamiento = Fraccionamiento::findOrFail($usuario->id_fraccionamiento);

        $cloudinary = new \App\Services\CloudinaryService();

        if ($fraccionamiento->plano_imagen) {
            $cloudinary->eliminar($fraccionamiento->plano_imagen);
        }

        $url = $cloudinary->subir($request->file('plano'), 'planos');
        $fraccionamiento->update(['plano_imagen' => $url]);

        Bitacora::registrar(2, "Se actualizó el plano del fraccionamiento: {$fraccionamiento->nombre}");

        return response()->json([
            'message'      => 'Plano actualizado correctamente',
            'plano_imagen' => $url,
        ]);
    }

    public function eliminarImagen(Request $request): JsonResponse
{
    $usuario = $request->user();
    $fraccionamiento = Fraccionamiento::findOrFail($usuario->id_fraccionamiento);

    if ($fraccionamiento->imagen) {
        $cloudinary = new \App\Services\CloudinaryService();
        $cloudinary->eliminar($fraccionamiento->imagen);
        $fraccionamiento->update(['imagen' => null]);
    }

    Bitacora::registrar(2, "Se eliminó la imagen del fraccionamiento: {$fraccionamiento->nombre}");

    return response()->json(['message' => 'Imagen eliminada correctamente']);
}
}
