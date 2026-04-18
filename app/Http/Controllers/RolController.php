<?php

namespace App\Http\Controllers;

use App\Models\Rol;
use App\Models\Bitacora; // 1. Importamos el modelo
use Illuminate\Http\Request;

class RolController extends Controller
{
    public function index()
    {
        $roles = Rol::all();
        return response()->json($roles);
    }

    public function store(Request $request)
    {
        $request->validate([
            'nombre' => 'required|string|max:255|unique:roles,nombre',
            'descripcion' => 'nullable|string|max:255',
        ]);
        
        $rol = new Rol();
        $rol->nombre = $request->nombre;
        $rol->descripcion = $request->descripcion;
        $rol->save();

        // 2. Registro de creación
        Bitacora::registrar(1, "Se creó un nuevo rol en el sistema: '{$rol->nombre}'");

        return response()->json($rol, 201);
    }

    public function show($id)
    {
        $rol = Rol::find($id);
        if (!$rol) {
            return response()->json(['message' => 'Rol no encontrado'], 404);
        }
        return response()->json($rol);
    }

    public function update(Request $request, $id)
    {
        $rol = Rol::findOrFail($id);

        $request->validate([
            'nombre' => 'required|string|max:255|unique:roles,nombre,' . $rol->id,
            'descripcion' => 'nullable|string|max:255',
        ]);

        $rol->nombre = $request->nombre;
        $rol->descripcion = $request->descripcion;
        $rol->save();

        // 3. Registro de edición
        Bitacora::registrar(2, "Se actualizaron los datos del rol: '{$rol->nombre}'");

        return response()->json($rol);
    }

    public function destroy($id)
    {
        $rol = Rol::findOrFail($id);

        // 4. Registro de eliminación (antes de borrar)
        Bitacora::registrar(3, "Se eliminó el rol del sistema: '{$rol->nombre}'");

        $rol->delete();
        return response()->json(['message' => 'Rol eliminado correctamente']);
    }
}