<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Aviso;
use App\Models\Notificacion;
use App\Models\Bitacora;
use App\Models\Usuario;
use App\Notifications\NuevoAvisoNotification;
use Illuminate\Support\Facades\Notification;

class AvisoController extends Controller
{
    public function index(Request $request)
    {
        $avisos = Aviso::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->when((int) $request->user()->id_rol === 2, fn ($q) => $q->where('id', '>', (int) $request->user()->avisos_eliminados_hasta))
            ->when((int) $request->user()->id_rol === 2, fn ($q) => $q->where(fn ($roles) => $roles->whereNull('id_rol')->orWhere('id_rol', 2)))
            ->with('fraccionamiento')->get();

        return response()->json($avisos);
    }

    public function store(Request $request)
    {
        $request->validate([
            'titulo'           => 'required|string|max:255',
            'descripcion'      => 'required|string',
            'fecha_expiracion' => 'nullable|date|after:today',
            'id_rol'           => 'nullable|exists:roles,id',
            'activo'           => 'sometimes|boolean',
        ]);

        $aviso = new Aviso();
        $aviso->titulo             = $request->titulo;
        $aviso->descripcion        = $request->descripcion;
        $aviso->fecha              = now();
        $aviso->fecha_expiracion   = $request->fecha_expiracion;
        $aviso->id_rol             = $request->id_rol;
        $aviso->activo             = $request->activo ?? true;
        $aviso->id_usuario         = $request->user()->id;
        $aviso->id_fraccionamiento = $request->user()->id_fraccionamiento;
        $aviso->save();

        // ── Obtenemos los residentes activos del fraccionamiento ──────────────
        $residentes = Usuario::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->where('id_rol', 2)
            ->where('activo', 1)
            ->get();

        // 1. Guardar en la tabla de notificaciones de la BD (para la campana in-app)
        foreach ($residentes as $residente) {
            Notificacion::crearDeAviso(
                idUsuario:        $residente->id,
                tituloAviso:      $request->titulo,
                descripcionAviso: $request->descripcion
            );
        }

        // 2. Enviar la notificación Push a los celulares/dispositivos suscritos
        Notification::send($residentes, new NuevoAvisoNotification($request->titulo, $request->descripcion));
        // ─────────────────────────────────────────────────────────────────────

        Bitacora::registrar(1, "Se publicó un nuevo aviso: {$aviso->titulo}");

        return response()->json([
            'message' => 'Aviso creado correctamente',
            'aviso'   => $aviso->load(['usuario', 'rol']),
        ], 201);
    }

    public function show(Request $request, $id)
    {
        $aviso = Aviso::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->when((int) $request->user()->id_rol === 2, fn ($q) => $q->where('id', '>', (int) $request->user()->avisos_eliminados_hasta))
            ->when((int) $request->user()->id_rol === 2, fn ($q) => $q->where(fn ($roles) => $roles->whereNull('id_rol')->orWhere('id_rol', 2)))
            ->with(['usuario', 'rol'])
            ->first();

        if (!$aviso) {
            return response()->json(['message' => 'Aviso no encontrado'], 404);
        }

        return response()->json($aviso);
    }

    public function update(Request $request, $id)
    {
        $aviso = Aviso::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->first();

        if (!$aviso) {
            return response()->json(['message' => 'Aviso no encontrado'], 404);
        }

        $request->validate([
            'titulo'           => 'sometimes|string|max:255',
            'descripcion'      => 'sometimes|string',
            'fecha'            => 'sometimes|date',
            'fecha_expiracion' => 'nullable|date|after:fecha',
            'id_rol'           => 'nullable|exists:roles,id',
            'activo'           => 'sometimes|boolean',
        ]);

        $aviso->titulo           = $request->titulo           ?? $aviso->titulo;
        $aviso->descripcion      = $request->descripcion      ?? $aviso->descripcion;
        $aviso->fecha            = $request->fecha            ?? $aviso->fecha;
        $aviso->fecha_expiracion = $request->fecha_expiracion ?? $aviso->fecha_expiracion;
        $aviso->id_rol           = $request->id_rol           ?? $aviso->id_rol;
        $aviso->activo           = $request->activo           ?? $aviso->activo;
        $aviso->save();

        Bitacora::registrar(2, "Se actualizaron los datos del aviso: {$aviso->titulo}");

        return response()->json([
            'message' => 'Aviso actualizado correctamente',
            'aviso'   => $aviso->load(['usuario', 'rol']),
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $aviso = Aviso::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->first();

        if (!$aviso) {
            return response()->json(['message' => 'Aviso no encontrado'], 404);
        }

        Bitacora::registrar(3, "Se eliminó el aviso permanentemente: {$aviso->titulo}");

        $aviso->delete();

        return response()->json(['message' => 'Aviso eliminado correctamente']);
    }
}
