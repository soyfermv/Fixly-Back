<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\SeguimientoReporte;
use App\Models\Reporte;
use App\Models\Bitacora;
use App\Models\Notificacion;
use Illuminate\Support\Facades\Storage;

class SeguimientoReporteController extends Controller
{
    public function index(Request $request)
    {
        $seguimientos = SeguimientoReporte::with('usuario')
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->whereHas('reporte', fn ($query) => $query->visiblesPara($request->user()))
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
            'imagen'     => 'nullable|image|max:2048',
        ]);

        $imagenPath = null;
        if ($request->hasFile('imagen')) {
            $cloudinary = new \App\Services\CloudinaryService();
            $imagenPath = $cloudinary->subir($request->file('imagen'), 'seguimientos');
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $imagenPath) {
            $reporte = Reporte::whereKey($request->id_reporte)
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->lockForUpdate()->firstOrFail();

            $seguimiento = SeguimientoReporte::create([
                'id_reporte'          => $request->id_reporte,
                'id_usuario'          => $request->user()->id,
                'id_fraccionamiento'  => $request->user()->id_fraccionamiento ?? null,
                'comentario'          => $request->comentario,
                'estatus'             => $request->estatus,
                'imagen'              => $imagenPath,
                'fecha_actualizacion' => now(),
            ]);

            $estatusAnterior = trim(strtolower($reporte->estatus ?? ''));
            $estatusNuevo    = trim(strtolower($request->estatus));

            $reporte->estatus = $request->estatus;
            $reporte->save();

            // Notificar en app al residente
            Notificacion::crearDeReporte(
                idUsuario: $reporte->id_usuario,
                tituloReporte: $reporte->titulo,
                estadoNuevo: $request->estatus
            );

            // Generar cargo cuando cambia a 'resuelto'
            if ($estatusAnterior !== 'resuelto' && $estatusNuevo === 'resuelto') {
                $cargo = app(\App\Services\CargoReporteService::class)->generar($reporte);
                if ($cargo) {
                    Bitacora::registrar(
                        1,
                        "Se generó cargo de $ {$cargo->monto} por resolución de reporte: '{$reporte->titulo}'",
                        $reporte->id_fraccionamiento
                    );
                    $residente = $reporte->usuario;
                    if ($residente) {
                        Notificacion::crearDePago(
                            idUsuario: $residente->id,
                            concepto: "Comisión por reporte: {$reporte->titulo}",
                            monto: (float) $cargo->monto
                        );
                        $residente->notify(new \App\Notifications\NuevoCargoNotification(
                            "Comisión por Gestión de Reporte",
                            (float) $cargo->monto,
                            "Resolución de reporte: {$reporte->titulo}"
                        ));
                    }
                }
            }

            return response()->json($seguimiento->load('usuario'), 201);
        });
    }

    public function show(Request $request, $id)
    {
        $seguimiento = SeguimientoReporte::with('usuario')
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->whereHas('reporte', fn ($query) => $query->visiblesPara($request->user()))
            ->findOrFail($id);
        return response()->json($seguimiento);
    }

    public function update(Request $request, $id)
    {
        $seguimiento = SeguimientoReporte::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->whereHas('reporte', fn ($query) => $query
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento))
            ->findOrFail($id);

        $request->validate([
            'imagen' => 'nullable|image|max:2048',
        ]);

        $imagenPath = $seguimiento->imagen;
        if ($request->hasFile('imagen')) {
            $cloudinary = new \App\Services\CloudinaryService();
            if ($seguimiento->imagen) {
                $cloudinary->eliminar($seguimiento->imagen);
            }
            $imagenPath = $cloudinary->subir($request->file('imagen'), 'seguimientos');
        }

        $seguimiento->update([
            'comentario'          => $request->comentario ?? $seguimiento->comentario,
            'estatus'             => $request->estatus    ?? $seguimiento->estatus,
            'imagen'              => $imagenPath,
            'fecha_actualizacion' => now(),
        ]);

        return response()->json($seguimiento->load('usuario'));
    }
    public function destroy(Request $request, $id)
    {
        $seguimiento = SeguimientoReporte::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->whereHas('reporte', fn ($query) => $query
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento))
            ->findOrFail($id);

        if ($seguimiento->imagen) {
            $cloudinary = new \App\Services\CloudinaryService();
            $cloudinary->eliminar($seguimiento->imagen);
        }

        $seguimiento->delete();
        return response()->json(['message' => 'Seguimiento eliminado']);
    }
}
