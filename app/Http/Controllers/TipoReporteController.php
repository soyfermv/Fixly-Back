<?php

namespace App\Http\Controllers;

use App\Models\TipoReporte;
use App\Models\Bitacora;
use Illuminate\Http\Request;

class TipoReporteController extends Controller
{
    public function index(Request $request)
    {
        return response()->json(TipoReporte::disponiblesPara($request->user()->id_fraccionamiento)->where('activo', true)->get());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'nombre'           => 'required|string|max:255',
            'descripcion'      => 'nullable|string',
            'comision'         => 'required|numeric|min:0',
            'recargo'          => 'required|numeric|min:0',
            'dias_vencimiento' => 'required|integer|min:1',
        ]);

        // Al usar $request->all(), asegúrate de que 'recargo' esté en el $fillable del Modelo
        $tipo = new TipoReporte($data);
        $tipo->id_fraccionamiento = $request->user()->id_fraccionamiento;
        $tipo->activo = true;
        $tipo->save();

        Bitacora::registrar(1, "Se creó el tipo de reporte: '{$tipo->nombre}' (Comisión: $ {$tipo->comision}, Recargo: $ {$tipo->recargo})");

        return response()->json(['message' => 'Tipo de reporte creado', 'tipo' => $tipo], 201);
    }

    public function show(Request $request, $id)
    {
        $tipo = TipoReporte::disponiblesPara($request->user()->id_fraccionamiento)->where('activo', true)->findOrFail($id);
        return response()->json($tipo);
    }

    public function update(Request $request, $id)
    {
        $tipo = TipoReporte::disponiblesPara($request->user()->id_fraccionamiento)->findOrFail($id);
        abort_if($tipo->id_fraccionamiento === null, 403, 'El catálogo base de Fixly es de solo lectura. Crea un servicio propio de tu fraccionamiento.');

        $request->validate([
            'nombre'           => 'sometimes|string|max:255',
            'descripcion'      => 'nullable|string',
            'comision'         => 'sometimes|numeric|min:0',
            'recargo'          => 'sometimes|numeric|min:0',
            'dias_vencimiento' => 'sometimes|integer|min:1',
            'activo'           => 'sometimes|boolean',
        ]);

        $tipo->nombre           = $request->nombre           ?? $tipo->nombre;
        $tipo->descripcion      = $request->descripcion      ?? $tipo->descripcion;
        $tipo->comision         = $request->comision         ?? $tipo->comision;
        $tipo->recargo          = $request->recargo          ?? $tipo->recargo;
        $tipo->dias_vencimiento = $request->dias_vencimiento ?? $tipo->dias_vencimiento;
        $tipo->activo           = $request->activo           ?? $tipo->activo;
        $tipo->save();

        Bitacora::registrar(2, "Se actualizó el tipo de reporte: '{$tipo->nombre}' (Comisión: $ {$tipo->comision}, Recargo: $ {$tipo->recargo})");

        return response()->json(['message' => 'Tipo de reporte actualizado', 'tipo' => $tipo]);
    }

    public function destroy(Request $request, $id)
    {
        $tipo = TipoReporte::disponiblesPara($request->user()->id_fraccionamiento)->findOrFail($id);
        abort_if($tipo->id_fraccionamiento === null, 403, 'El catálogo base de Fixly es de solo lectura.');

        Bitacora::registrar(3, "Se eliminó el tipo de reporte: '{$tipo->nombre}'");

        $tipo->activo = false;
        $tipo->save();
        return response()->json(['message' => 'Tipo de reporte eliminado correctamente']);
    }
}
