<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Accion;
use App\Models\Bitacora; // 1. Importamos el modelo de Bitácora
use App\Models\Fraccionamiento;

class AccionesController extends Controller
{
    // Ajustado para ser dinámico como los demás
    private function getFraccionamientoId(Request $request)
    {
        return $request->user()->id_fraccionamiento;
    }

    public function index()
    {
        return response()->json(Accion::all());
    }

    public function store(Request $request)
    {
        $request->validate([
            'nombre' => 'required|string|max:255|unique:acciones,nombre',
        ]);

        $accion = Accion::create([
            'nombre'             => $request->nombre,
            'id_fraccionamiento' => $this->getFraccionamientoId($request),
        ]);

        // 2. Registro de creación
        Bitacora::registrar(1, "Se definió una nueva acción en el sistema: '{$accion->nombre}'");

        return response()->json($accion, 201);
    }

    public function show($id)
    {
        return response()->json(Accion::findOrFail($id));
    }

    public function update(Request $request, $id)
    {
        $accion = Accion::findOrFail($id);

        $request->validate([
            'nombre' => 'required|string|max:255|unique:acciones,nombre,' . $accion->id,
        ]);

        $accion->nombre = $request->nombre;
        $accion->save();

        // 3. Registro de edición
        Bitacora::registrar(2, "Se actualizó el nombre de la acción: '{$accion->nombre}'");

        return response()->json($accion);
    }

    public function destroy(Request $request, $id)
    {
        $accion = Accion::findOrFail($id);

        // 4. Registro de eliminación (antes de borrar)
        Bitacora::registrar(3, "Se eliminó la acción del sistema: '{$accion->nombre}'");

        $accion->delete();

        return response()->json(['message' => 'Acción eliminada correctamente'], 200);
    }
}