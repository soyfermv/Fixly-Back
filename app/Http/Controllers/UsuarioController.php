<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Usuario;
use App\Models\Bitacora; // 1. Importamos el modelo de Bitácora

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
            'foto_perfil'      => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $usuario = new Usuario();
        $usuario->nombre             = $request->nombre;
        $usuario->apellido_paterno   = $request->apellido_paterno;
        $usuario->apellido_materno   = $request->apellido_materno;
        $usuario->telefono           = $request->telefono;
        $usuario->email              = $request->email;
        $usuario->password           = bcrypt($request->password);
        $usuario->id_fraccionamiento = $request->user()->id_fraccionamiento;
        $usuario->id_rol             = $request->id_rol;
        $usuario->activo             = true;
        if ($request->hasFile('foto_perfil')) {
            $usuario->foto_perfil = app(\App\Services\CloudinaryService::class)->subir($request->file('foto_perfil'), 'usuarios');
        }
        $usuario->save();

        // 2. Registro de creación en bitácora
        Bitacora::registrar(1, "Se registró un nuevo usuario: {$usuario->nombre} {$usuario->apellido_paterno}");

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
            'foto_perfil'      => 'nullable|image|mimes:jpg,jpeg,png,webp|max:2048',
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

        if ($request->hasFile('foto_perfil')) {
            $usuario->foto_perfil = app(\App\Services\CloudinaryService::class)->subir($request->file('foto_perfil'), 'usuarios');
        }

        $usuario->save();

        // 3. Registro de edición en bitácora
        Bitacora::registrar(2, "Se actualizaron los datos del usuario: {$usuario->nombre} {$usuario->apellido_paterno}");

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

        $usuario->asegurarEliminable();
        // 4. Registro de eliminación en bitácora (antes del delete)
        Bitacora::registrar(3, "Se eliminó al usuario: {$usuario->nombre} {$usuario->apellido_paterno}");

        $usuario->delete();

        return response()->json(['message' => 'Usuario eliminado correctamente']);
    }
}
