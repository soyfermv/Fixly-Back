<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\EstatusLote;

class EstatusLoteController extends Controller
{
    public function index()
    {
        $estatus = EstatusLote::all();
        return response()->json($estatus);
    }

    public function store(Request $request)
    {
        $request->validate([
            'nombre' => 'required|string|max:255|unique:status_lote,nombre',
        ]);

        $estatus = new EstatusLote();
        $estatus->nombre = $request->nombre;
        $estatus->save();

        return response()->json($estatus, 201);
    }

    public function show($id)
    {
        $estatus = EstatusLote::findOrFail($id);
        return response()->json($estatus);
    }

    public function update(Request $request, $id)
    {
        $estatus = EstatusLote::findOrFail($id);

        $request->validate([
            'nombre' => 'required|string|max:255|unique:status_lote,nombre,' . $estatus->id,
        ]);

        $estatus->nombre = $request->nombre;
        $estatus->save();

        return response()->json($estatus);
    }

    public function destroy($id)
    {
        $estatus = EstatusLote::findOrFail($id);
        $estatus->delete();

        return response()->json(null, 204);
    }
}