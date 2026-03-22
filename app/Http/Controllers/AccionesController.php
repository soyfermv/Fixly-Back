<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Accion;
use App\Models\Fraccionamiento;

class AccionesController extends Controller
{
    private function getFraccionamientoId()
    {
        return Fraccionamiento::first()->id;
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
            'id_fraccionamiento' => $this->getFraccionamientoId(),
        ]);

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

        return response()->json($accion);
    }

    public function destroy($id)
    {
        Accion::findOrFail($id)->delete();
        return response()->json(null, 204);
    }
}