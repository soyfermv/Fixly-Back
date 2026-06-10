<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use App\Models\Bitacora;

class PerfilController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();

        return response()->json([
            'id'               => $user->id,
            'nombre'           => $user->nombre,
            'apellido_paterno' => $user->apellido_paterno,
            'apellido_materno' => $user->apellido_materno,
            'email'            => $user->email,
            'telefono'         => $user->telefono,
            'foto_perfil'      => $user->foto_perfil ? asset('storage/' . $user->foto_perfil) : null,
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();

        $request->validate([
            'nombre'           => 'sometimes|string|max:100',
            'apellido_paterno' => 'nullable|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'telefono'         => 'nullable|string|max:20',
            'email'            => 'sometimes|email|unique:usuarios,email,' . $user->id,
            'password'         => 'sometimes|min:8',
            'foto_perfil'      => 'nullable|image|max:2048',
        ]);

        $user->nombre           = $request->nombre           ?? $user->nombre;
        $user->apellido_paterno = $request->apellido_paterno ?? $user->apellido_paterno;
        $user->apellido_materno = $request->apellido_materno ?? $user->apellido_materno;
        $user->telefono         = $request->telefono         ?? $user->telefono;
        $user->email            = $request->email            ?? $user->email;

        if ($request->filled('password')) {
            $user->password = bcrypt($request->password);
        }

        if ($request->hasFile('foto_perfil')) {
            if ($user->foto_perfil) {
                Storage::disk('public')->delete($user->foto_perfil);
            }
            $user->foto_perfil = $request->file('foto_perfil')->store('residentes', 'public');
        }

        $user->save();

        Bitacora::registrar(2, "El residente actualizó su perfil");

        return response()->json([
            'message' => 'Perfil actualizado correctamente',
            'usuario' => [
                'id'               => $user->id,
                'nombre'           => $user->nombre,
                'apellido_paterno' => $user->apellido_paterno,
                'apellido_materno' => $user->apellido_materno,
                'email'            => $user->email,
                'telefono'         => $user->telefono,
                'foto_perfil'      => $user->foto_perfil ? asset('storage/' . $user->foto_perfil) : null,
            ]
        ]);
    }
}