<?php

namespace App\Http\Controllers;

use App\Models\Pago;
use App\Models\Cargo;
use App\Models\Bitacora;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PagoController extends Controller
{
    public function index(Request $request)
    {
        $pagos = Pago::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['usuario', 'cargo.conceptoPago', 'cargo.lote'])
            ->get();

        return response()->json($pagos);
    }

    public function store(Request $request)
    {
        $request->validate([
            'id_cargo'    => 'required|exists:cargos,id',
            'metodo_pago' => 'required|string',
            'monto'       => 'required|numeric|min:0',
        ]);

        return DB::transaction(function () use ($request) {
            $cargo = Cargo::findOrFail($request->id_cargo);

            // 🚀 Validación de monto contra total con recargos
            $montoEsperado = (float) $cargo->total_a_pagar;
            $montoRecibido = (float) $request->monto;

            if ($montoRecibido < $montoEsperado) {
                return response()->json([
                    'message' => "Monto insuficiente. El total a pagar es $ {$montoEsperado}"
                ], 422);
            }

            $pago = new Pago();
            $pago->id_cargo            = $cargo->id;
            $pago->id_usuario          = $cargo->id_usuario;
            $pago->id_fraccionamiento  = $request->user()->id_fraccionamiento;
            $pago->monto               = $montoRecibido;
            $pago->metodo_pago         = $request->metodo_pago;
            $pago->fecha_pago          = now();
            $pago->estatus             = 'pagado';
            $pago->save();

            // ✅ Marcar cargo como pagado
            $cargo->update(['estatus' => 'pagado']);

            $pago->load(['cargo.conceptoPago', 'cargo.lote']);

            $concepto = $pago->cargo->conceptoPago?->nombre ?? 'Comisión por reporte';
            $lote     = $pago->cargo->lote?->numero ?? 'N/A';
            $admins = \App\Models\Usuario::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->where('id_rol', 1)
                ->get();
            $dueño = \App\Models\Usuario::whereHas('lotes', function ($q) use ($pago) {
                $q->where('lotes.id', $pago->cargo->id_lote);
            })->first();

            $nombreDueño = $dueño
                ? "{$dueño->nombre} {$dueño->apellido_paterno}"
                : 'N/A';
            foreach ($admins as $admin) {
                \App\Models\Notificacion::crearDePagoParaAdmin(
                    idAdmin: $admin->id,
                    concepto: $concepto,
                    monto: $pago->monto,
                    lote: $lote,
                    dueño: $nombreDueño
                );
            }
            Bitacora::registrar(
                1,
                "Se registró un pago de $ {$pago->monto} via {$pago->metodo_pago} para '{$concepto}' del lote {$lote} perteneciente a {$nombreDueño}"
            );

            return response()->json([
                'message' => 'Pago registrado correctamente',
                'pago' => $pago
            ], 201);
        });
    }

    public function show(Request $request, $id)
    {
        $pago = Pago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['usuario', 'cargo.conceptoPago', 'cargo.lote'])
            ->firstOrFail();

        return response()->json($pago);
    }

    public function update(Request $request, $id)
    {
        $pago = Pago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();

        $request->validate([
            'metodo_pago' => 'sometimes|string',
            'monto'       => 'sometimes|numeric|min:0',
        ]);

        $pago->update($request->only(['metodo_pago', 'monto']));

        Bitacora::registrar(
            2,
            "Se actualizaron los datos del pago ID: {$pago->id} por monto de $ {$pago->monto}"
        );

        return response()->json([
            'message' => 'Pago actualizado correctamente',
            'pago' => $pago
        ]);
    }

    public function destroy(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $pago = Pago::where('id', $id)
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->with(['cargo.conceptoPago', 'cargo.lote'])
                ->firstOrFail();

            // 🔁 Reactivar deuda
            if ($pago->id_cargo) {
                Cargo::where('id', $pago->id_cargo)
                    ->update(['estatus' => 'pendiente']);
            }

            $concepto = $pago->cargo->conceptoPago?->nombre ?? 'Comisión por reporte';
            $lote     = $pago->cargo->lote?->numero ?? 'N/A';

            Bitacora::registrar(
                3,
                "Se eliminó el pago de $ {$pago->monto} y se reactivó la deuda de '{$concepto}' para el lote {$lote}"
            );

            $pago->delete();

            return response()->json([
                'message' => 'Pago eliminado y deuda reactivada'
            ]);
        });
    }
}