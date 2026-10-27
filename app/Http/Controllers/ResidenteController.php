<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Usuario;
use App\Models\Bitacora;
use Illuminate\Support\Facades\DB;

class ResidenteController extends Controller
{
    public function index(Request $request)
    {
        $residentes = Usuario::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->where('id_rol', 2)
            ->with(['rol', 'fraccionamiento', 'lotes' => fn ($q) => $q
                ->where('lotes.id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->where('lotes.activo', true)->wherePivot('activo', true)
                ->orderByDesc('lotes_usuarios.id')])
            ->get()
            ->map(function ($u) {
                return [
                    'id' => $u->id,
                    'activo' => $u->activo,
                    'nombre' => trim($u->nombre . ' ' . $u->apellido_paterno . ' ' . $u->apellido_materno),
                    'email' => $u->email,
                    'telefono' => $u->telefono,
                    'tipousuario' => $u->rol->nombre ?? 'Residente',
                    'fraccionamiento' => $u->fraccionamiento->nombre,
                    'lote' => $u->lotes->map(fn ($lote) => trim('Mza '.$lote->manzana.' — Lote '.$lote->numero))
                        ->unique()->implode(', ') ?: 'Sin lote asignado',
                    'foto_perfil' => $u->foto_perfil,
                ];
            })
            ->values();

        return response()->json($residentes);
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
            'foto_perfil'      => 'nullable|image|max:2048',
        ]);

        $usuario = new Usuario();
        $usuario->nombre = $request->nombre;
        $usuario->apellido_paterno = $request->apellido_paterno;
        $usuario->apellido_materno = $request->apellido_materno;
        $usuario->telefono = $request->telefono;
        $usuario->email = $request->email;
        $usuario->password = bcrypt($request->password);
        $usuario->id_fraccionamiento = $request->user()->id_fraccionamiento;
        $usuario->id_rol = 2;
        $usuario->activo = true;

        if ($request->hasFile('foto_perfil')) {
            $cloudinary = new \App\Services\CloudinaryService();
            $usuario->foto_perfil = $cloudinary->subir($request->file('foto_perfil'), 'residentes');
        }

        $usuario->save();
        $usuario->markEmailAsVerified();

        $nombreCompleto = trim("{$usuario->nombre} {$usuario->apellido_paterno} {$usuario->apellido_materno}");
        Bitacora::registrar(1, "Se registró un nuevo residente: {$nombreCompleto}");

        return response()->json([
            'message' => 'Residente creado correctamente',
            'usuario' => $usuario,
        ], 201);
    }

    public function show($id, Request $request)
    {
        $usuario = Usuario::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->where('id_rol', 2)
            ->with('rol')
            ->first();

        if (!$usuario) {
            return response()->json(['message' => 'Residente no encontrado'], 404);
        }

        return response()->json($usuario);
    }

    public function update(Request $request, $id)
    {
        $usuario = Usuario::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->where('id_rol', 2)
            ->first();

        if (!$usuario) {
            return response()->json(['message' => 'Residente no encontrado'], 404);
        }

        $request->validate([
            'nombre'           => 'sometimes|string|max:100',
            'apellido_paterno' => 'nullable|string|max:100',
            'apellido_materno' => 'nullable|string|max:100',
            'telefono'         => 'nullable|string|max:20',
            'email'            => 'sometimes|email|unique:usuarios,email,' . $id,
            'password'         => 'sometimes|min:8',
            'activo'           => 'sometimes|boolean',
            'foto_perfil'      => 'nullable|image|max:2048',
        ]);

        $usuario->nombre = $request->nombre ?? $usuario->nombre;
        $usuario->apellido_paterno = $request->apellido_paterno ?? $usuario->apellido_paterno;
        $usuario->apellido_materno = $request->apellido_materno ?? $usuario->apellido_materno;
        $usuario->telefono = $request->telefono ?? $usuario->telefono;
        $usuario->email = $request->email ?? $usuario->email;
        $usuario->activo = $request->activo ?? $usuario->activo;

        if ($request->filled('password')) {
            $usuario->password = bcrypt($request->password);
        }

        if ($request->hasFile('foto_perfil')) {
            $cloudinary = new \App\Services\CloudinaryService();
            if ($usuario->foto_perfil) {
                $cloudinary->eliminar($usuario->foto_perfil);
            }
            $usuario->foto_perfil = $cloudinary->subir($request->file('foto_perfil'), 'residentes');
        }

        $usuario->save();

        $nombreCompleto = trim("{$usuario->nombre} {$usuario->apellido_paterno} {$usuario->apellido_materno}");
        Bitacora::registrar(2, "Se actualizaron los datos del residente: {$nombreCompleto}");

        return response()->json([
            'message' => 'Residente actualizado correctamente',
            'usuario' => $usuario,
        ]);
    }

    public function destroy($id, Request $request)
    {
        $usuario = Usuario::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->where('id_rol', 2)
            ->first();

        if (!$usuario) {
            return response()->json(['message' => 'Residente no encontrado'], 404);
        }

        if ($usuario->id === $request->user()->id) {
            return response()->json(['message' => 'No puedes eliminarte a ti mismo'], 403);
        }

        $usuario->asegurarEliminable();
        if ($usuario->foto_perfil) {
            $cloudinary = new \App\Services\CloudinaryService();
            $cloudinary->eliminar($usuario->foto_perfil);
        }

        $nombreCompleto = trim("{$usuario->nombre} {$usuario->apellido_paterno} {$usuario->apellido_materno}");
        Bitacora::registrar(3, "Se eliminó al residente: {$nombreCompleto}");

        $usuario->delete();

        return response()->json(['message' => 'Residente eliminado correctamente']);
    }

    public function tipo_residente(Request $request)
    {
        $tipos = DB::table('tipos_residente')
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->get();

        return response()->json($tipos);
    }
}
