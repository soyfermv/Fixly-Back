<?php

namespace App\Http\Controllers;

use App\Models\Cargo;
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
        return response()->json(['message' => 'Cargo actualizado', 'cargo' => $cargo]);
    }

    public function destroy(Request $request, $id)
    {
        $cargo = Cargo::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();
        
        $cargo->delete();
        return response()->json(['message' => 'Cargo eliminado correctamente']);
    }
}