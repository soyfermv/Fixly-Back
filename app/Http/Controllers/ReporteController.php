<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Reporte;
use App\Models\Cargo;
use App\Models\Bitacora;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;

class ReporteController extends Controller
{
    public function index(Request $request)
    {
        $reportes = Reporte::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['usuario', 'lote', 'seguimientos', 'tipoReporte'])
            ->orderBy('fecha_reporte', 'asc')
            ->get();

        return response()->json($reportes);
    }

    public function store(Request $request)
    {
        $request->validate([
            'titulo'          => 'required|string|max:255',
            'descripcion'     => 'required|string',
            'id_lote'         => 'nullable|exists:lotes,id',
            'id_tipo_reporte' => 'required|exists:tipo_reporte,id',
            'fecha_reporte'   => 'required|date',
            'estatus'         => 'sometimes|string|in:abierto,en_proceso,resuelto,cerrado,cancelado',
            'imagen'          => 'nullable|image|max:2048',
            'activo'          => 'sometimes|boolean',
        ]);

        $reporte = new Reporte();
        $reporte->titulo             = $request->titulo;
        $reporte->descripcion        = $request->descripcion;
        $reporte->id_lote            = $request->id_lote;
        $reporte->id_tipo_reporte    = $request->id_tipo_reporte;
        $reporte->fecha_reporte      = $request->fecha_reporte;
        $reporte->estatus            = $request->estatus ?? 'abierto';
        $reporte->activo             = $request->activo ?? true;
        $reporte->id_usuario         = $request->user()->id;
        $reporte->id_fraccionamiento = $request->user()->id_fraccionamiento;

        if ($request->hasFile('imagen')) {
            $reporte->imagen = $request->file('imagen')->store('reportes', 'public');
        }

        $reporte->save();

        // 🚀 Si nace como 'resuelto', se genera el cargo de inmediato
        if (strtolower($reporte->estatus) === 'resuelto') {
            \Log::info("Generando cargo inicial - Reporte ID: " . $reporte->id);
            $this->generarCargoComision($reporte);
        }

        Bitacora::registrar(1, "Se creó un nuevo reporte: {$reporte->titulo}");

        return response()->json([
            'message' => 'Reporte creado correctamente',
            'reporte' => $reporte->load(['usuario', 'lote', 'seguimientos', 'tipoReporte']),
        ], 201);
    }

    public function show(Request $request, $id)
    {
        $reporte = Reporte::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['usuario', 'lote', 'seguimientos.usuario', 'tipoReporte'])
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
            'titulo'          => 'sometimes|string|max:255',
            'descripcion'     => 'sometimes|string',
            'id_lote'         => 'nullable|exists:lotes,id',
            'id_tipo_reporte' => 'sometimes|exists:tipo_reporte,id',
            'fecha_reporte'   => 'sometimes|date',
            'estatus'         => 'sometimes|string|in:abierto,en_proceso,resuelto,cerrado,cancelado',
            'imagen'          => 'nullable|image|max:2048',
            'activo'          => 'sometimes|boolean',
        ]);

        $estatusAnterior = $reporte->estatus;

        $reporte->titulo          = $request->titulo          ?? $reporte->titulo;
        $reporte->descripcion     = $request->descripcion     ?? $reporte->descripcion;
        $reporte->id_lote         = $request->id_lote         ?? $reporte->id_lote;
        $reporte->id_tipo_reporte = $request->id_tipo_reporte ?? $reporte->id_tipo_reporte;
        $reporte->fecha_reporte   = $request->fecha_reporte   ?? $reporte->fecha_reporte;
        $reporte->estatus         = $request->estatus         ?? $reporte->estatus;
        $reporte->activo          = $request->activo          ?? $reporte->activo;

        if ($request->hasFile('imagen')) {
            if ($reporte->imagen) {
                Storage::disk('public')->delete($reporte->imagen);
            }
            $reporte->imagen = $request->file('imagen')->store('reportes', 'public');
        }

        $reporte->save();

        // 🚀 Si cambia a 'resuelto' ahora, se genera el cargo
        if (strtolower($estatusAnterior) !== 'resuelto' && strtolower($reporte->estatus) === 'resuelto') {
            $this->generarCargoComision($reporte);
        }

        Bitacora::registrar(2, "Se actualizaron los datos del reporte: {$reporte->titulo}");

        return response()->json([
            'message' => 'Reporte actualizado correctamente',
            'reporte' => $reporte->load(['usuario', 'lote', 'seguimientos', 'tipoReporte']),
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

        Bitacora::registrar(3, "Se eliminó el reporte: {$reporte->titulo}");

        if ($reporte->imagen) {
            Storage::disk('public')->delete($reporte->imagen);
        }

        $reporte->delete();

        return response()->json(['message' => 'Reporte eliminado correctamente']);
    }

    private function generarCargoComision(Reporte $reporte): void
    {
        // 1. Buscamos los datos directos para evitar fallos de caché o relaciones nulas
        $tipo = DB::table('tipo_reporte')
            ->where('id', $reporte->id_tipo_reporte)
            ->first();

        if (!$tipo) {
            \Log::error("No se encontró el tipo de reporte ID: " . $reporte->id_tipo_reporte);
            return;
        }

        // 2. Creamos el registro en la tabla cargos
        $cargo = new Cargo();
        $cargo->id_usuario         = $reporte->id_usuario;
        $cargo->id_lote            = $reporte->id_lote;
        $cargo->id_fraccionamiento = $reporte->id_fraccionamiento;
        $cargo->id_concepto_pago   = 1; // El ID que creamos como "puente"
        $cargo->origen             = 'reporte';
        
        // 3. Integración de montos (Comisión + Recargo)
        $cargo->monto              = (float) $tipo->comision;
        $cargo->monto_recargo      = (float) $tipo->recargo; 
        
        $cargo->fecha_emision      = now();
        
        // 4. Fecha de vencimiento dinámica según el tipo
        $dias = (int) ($tipo->dias_vencimiento ?? 15); 
        $cargo->fecha_vencimiento  = now()->addDays($dias)->toDateString();
        
        $cargo->estatus            = 'pendiente';
        $cargo->activo             = true;
        
        $cargo->save();

        \Log::info("Cargo de reporte generado - Monto: {$cargo->monto}, Recargo: {$cargo->monto_recargo}");
    }
}