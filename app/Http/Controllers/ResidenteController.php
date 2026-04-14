<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Usuario;
use App\Models\Bitacora; // 1. Importamos el modelo
use Illuminate\Support\Facades\DB;

class ResidenteController extends Controller
{
    public function index(Request $request)
    {
        $residentes = Usuario::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->where('id_rol', 2)
            ->with('rol')
            ->get()
            ->map(function ($u) {
                return [
                    'id' => $u->id,
                    'nombre' => trim($u->nombre . ' ' . $u->apellido_paterno . ' ' . $u->apellido_materno),
                    'email' => $u->email,
                    'telefono' => $u->telefono,
                    'tipousuario' => $u->rol->nombre ?? 'Residente',
                    'fraccionamiento' => $u->fraccionamiento->nombre,
                    'lote' => '-',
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
        ]);

        $usuario = new Usuario();
        $usuario->nombre = $request->nombre;
        $usuario->apellido_paterno = $request->apellido_paterno;
        $usuario->apellido_materno = $request->apellido_materno;
        $usuario->telefono = $request->telefono;
        $usuario->email = $request->email;
        $usuario->password = bcrypt($request->password);
        $usuario->id_fraccionamiento = $request->user()->id_fraccionamiento;
        $usuario->id_rol = 2; // Forzado a Residente
        $usuario->activo = true;
        $usuario->save();

        // 2. Registro de creación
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

        $usuario->save();

        // 3. Registro de edición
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

        // 4. Registro de eliminación (antes del delete)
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