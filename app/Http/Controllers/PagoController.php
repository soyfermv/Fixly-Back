<?php

namespace App\Http\Controllers;

use App\Models\Pago;
use App\Models\Cargo;
use App\Models\Bitacora; // 1. Importamos el modelo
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
            'monto'       => 'required|numeric',
        ]);

        return DB::transaction(function () use ($request) {
            $cargo = Cargo::findOrFail($request->id_cargo);
            
            $pago = new Pago($request->all());
            $pago->id_usuario = $cargo->id_usuario;
            $pago->id_fraccionamiento = $request->user()->id_fraccionamiento;
            $pago->fecha_pago = now();
            $pago->estatus = 'pagado';
            $pago->save();

            // Al crear el pago, el cargo se marca como pagado
            $cargo->update(['estatus' => 'pagado']);

            // Cargamos relaciones para un mensaje descriptivo
            $pago->load(['cargo.conceptoPago', 'cargo.lote']);

            // 2. Registro de creación
            Bitacora::registrar(1, "Se registró un pago de $ {$pago->monto} via {$pago->metodo_pago} para el concepto '{$pago->cargo->conceptoPago->nombre}' del lote {$pago->cargo->lote->numero}");

            return response()->json(['message' => 'Pago registrado correctamente', 'pago' => $pago], 201);
        });
    }

    public function show(Request $request, $id)
    {
        $pago = Pago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['usuario', 'cargo'])
            ->firstOrFail();
        return response()->json($pago);
    }

    public function update(Request $request, $id)
    {
        $pago = Pago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();

        $pago->update($request->all());

        // 3. Registro de edición
        Bitacora::registrar(2, "Se actualizaron los datos del pago ID: {$pago->id} por monto de $ {$pago->monto}");

        return response()->json(['message' => 'Pago actualizado', 'pago' => $pago]);
    }

    public function destroy(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $pago = Pago::where('id', $id)
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->with(['cargo.conceptoPago', 'cargo.lote']) // Cargamos datos antes de borrar
                ->firstOrFail();

            // Lógica extra: Si borras el pago, el cargo vuelve a estar pendiente
            if ($pago->id_cargo) {
                Cargo::where('id', $pago->id_cargo)->update(['estatus' => 'pendiente']);
            }

            // 4. Registro de eliminación (antes del delete)
            Bitacora::registrar(3, "Se eliminó el pago de $ {$pago->monto} y se reactivó la deuda de '{$pago->cargo->conceptoPago->nombre}' para el lote {$pago->cargo->lote->numero}");

            $pago->delete();
            return response()->json(['message' => 'Pago eliminado y deuda reactivada']);
        });
    }
}