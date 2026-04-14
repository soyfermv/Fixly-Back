<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Lote;
use App\Models\Bitacora; // 1. Importamos el modelo de Bitácora

class LoteController extends Controller
{
    public function index(Request $request)
    {
        $lotes = Lote::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['statusLote', 'propietario.usuario'])
            ->get()
            ->map(function ($lote) {
                $lote->propietario = $lote->propietario?->usuario;
                return $lote;
            });
            
        return response()->json($lotes);
    }

    public function store(Request $request)
    {
        $request->validate([
            'numero'        => 'required|string|max:20',
            'manzana'       => 'required|string|max:20',
            'id_statuslote' => 'required|exists:status_lote,id',
            'tiene_adeudo'  => 'sometimes|boolean',
            'coordenadas'   => 'nullable|array',
            'activo'        => 'sometimes|boolean',
        ]);

        $lote = new Lote();
        $lote->numero = $request->numero;
        $lote->manzana = $request->manzana;
        $lote->id_statuslote = $request->id_statuslote;
        $lote->id_fraccionamiento = $request->user()->id_fraccionamiento;
        $lote->tiene_adeudo = $request->tiene_adeudo ?? false;
        $lote->coordenadas = $request->coordenadas  ?? null;
        $lote->activo = $request->activo       ?? null;
        $lote->save();

        // 2. Registro de creación
        Bitacora::registrar(1, "Se registró el lote {$lote->numero} en la manzana {$lote->manzana}");

        return response()->json([
            'message' => 'Lote creado correctamente',
            'lote'    => $lote->load('statusLote'),
        ], 201);
    }

    public function show(Request $request, $id)
    {
        $lote = Lote::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['statusLote', 'usuarios', 'propietario'])
            ->first();

        if (!$lote) {
            return response()->json(['message' => 'Lote no encontrado'], 404);
        }
        $lote->propietario = $lote->propietario?->usuario;
        return response()->json($lote);
    }

    public function update(Request $request, $id)
    {
        $lote = Lote::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->first();

        if (!$lote) {
            return response()->json(['message' => 'Lote no encontrado'], 404);
        }

        $request->validate([
            'numero'        => 'sometimes|string|max:20',
            'manzana'       => 'sometimes|string|max:20',
            'id_statuslote' => 'sometimes|exists:status_lote,id',
            'tiene_adeudo'  => 'sometimes|boolean',
            'coordenadas'   => 'nullable|array',
            'activo'        => 'sometimes|boolean',
        ]);

        $lote->numero        = $request->numero        ?? $lote->numero;
        $lote->manzana       = $request->manzana       ?? $lote->manzana;
        $lote->id_statuslote = $request->id_statuslote ?? $lote->id_statuslote;
        $lote->tiene_adeudo  = $request->tiene_adeudo  ?? $lote->tiene_adeudo;
        $lote->coordenadas   = $request->coordenadas   ?? $lote->coordenadas;
        $lote->activo        = $request->activo        ?? $lote->activo;
        $lote->save();

        // 3. Registro de edición
        Bitacora::registrar(2, "Se actualizaron los datos del lote {$lote->numero} - Manzana {$lote->manzana}");

        return response()->json([
            'message' => 'Lote actualizado correctamente',
            'lote'    => $lote->load('statusLote'),
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $lote = Lote::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->first();

        if (!$lote) {
            return response()->json(['message' => 'Lote no encontrado'], 404);
        }

        $tieneResidentes = $lote->usuarios()->wherePivot('activo', true)->exists();

        if ($tieneResidentes) {
            return response()->json([
                'message' => 'No se puede eliminar un lote con residentes activos'
            ], 422);
        }

        // 4. Registro de eliminación (antes del delete)
        Bitacora::registrar(3, "Se eliminó el lote {$lote->numero} de la manzana {$lote->manzana}");

        $lote->delete();

        return response()->json(['message' => 'Lote eliminado correctamente']);
    }
}