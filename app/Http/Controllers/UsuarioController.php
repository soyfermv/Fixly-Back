<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Laravel\Sanctum\hasApiTokens;
use App\Models\Usuario;
use App\Models\Fraccionamiento;

class UsuarioController extends Controller
{
    use hasApiTokens;

    public function index()
    {
        // Lógica para listar usuarios
    }

    public function store(Request $request)
    {

        //crear el fraccionamiento
        $fraccionamiento = new Fraccionamiento();
        $fraccionamiento->nombre = $request->nombre_fraccionamiento;
        $fraccionamiento->save();
        // Lógica para crear un nuevo usuario
        $usuario = new Usuario();
        $usuario->nombre = $request->nombre;
        $usuario->apellido_paterno = $request->apellido_paterno;
        $usuario->apellido_materno = $request->apellido_materno; 
        $usuario->telefono = $request->telefono; 
        $usuario->email = $request->email; 
        $usuario->id_fraccionamiento = $fraccionamiento->id; // Asegúrate de que el fraccionamiento se asigne correctamente
        $usuario->id_rol = 1; // Asegúrate de que el rol se asigne correctamente
        $usuario->activo = true; // Por defecto, el usuario se crea como activo
        $usuario->password = $request->password; // Laravel lo hashea automáticamente por el cast 'hashed' en el modelo

        $usuario->save(); 

        return response()->json([
            'message' => 'Usuario creado correctamente',
            'usuario' => $usuario
        ], 201);
    }

    public function show($id)
    {
        // Lógica para mostrar un usuario específico
    }

    public function update(Request $request, $id)
    {
        // Lógica para actualizar un usuario existente
    }

    public function destroy($id)
    {
        // Lógica para eliminar un usuario
    }
}
