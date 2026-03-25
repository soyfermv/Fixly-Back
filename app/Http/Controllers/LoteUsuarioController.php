<?php

namespace App\Http\Controllers;

use App\Models\LoteUsuario;
use Illuminate\Http\Request;

class LoteUsuarioController extends Controller
{
    public function index()
    {
        $data = LoteUsuario::with(['lote', 'usuario', 'tipoResidente'])->get();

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

    public function show($id)
    {
        $loteUsuario = LoteUsuario::with([
            'lote:id,nombre',
            'usuario:id,nombre,email',
            'tipoResidente:id,nombre'
        ])->find($id);

        if (!$loteUsuario) {
            return response()->json(['message' => 'Registro no encontrado'], 404);
        }

        return response()->json($loteUsuario);
    }

    public function store(Request $request)
    {
        $request->validate([
            'id_lote' => 'required|exists:lotes,id',
            'id_usuario' => 'required|exists:usuarios,id',
            'id_tipo_residente' => 'required|exists:tipos_residente,id',
            'activo' => 'required|boolean',
        ]);

        $loteUsuario = LoteUsuario::create($request->all());

        return response()->json([
            'message' => 'Registro creado correctamente',
            'data' => $loteUsuario
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $loteUsuario = LoteUsuario::find($id);

        if (!$loteUsuario) {
            return response()->json(['message' => 'Registro no encontrado'], 404);
        }

        $request->validate([
            'id_lote' => 'required|exists:lotes,id',
            'id_usuario' => 'required|exists:usuarios,id',
            'id_tipo_residente' => 'required|exists:tipos_residente,id',
            'activo' => 'required|boolean',
        ]);

        $loteUsuario->update($request->all());

        return response()->json([
            'message' => 'Registro actualizado correctamente',
            'data' => $loteUsuario
        ]);
    }

    public function destroy($id)
    {
        $loteUsuario = LoteUsuario::find($id);

        if (!$loteUsuario) {
            return response()->json(['message' => 'Registro no encontrado'], 404);
        }

        $loteUsuario->delete();

        return response()->json([
            'message' => 'Registro eliminado correctamente'
        ]);
    }
}
