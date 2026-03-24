<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Usuario;

class UsuarioController extends Controller
{
    public function index(Request $request)
    {
        $usuarios = Usuario::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with('rol')
            ->get();

        return response()->json($usuarios);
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
        $usuario->password           = bcrypt($request->password); // 👈 encriptar
        $usuario->id_fraccionamiento = $request->user()->id_fraccionamiento;
        $usuario->id_rol             = $request->id_rol;
        $usuario->activo             = true;
        $usuario->save();

        return response()->json([
            'message' => 'Usuario creado correctamente',
            'usuario' => $usuario,
        ], 201);
    }

    public function show(Request $request, $id)
    {
        $usuario = Usuario::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with('rol')
            ->first();

        if (!$usuario) {
            return response()->json(['message' => 'Usuario no encontrado'], 404);
        }

        return response()->json($usuario);
    }

    public function update(Request $request, $id)
    {
        $usuario = Usuario::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->first();

        if (!$usuario) {
            return response()->json(['message' => 'Usuario no encontrado'], 404);
        }

        $request->validate([
            'nombre'           => 'sometimes|string|max:100',
            'apellido_paterno' => 'nullable|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'telefono'         => 'nullable|string|max:20',
            'email'            => 'sometimes|email|unique:usuarios,email,' . $id,
            'password'         => 'sometimes',
            'id_rol'           => 'sometimes|exists:roles,id',
            'activo'           => 'sometimes|boolean',
        ]);

        $usuario->nombre           = $request->nombre           ?? $usuario->nombre;
        $usuario->apellido_paterno = $request->apellido_paterno ?? $usuario->apellido_paterno;
        $usuario->apellido_materno = $request->apellido_materno ?? $usuario->apellido_materno;
        $usuario->telefono         = $request->telefono         ?? $usuario->telefono;
        $usuario->email            = $request->email            ?? $usuario->email;
        $usuario->id_rol           = $request->id_rol           ?? $usuario->id_rol;
        $usuario->activo           = $request->activo           ?? $usuario->activo;

        if ($request->filled('password')) {
            $usuario->password = bcrypt($request->password);
        }

        $usuario->save();

        return response()->json([
            'message' => 'Usuario actualizado correctamente',
            'usuario' => $usuario,
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $usuario = Usuario::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->first();

        if (!$usuario) {
            return response()->json(['message' => 'Usuario no encontrado'], 404);
        }

        // Evitar que el usuario se elimine a sí mismo
        if ($usuario->id === $request->user()->id) {
            return response()->json(['message' => 'No puedes eliminarte a ti mismo'], 403);
        }

        $usuario->delete();

        return response()->json(['message' => 'Usuario eliminado correctamente']);
    }
}