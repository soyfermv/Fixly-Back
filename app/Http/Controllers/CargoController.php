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

        $cargo = new Cargo();
        $cargo->id_concepto_pago   = $request->id_concepto_pago;
        $cargo->id_usuario         = $request->id_usuario;
        $cargo->id_lote            = $request->id_lote;
        $cargo->monto              = $request->monto;
        $cargo->monto_recargo      = $request->monto_recargo ?? 0;
        $cargo->fecha_emision      = $request->fecha_emision ?? now();
        $cargo->fecha_vencimiento  = $request->fecha_vencimiento;
        $cargo->estatus            = $request->estatus ?? 'pendiente';
        $cargo->id_fraccionamiento = $request->user()->id_fraccionamiento;
        $cargo->activo             = true;
        $cargo->origen             = 'periodico';

        $cargo->save();

        //  IMPORTANTE: recargar relaciones
        $cargo->load(['conceptoPago', 'lote']);

        $concepto = $cargo->conceptoPago?->nombre ?? 'N/A';
        $lote     = $cargo->lote?->numero ?? 'N/A';

        Bitacora::registrar(1, "Se generó un cargo de $ {$cargo->monto} por concepto de '{$concepto}' al lote {$lote}");
        // Notificar al residente del lote
        \App\Models\Notificacion::crearDePago(
            idUsuario: $cargo->id_usuario,
            concepto:  $concepto,
            monto:     (float) $cargo->monto
        );
        return response()->json(['message' => 'Cargo generado correctamente', 'cargo' => $cargo], 201);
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

        $request->validate([
            'id_concepto_pago'  => 'sometimes|nullable|exists:concepto_pago,id',
            'id_usuario'        => 'sometimes|exists:usuarios,id',
            'id_lote'           => 'sometimes|exists:lotes,id',
            'monto'             => 'sometimes|numeric',
            'estatus'           => 'sometimes|string',
            'fecha_vencimiento' => 'sometimes|date',
        ]);

        $data = $request->only([
            'id_concepto_pago',
            'id_usuario',
            'id_lote',
            'monto',
            'monto_recargo',
            'fecha_vencimiento',
            'estatus'
        ]);

        //  Evitar enviar 0 en FK (rompe relación)
        if (isset($data['id_concepto_pago']) && $data['id_concepto_pago'] == 0) {
            unset($data['id_concepto_pago']);
        }

        //  Limpiar valores vacíos
        $data = array_filter($data, function ($value) {
            return $value !== '' && $value !== null;
        });

        $cargo->update($data);

        $cargo->load(['conceptoPago', 'lote']);

        $concepto = $cargo->conceptoPago?->nombre ?? 'N/A';
        $lote     = $cargo->lote?->numero ?? 'N/A';

        Bitacora::registrar(
            2,
            "Se actualizaron los datos del cargo por '{$concepto}' ($ {$cargo->monto}) del lote {$lote}"
        );

        return response()->json([
            'message' => 'Cargo actualizado con éxito',
            'cargo' => $cargo
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $cargo = Cargo::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['conceptoPago', 'lote'])
            ->firstOrFail();

        $concepto = $cargo->conceptoPago?->nombre ?? 'N/A';
        $lote     = $cargo->lote?->numero ?? 'N/A';

        Bitacora::registrar(3, "Se eliminó el cargo de '{$concepto}' por $ {$cargo->monto} del lote {$lote}");

        $cargo->delete();

        return response()->json(['message' => 'Cargo eliminado correctamente']);
    }
}
