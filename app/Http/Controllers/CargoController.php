<?php

namespace App\Http\Controllers;

use App\Models\Cargo;
use App\Models\Bitacora;
use Illuminate\Http\Request;

class CargoController extends Controller
{
    public function index(Request $request)
    {
        $cargos = Cargo::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['usuario', 'lote', 'conceptoPago'])
            ->get();
        return response()->json($cargos);
    }

    public function store(Request $request)
    {
        $request->validate([
            'id_concepto_pago'  => 'required|exists:concepto_pago,id',
            'id_usuario'        => 'required|exists:usuarios,id',
            'id_lote'           => 'required|exists:lotes,id',
            'monto'             => 'required|numeric',
            'fecha_vencimiento' => 'required|date',
        ]);

        $cargo = new Cargo($request->all());
        $cargo->id_fraccionamiento = $request->user()->id_fraccionamiento;
        $cargo->fecha_emision = $request->fecha_emision ?? now();
        $cargo->estatus = $request->estatus ?? 'pendiente';
        $cargo->activo = true;
        $cargo->save();

        $cargo->load(['conceptoPago', 'lote']);

        Bitacora::registrar(1, "Se generó un cargo de $ {$cargo->monto} por concepto de '{$cargo->conceptoPago->nombre}' al lote {$cargo->lote->numero}");

        return response()->json(['message' => 'Cargo generado', 'cargo' => $cargo], 201);
    }

    public function show(Request $request, $id)
    {
        $cargo = Cargo::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['usuario', 'lote', 'conceptoPago'])
            ->firstOrFail();
        return response()->json($cargo);
    }

    public function update(Request $request, $id)
    {
        $cargo = Cargo::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();

        $cargo->update($request->all());
        
        // 1. Cargamos las relaciones para obtener los nombres
        $cargo->load(['conceptoPago', 'lote']);

        // 2. Mensaje descriptivo sin IDs
        Bitacora::registrar(2, "Se actualizaron los datos del cargo por '{$cargo->conceptoPago->nombre}' ($ {$cargo->monto}) del lote {$cargo->lote->numero}");

        return response()->json(['message' => 'Cargo actualizado', 'cargo' => $cargo]);
    }

    public function destroy(Request $request, $id)
    {
        // 3. Buscamos el cargo y cargamos sus relaciones ANTES de borrarlo
        $cargo = Cargo::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['conceptoPago', 'lote']) // 👈 Vital para tener los nombres
            ->firstOrFail();
        
        // 4. Mensaje descriptivo para la eliminación
        Bitacora::registrar(3, "Se eliminó el cargo de '{$cargo->conceptoPago->nombre}' por $ {$cargo->monto} del lote {$cargo->lote->numero}");
        
        $cargo->delete();
        return response()->json(['message' => 'Cargo eliminado correctamente']);
    }
}