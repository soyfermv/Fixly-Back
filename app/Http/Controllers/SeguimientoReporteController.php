<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\SeguimientoReporte;
use Illuminate\Support\Facades\Storage; // 👈 agregado

class SeguimientoReporteController extends Controller
{
    public function index(Request $request)
    {
        $seguimientos = SeguimientoReporte::with('usuario')
            ->where('id_reporte', $request->id_reporte)
            ->orderBy('created_at', 'asc')
            ->get();

        return response()->json($seguimientos);
    }

    public function store(Request $request)
    {
        $request->validate([
            'id_reporte' => 'required|exists:reportes,id',
            'comentario' => 'required|string',
            'estatus'    => 'required|in:abierto,en_proceso,resuelto,cerrado,cancelado',
            'imagen'     => 'nullable|image|max:2048', // 👈 agregado
        ]);

        $imagenPath = null;

        if ($request->hasFile('imagen')) {
            $imagenPath = $request->file('imagen')->store('seguimientos', 'public');
        }

        $seguimiento = SeguimientoReporte::create([
            'id_reporte'          => $request->id_reporte,
            'id_usuario'          => $request->user()->id,
            'id_fraccionamiento'  => $request->user()->id_fraccionamiento ?? null,
            'comentario'          => $request->comentario,
            'estatus'             => $request->estatus,
            'imagen'              => $imagenPath, // 👈 aquí sí guarda bien
            'fecha_actualizacion' => now(),
        ]);

        return response()->json($seguimiento->load('usuario'), 201);
    }

    public function show($id)
    {
        $seguimiento = SeguimientoReporte::with('usuario')->findOrFail($id);
        return response()->json($seguimiento);
    }

    public function update(Request $request, $id)
    {
        $seguimiento = SeguimientoReporte::findOrFail($id);

        $request->validate([
            'imagen' => 'nullable|image|max:2048', // 👈 agregado
        ]);

        $imagenPath = $seguimiento->imagen;

        if ($request->hasFile('imagen')) {

            // 🔥 borrar imagen anterior
            if ($seguimiento->imagen) {
                Storage::disk('public')->delete($seguimiento->imagen);
            }

            // 🔥 guardar nueva
            $imagenPath = $request->file('imagen')->store('seguimientos', 'public');
        }

        $seguimiento->update([
            'comentario'          => $request->comentario ?? $seguimiento->comentario,
            'estatus'             => $request->estatus    ?? $seguimiento->estatus,
            'imagen'              => $imagenPath,
            'fecha_actualizacion' => now(),
        ]);

        return response()->json($seguimiento->load('usuario'));
    }

    public function destroy($id)
    {
        $seguimiento = SeguimientoReporte::findOrFail($id);

        // 🔥 borrar imagen del storage
        if ($seguimiento->imagen) {
            Storage::disk('public')->delete($seguimiento->imagen);
        }

        $seguimiento->delete();

        return response()->json(['message' => 'Seguimiento eliminado']);
    }
}