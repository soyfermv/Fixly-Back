<?php

namespace App\Http\Controllers;

use App\Http\Resources\UsuarioReparacionesResource;
use App\Models\Usuario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class UsuarioReparacionesController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validator = Validator::make($request->query(), [
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,100'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Parámetros de paginación inválidos',
                'errors' => $validator->errors(),
            ], 422);
        }

        $params = $validator->validated();
        $usuarios = Usuario::query()
            ->select(['id', 'nombre', 'apellido_paterno', 'apellido_materno', 'id_rol', 'id_fraccionamiento'])
            ->where('activo', true)
            ->whereHas('fraccionamiento', fn ($query) => $query->where('activo', true))
            ->whereHas('rol')
            ->with(['rol:id,nombre', 'fraccionamiento:id,nombre'])
            ->orderBy('id')
            ->paginate((int) ($params['per_page'] ?? 50), ['*'], 'page', (int) ($params['page'] ?? 1));

        return response()->json([
            'data' => UsuarioReparacionesResource::collection($usuarios->getCollection())->resolve($request),
            'meta' => [
                'current_page' => $usuarios->currentPage(),
                'last_page' => $usuarios->lastPage(),
                'per_page' => $usuarios->perPage(),
                'total' => $usuarios->total(),
            ],
        ]);
    }
}
