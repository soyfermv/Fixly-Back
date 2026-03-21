<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Laravel\Sanctum\hasApiTokens;
use App\Models\Usuario;
use App\Models\Fraccionamiento;


class UsuarioController extends Controller
{

    public function index()
    {
        // Lógica para listar usuarios
    }

    public function store(Request $request)
    {

        $request->validate([
            'nombre'           => 'required|string|max:100',
            'apellido_paterno' => 'nullable|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'telefono'         => 'nullable|string|max:20',
            'email'            => 'required|email|unique:usuarios,email',
            'password'         => 'required|min:8',
            'id_rol'           => 'required|exists:roles,id',
        ]);

        $usuario = new Usuario();
        $usuario->nombre             = $request->nombre;
        $usuario->apellido_paterno   = $request->apellido_paterno;
        $usuario->apellido_materno   = $request->apellido_materno;
        $usuario->telefono           = $request->telefono;
        $usuario->email              = $request->email;
        $usuario->password           = $request->password;
        $usuario->id_fraccionamiento = $request->user()->id_fraccionamiento;
        $usuario->id_rol             = $request->id_rol;
        $usuario->activo             = true;
        $usuario->save();

        return response()->json([
            'message' => 'Usuario creado correctamente',
            'usuario' => $usuario,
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
