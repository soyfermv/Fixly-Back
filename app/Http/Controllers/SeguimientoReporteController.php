<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\SeguimientoReporte;
use App\Models\Reporte;
use App\Models\Cargo;
use App\Models\Bitacora;
use App\Models\Notificacion;
use Illuminate\Support\Facades\Storage;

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
            'imagen'     => 'nullable|image|max:2048',
        ]);

        $imagenPath = null;
        if ($request->hasFile('imagen')) {
            $cloudinary = new \App\Services\CloudinaryService();
            $imagenPath = $cloudinary->subir($request->file('imagen'), 'seguimientos');
        }

        $seguimiento = SeguimientoReporte::create([
            'id_reporte'          => $request->id_reporte,
            'id_usuario'          => $request->user()->id,
            'id_fraccionamiento'  => $request->user()->id_fraccionamiento ?? null,
            'comentario'          => $request->comentario,
            'estatus'             => $request->estatus,
            'imagen'              => $imagenPath,
            'fecha_actualizacion' => now(),
        ]);

        $reporte = Reporte::findOrFail($request->id_reporte);
        $estatusAnterior = $reporte->estatus;
        $reporte->estatus = $request->estatus;
        $reporte->save();
        Notificacion::crearDeReporte(
            idUsuario: $reporte->id_usuario,
            tituloReporte: $reporte->titulo,
            estadoNuevo: $request->estatus
        );

        if ($estatusAnterior !== 'resuelto' && $reporte->estatus === 'resuelto') {
            $reporte->load('tipoReporte');

            if ($reporte->tipoReporte) {
                $cargo = new Cargo();
                $cargo->id_usuario         = $reporte->id_usuario;
                $cargo->id_lote            = $reporte->id_lote;
                $cargo->id_fraccionamiento = $reporte->id_fraccionamiento;
                $cargo->id_concepto_pago   = 1;
                $cargo->origen             = 'reporte';
                $cargo->monto              = (float) $reporte->tipoReporte->comision;
                $cargo->monto_recargo      = (float) ($reporte->tipoReporte->recargo ?? 0);
                $cargo->fecha_emision      = now();

                $dias = (int) ($reporte->tipoReporte->dias_vencimiento ?? 15);
                $cargo->fecha_vencimiento  = now()->addDays($dias)->toDateString();

                $cargo->estatus            = 'pendiente';
                $cargo->activo             = true;
                $cargo->save();

                Bitacora::registrar(
                    1,
                    "Se generó cargo de $ {$cargo->monto} por resolución de reporte: '{$reporte->titulo}'",
                    $reporte->id_fraccionamiento
                );
            }
        }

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

    public function destroy($id)
    {
        $seguimiento = SeguimientoReporte::findOrFail($id);

        if ($seguimiento->imagen) {
            $cloudinary = new \App\Services\CloudinaryService();
            $cloudinary->eliminar($seguimiento->imagen);
        }

        $seguimiento->delete();

        return response()->json(['message' => 'Seguimiento eliminado']);
    }
}
