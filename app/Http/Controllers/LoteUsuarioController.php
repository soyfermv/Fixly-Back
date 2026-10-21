<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\LoteUsuario;
use App\Models\Lote;

class LoteUsuarioController extends Controller
{
    public function index(Request $request)
    {
        $data = LoteUsuario::whereHas('lote', function ($query) use ($request) {
                $query->where('id_fraccionamiento', $request->user()->id_fraccionamiento);
            })
            ->with(['lote', 'usuario', 'tipoResidente'])
            ->get();

        $resultado = $data->map(function ($item) {
            return [
                'id' => $item->id,
                'activo' => $item->activo,
                'lote' => $item->lote->nombre ?? null,
                'usuario' => $item->usuario->nombre ?? null,
                'email' => $item->usuario->email ?? null,
                'tipo_residente' => $item->tipoResidente->nombre ?? null,
            ];
        });

        return response()->json($resultado);
    }

    public function store(Request $request)
    {
        $request->validate([
            'id_lote' => 'required|exists:lotes,id',
            'id_usuario' => 'required|exists:usuarios,id',
            'id_tipo_residente' => 'required|exists:tipos_residente,id',
            'activo' => 'sometimes|boolean',
        ]);

        $lote = Lote::where('id', $request->id_lote)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->first();

        if (!$lote) {
            return response()->json(['message' => 'Lote no válido'], 404);
        }

        $activo = $request->activo ?? true;

        if ($request->id_tipo_residente == 1 && $activo) {
            $existe = LoteUsuario::where('id_lote', $request->id_lote)
                ->where('id_usuario', $request->id_usuario)
                ->where('id_tipo_residente', 1)
                ->where('activo', true)
                ->exists();

            if ($existe) {
                return response()->json([
                    'message' => 'Este usuario ya es propietario activo de este lote'
                ], 422);
            }

            // Desactivar propietario actual
            LoteUsuario::where('id_lote', $request->id_lote)
                ->where('id_tipo_residente', 1)
                ->where('activo', true)
                ->update(['activo' => false]);
        }

        // Crear registro
        $loteUsuario = LoteUsuario::create([
            'id_lote' => $request->id_lote,
            'id_usuario' => $request->id_usuario,
            'id_tipo_residente' => $request->id_tipo_residente,
            'activo' => $activo,
        ]);

        return response()->json([
            'message' => 'Residente asignado correctamente',
            'data' => $loteUsuario->load(['lote', 'usuario', 'tipoResidente']),
        ], 201);
    }

    public function show(Request $request, $id)
    {
        $loteUsuario = LoteUsuario::where('id', $id)
            ->whereHas('lote', function ($query) use ($request) {
                $query->where('id_fraccionamiento', $request->user()->id_fraccionamiento);
            })
            ->with(['lote', 'usuario', 'tipoResidente'])
            ->first();

        if (!$loteUsuario) {
            return response()->json(['message' => 'Registro no encontrado'], 404);
        }

        return response()->json($loteUsuario);
    }

    public function update(Request $request, $id)
    {
        $loteUsuario = LoteUsuario::whereHas('lote', fn ($query) => $query
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento))
            ->whereHas('usuario', fn ($query) => $query
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento))
            ->find($id);

        if (!$loteUsuario) {
            return response()->json(['message' => 'Registro no encontrado'], 404);
        }

        $request->validate([
            'id_tipo_residente' => 'sometimes|exists:tipos_residente,id',
            'activo' => 'sometimes|boolean',
        ]);

        $loteUsuario->id_tipo_residente = $request->id_tipo_residente ?? $loteUsuario->id_tipo_residente;
        $loteUsuario->activo = $request->activo ?? $loteUsuario->activo;
        $loteUsuario->save();

        return response()->json([
            'message' => 'Registro actualizado correctamente',
            'data' => $loteUsuario->load(['lote', 'usuario', 'tipoResidente']),
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $loteUsuario = LoteUsuario::whereHas('lote', fn ($query) => $query
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento))
            ->whereHas('usuario', fn ($query) => $query
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento))
            ->find($id);

        if (!$loteUsuario) {
            return response()->json(['message' => 'Registro no encontrado'], 404);
        }

        $loteUsuario->activo = false;
        $loteUsuario->save();

        return response()->json([
            'message' => 'Registro eliminado correctamente'
        ]);
    }
}
