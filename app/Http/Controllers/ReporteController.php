<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Reporte;
use App\Models\Bitacora; // 1. Importamos el modelo
use Illuminate\Support\Facades\Storage;

class ReporteController extends Controller
{
    public function index(Request $request)
    {
        $reportes = Reporte::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['usuario', 'lote', 'seguimientos'])
            ->orderBy('fecha_reporte', 'asc')
            ->get();

        return response()->json($reportes);
    }

    public function store(Request $request)
    {
        $request->validate([
            'titulo'        => 'required|string|max:255',
            'descripcion'   => 'required|string',
            'id_lote'       => 'nullable|exists:lotes,id',
            'fecha_reporte' => 'required|date',
            'estatus'       => 'sometimes|string|in:abierto,en_proceso,resuelto,cerrado,cancelado',
            'imagen'        => 'nullable|image|max:2048',
            'activo'        => 'sometimes|boolean',
        ]);

        $reporte = new Reporte();
        $reporte->titulo             = $request->titulo;
        $reporte->descripcion        = $request->descripcion;
        $reporte->id_lote            = $request->id_lote;
        $reporte->fecha_reporte      = $request->fecha_reporte;
        $reporte->estatus            = $request->estatus ?? 'abierto';
        $reporte->activo             = $request->activo ?? true;
        $reporte->id_usuario         = $request->user()->id;
        $reporte->id_fraccionamiento = $request->user()->id_fraccionamiento;

        if ($request->hasFile('imagen')) {
            $reporte->imagen = $request->file('imagen')->store('reportes', 'public');
        }

        $reporte->save();

        // 2. Registro de creación
        Bitacora::registrar(1, "Se creó un nuevo reporte: {$reporte->titulo}");

        return response()->json([
            'message' => 'Reporte creado correctamente',
            'reporte' => $reporte->load(['usuario', 'lote', 'seguimientos']),
        ], 201);
    }

    public function show(Request $request, $id)
    {
        $reporte = Reporte::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['usuario', 'lote', 'seguimientos.usuario'])
            ->first();

        if (!$reporte) {
            return response()->json(['message' => 'Reporte no encontrado'], 404);
        }

        return response()->json($reporte);
    }

    public function update(Request $request, $id)
    {
        $reporte = Reporte::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->first();

        if (!$reporte) {
            return response()->json(['message' => 'Reporte no encontrado'], 404);
        }

        $request->validate([
            'titulo'        => 'sometimes|string|max:255',
            'descripcion'   => 'sometimes|string',
            'id_lote'       => 'nullable|exists:lotes,id',
            'fecha_reporte' => 'sometimes|date',
            'estatus'       => 'sometimes|string|in:abierto,en_proceso,resuelto,cerrado,cancelado',
            'imagen'        => 'nullable|image|max:2048',
            'activo'        => 'sometimes|boolean',
        ]);

        $reporte->titulo        = $request->titulo        ?? $reporte->titulo;
        $reporte->descripcion   = $request->descripcion   ?? $reporte->descripcion;
        $reporte->id_lote       = $request->id_lote       ?? $reporte->id_lote;
        $reporte->fecha_reporte = $request->fecha_reporte ?? $reporte->fecha_reporte;
        $reporte->estatus       = $request->estatus       ?? $reporte->estatus;
        $reporte->activo        = $request->activo        ?? $reporte->activo;

        if ($request->hasFile('imagen')) {
            if ($reporte->imagen) {
                Storage::disk('public')->delete($reporte->imagen);
            }
            $reporte->imagen = $request->file('imagen')->store('reportes', 'public');
        }

        $reporte->save();

        // 3. Registro de edición
        Bitacora::registrar(2, "Se actualizaron los datos del reporte: {$reporte->titulo}");

        return response()->json([
            'message' => 'Reporte actualizado correctamente',
            'reporte' => $reporte->load(['usuario', 'lote', 'seguimientos']),
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $reporte = Reporte::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->first();

        if (!$reporte) {
            return response()->json(['message' => 'Reporte no encontrado'], 404);
        }

        // 4. Registro de eliminación (antes de borrar para tener el título)
        Bitacora::registrar(3, "Se eliminó el reporte: {$reporte->titulo}");

        if ($reporte->imagen) {
            Storage::disk('public')->delete($reporte->imagen);
        }

        $reporte->delete();

        return response()->json(['message' => 'Reporte eliminado correctamente']);
    }
}