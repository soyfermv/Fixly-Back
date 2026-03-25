<?php

namespace App\Http\Controllers;

use App\Models\Pago;
use App\Models\Cargo;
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
        return response()->json(['message' => 'Pago actualizado', 'pago' => $pago]);
    }

    public function destroy(Request $request, $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $pago = Pago::where('id', $id)
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->firstOrFail();

            // Lógica extra: Si borras el pago, el cargo vuelve a estar pendiente
            if ($pago->id_cargo) {
                Cargo::where('id', $pago->id_cargo)->update(['estatus' => 'pendiente']);
            }

            $pago->delete();
            return response()->json(['message' => 'Pago eliminado y deuda reactivada']);
        });
    }
}