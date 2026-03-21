<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Permiso;
use App\Models\Modulo;

class PermisosController extends Controller
{
    public function index()
    {
        // Lógica para listar permisos
        $permisos = Permiso::all();
        return response()->json($permisos);
        $modulos = Modulo::all();
        return response()->json($modulos);
    }

    public function store(Request $request)
    {
        // Lógica para crear un nuevo permiso
        $request->validate([
            'nombre' => 'required|string|max:255|unique:permisos,nombre',
            'clave' => 'required|string|max:255|unique:permisos,clave',
            'id_modulo' => 'required|exists:modulos,id',
        ]);
        $permiso = new Permiso();
        $permiso->nombre = $request->nombre;
        $permiso->clave = $request->clave;
        $permiso->id_modulo = $request->id_modulo;
        $permiso->activo = true;
        $permiso->save();
        return response()->json($permiso, 201);
        
    }

    public function show($id)
    {
        // Lógica para mostrar un permiso específico
    }

    public function update(Request $request, $id)
    {
        // Lógica para actualizar un permiso existente
        $permiso = Permiso::findOrFail($id);
        $request->validate([
            'nombre' => 'required|string|max:255|unique:permisos,nombre,' . $permiso->id,
            'clave' => 'required|string|max:255|unique:permisos,clave,' . $permiso->id,
            'id_modulo' => 'required|exists:modulos,id',
        ]);
        $permiso->nombre = $request->nombre;
        $permiso->clave = $request->clave;
        $permiso->id_modulo = $request->id_modulo;
        $permiso->save();
        return response()->json($permiso);
    }

    public function destroy($id)
    {
        // Lógica para eliminar un permiso
        $permiso = Permiso::findOrFail($id);
        $permiso->delete();
        return response()->json(null, 204);
    }
}
