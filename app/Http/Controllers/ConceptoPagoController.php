<?php

namespace App\Http\Controllers;

use App\Models\ConceptoPago;
use App\Models\Bitacora;
use App\Models\Cargo;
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
    'monto_base'      => $request->monto_base === "" ? 0 : $request->monto_base,
            'dia_cobro'       => $request->dia_cobro === "" ? null : $request->dia_cobro,
            'recargo'         => $request->recargo === "" ? null : $request->recargo,
            'dias_vencimiento'=> $request->dias_vencimiento === "" ? null : $request->dias_vencimiento,
        ]);

        $request->validate([
            'nombre'          => 'required|string|max:255',
            'descripcion'     => 'required|string',
            'periodicidad'    => 'required|in:mensual,bimestral,trimestral,semestral,anual,unico',
            'monto_base'      => 'nullable|numeric', 
            'dia_cobro'       => 'nullable|integer|min:1|max:31',
            'recargo'         => 'nullable|numeric',
            'dias_vencimiento'=> 'nullable|integer',
        ]);

        $concepto = new ConceptoPago();
        $concepto->nombre             = $request->nombre;
        $concepto->descripcion        = $request->descripcion;
        $concepto->periodicidad       = $request->periodicidad;
        $concepto->monto_base         = $request->monto_base ?? 0;
        $concepto->dia_cobro          = $request->dia_cobro ?? 1;
        $concepto->recargo            = $request->recargo ?? 0;
        $concepto->dias_vencimiento   = $request->dias_vencimiento ?? 0;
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
            'dia_cobro'       => $request->dia_cobro === "" ? null : $request->dia_cobro,
            'recargo'         => $request->recargo === "" ? null : $request->recargo,
            'dias_vencimiento'=> $request->dias_vencimiento === "" ? null : $request->dias_vencimiento,
        ]);

        $request->validate([
            'nombre'          => 'sometimes|string|max:255',
            'monto_base'      => 'sometimes|numeric',
            'periodicidad'    => 'sometimes|in:mensual,bimestral,trimestral,semestral,anual,unico',
            'dia_cobro'       => 'nullable|integer|min:1|max:31',
        ]);

        $concepto->nombre       = $request->nombre       ?? $concepto->nombre;
        $concepto->descripcion  = $request->descripcion  ?? $concepto->descripcion;
        $concepto->monto_base   = $request->monto_base   ?? $concepto->monto_base;
        $concepto->periodicidad = $request->periodicidad ?? $concepto->periodicidad;
        $concepto->dia_cobro    = $request->dia_cobro    ?? $concepto->dia_cobro;
        $concepto->recargo      = $request->recargo      ?? $concepto->recargo;
        $concepto->dias_vencimiento = $request->dias_vencimiento ?? $concepto->dias_vencimiento;
        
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

        $idFraccionamiento = $concepto->id_fraccionamiento;

        // 1. Validamos que todos los lotes seleccionados tengan al menos un usuario en la intermedia
        if (strtolower($concepto->periodicidad) === 'unico') {
            foreach ($request->lotes as $loteId) {
                $lote = \App\Models\Lote::find($loteId);
                
                // Buscamos el primer usuario asignado a este lote en la tabla intermedia
                $relacion = DB::table('lotes_usuarios')->where('id_lote', $loteId)->first();
                
                if (!$relacion) {
                    return response()->json([
                        'error' => "El Lote {$lote->numero} no tiene ningún residente asignado en la tabla 'lotes_usuarios'. No se puede generar el cargo."
                    ], 422);
                }
            }
        }

        // 2. Procesamos la transacción condicional
        DB::transaction(function () use ($concepto, $request, $idFraccionamiento) {
            
            if (strtolower($concepto->periodicidad) === 'unico') {
                // PARA CARGO ÚNICO (Se eliminó la restricción de duplicados para permitir múltiples cobros del mismo concepto)
                foreach ($request->lotes as $loteId) {
                    // Obtenemos el id_usuario directo desde la intermedia lotes_usuarios
                    $relacion = DB::table('lotes_usuarios')->where('id_lote', $loteId)->first();

                    Cargo::create([
                        'id_lote'           => $loteId,
                        'id_concepto_pago'  => $concepto->id,
                        'id_usuario'        => $relacion->id_usuario,
                        'id_fraccionamiento'=> $idFraccionamiento,
                        'monto'             => $concepto->monto_base,
                        'total_a_pagar'     => $concepto->monto_base,
                        'estatus'           => 'pendiente',
                        'fecha_emision'     => now(),
                        'fecha_vencimiento' => now()->addDays($concepto->dias_gracia ?? 0),
                    ]);
                }

                // Desmarcamos inmediatamente los lotes asignados para este concepto
                $concepto->lotes()->detach();

            } else {
                // PARA CARGOS RECURRENTES (Mensual, Anual, etc.)
                $concepto->lotes()->sync($request->lotes);
            }
        });

        Bitacora::registrar(2, "Se actualizó la asignación de lotes y emisión de cargos para el concepto: '{$concepto->nombre}'");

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
