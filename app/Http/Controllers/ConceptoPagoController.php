<?php

namespace App\Http\Controllers;

use App\Models\ConceptoPago;
use App\Models\Bitacora;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
        $request->merge([
            'monto_base'  => $request->monto_base === "" ? 0 : $request->monto_base,
            'dia_cobro'   => $request->dia_cobro === "" ? null : $request->dia_cobro,
            'recargo'     => $request->recargo === "" ? null : $request->recargo,
            'dias_gracia' => $request->dias_gracia === "" ? null : $request->dias_gracia,
        ]);

        $request->validate([
            'nombre'       => 'required|string|max:255',
            'descripcion'  => 'required|string',
            'periodicidad' => 'required|in:mensual,bimestral,trimestral,semestral,anual,unico',
            'monto_base'   => 'nullable|numeric', 
            'dia_cobro'    => 'nullable|integer|min:1|max:31',
            'recargo'      => 'nullable|numeric',
            'dias_gracia'  => 'nullable|integer',
        ]);

        $concepto = new ConceptoPago();
        $concepto->nombre             = $request->nombre;
        $concepto->descripcion        = $request->descripcion;
        $concepto->periodicidad       = $request->periodicidad;
        $concepto->monto_base         = $request->monto_base ?? 0;
        $concepto->dia_cobro          = $request->dia_cobro ?? 1;
        $concepto->recargo            = $request->recargo ?? 0;
        $concepto->dias_gracia        = $request->dias_gracia ?? 0;
        $concepto->id_fraccionamiento = $request->user()->id_fraccionamiento;
        $concepto->activo             = true;
        $concepto->save();

        Bitacora::registrar(1, "Se creó el concepto: '{$concepto->nombre}'");

        return response()->json(['message' => 'Concepto creado', 'concepto' => $concepto], 201);
    }

    public function show(Request $request, $id)
    {
        $concepto = ConceptoPago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with('lotes')
            ->firstOrFail();
            
        return response()->json($concepto);
    }

    public function update(Request $request, $id)
    {
        $concepto = ConceptoPago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();

        $request->merge([
            'dia_cobro'   => $request->dia_cobro === "" ? null : $request->dia_cobro,
            'recargo'     => $request->recargo === "" ? null : $request->recargo,
            'dias_gracia' => $request->dias_gracia === "" ? null : $request->dias_gracia,
        ]);

        $request->validate([
            'nombre'       => 'sometimes|string|max:255',
            'monto_base'   => 'sometimes|numeric',
            'periodicidad' => 'sometimes|in:mensual,bimestral,trimestral,semestral,anual,unico',
            'dia_cobro'    => 'nullable|integer|min:1|max:31',
        ]);

        $concepto->nombre       = $request->nombre       ?? $concepto->nombre;
        $concepto->descripcion  = $request->descripcion  ?? $concepto->descripcion;
        $concepto->monto_base   = $request->monto_base   ?? $concepto->monto_base;
        $concepto->periodicidad = $request->periodicidad ?? $concepto->periodicidad;
        $concepto->dia_cobro    = $request->dia_cobro    ?? $concepto->dia_cobro;
        $concepto->recargo      = $request->recargo      ?? $concepto->recargo;
        $concepto->dias_gracia  = $request->dias_gracia  ?? $concepto->dias_gracia;
        
        $concepto->save();

        Bitacora::registrar(2, "Se actualizó el concepto: '{$concepto->nombre}'");

        return response()->json(['message' => 'Concepto actualizado correctamente', 'concepto' => $concepto]);
    }

    public function destroy(Request $request, $id)
    {
        $concepto = ConceptoPago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();

        $concepto->lotes()->detach();

        Bitacora::registrar(3, "Se eliminó el concepto: '{$concepto->nombre}'");

        $concepto->delete();

        return response()->json(['message' => 'Concepto eliminado correctamente']);
    }

    public function asignarLotes(Request $request, $id)
    {
        $request->validate([
            'lotes'   => 'present|array',
            'lotes.*' => 'exists:lotes,id'
        ]);

        $concepto = ConceptoPago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();

        $concepto->lotes()->sync($request->lotes);

        Bitacora::registrar(2, "Se actualizó la asignación de lotes para el concepto: '{$concepto->nombre}'");

        return response()->json([
            'message' => 'Asignación de lotes actualizada correctamente',
            'lotes_asignados' => $concepto->lotes()->pluck('lotes.id')
        ]);
    }

    public function getLotesAsignados(Request $request, $id)
    {
        $concepto = ConceptoPago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();

        return response()->json($concepto->lotes()->pluck('lotes.id'));
    }
}