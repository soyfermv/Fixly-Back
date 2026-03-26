<?php

namespace App\Http\Controllers;

use App\Models\ConceptoPago;
use Illuminate\Http\Request;

class ConceptoPagoController extends Controller
{
    public function index(Request $request)
    {
        return response()->json(
            ConceptoPago::where('id_fraccionamiento', $request->user()->id_fraccionamiento)->get()
        );
    }

    public function store(Request $request)
    {
        $request->validate([
            'nombre'       => 'required|string|max:255',
            'monto_base'   => 'required|numeric',
            'periodicidad' => 'required|string',
            'dia_cobro'    => 'required|integer',
        ]);

        $concepto = new ConceptoPago($request->all());
        $concepto->id_fraccionamiento = $request->user()->id_fraccionamiento;
        $concepto->activo = true;
        $concepto->save();

        return response()->json(['message' => 'Concepto creado con éxito', 'concepto' => $concepto], 201);
    }

    public function show(Request $request, $id)
    {
        $concepto = ConceptoPago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();
        return response()->json($concepto);
    }

    public function update(Request $request, $id)
    {
        $concepto = ConceptoPago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();

        $concepto->update($request->all());
        return response()->json(['message' => 'Concepto actualizado', 'concepto' => $concepto]);
    }

    public function destroy(Request $request, $id)
    {
        $concepto = ConceptoPago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();
        
        $concepto->delete();
        return response()->json(['message' => 'Concepto eliminado correctamente']);
    }
}