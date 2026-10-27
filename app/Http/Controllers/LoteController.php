<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Lote;
use App\Models\Bitacora;
use Illuminate\Support\Facades\DB;

class LoteController extends Controller
{
    public function index(Request $request)
    {
        \Illuminate\Support\Facades\Gate::authorize('consultar-finanzas');
        $lotes = Lote::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->when((int) $request->user()->id_rol === 2, fn ($q) => $q->whereHas('usuarios', fn ($u) => $u->whereKey($request->user()->id)->where('lotes_usuarios.activo', true)))
            ->with(['statusLote', 'propietario.usuario', 'propietario.tipoResidente', 'usuarios' => fn ($q) => $q
                ->join('tipos_residente', 'tipos_residente.id', '=', 'lotes_usuarios.id_tipo_residente')
                ->addSelect('usuarios.*', 'tipos_residente.nombre as tipo_residente')
                ->withPivot('id')
                ->orderByDesc('lotes_usuarios.id')
                ->where('usuarios.id_fraccionamiento', $request->user()->id_fraccionamiento)->where('usuarios.id_rol', 2)->where('usuarios.activo', true)->where('lotes_usuarios.activo', true)])
            ->withCount([
                'reportes as reportes_activos' => function ($query) use ($request) {
                    $query->visiblesPara($request->user())->where('activo', 1)
                        ->whereIn('estatus', ['abierto', 'en_proceso']);
                }
            ])
            ->get()
            ->map(function ($lote) use ($request) {
                // Obtener datos del propietario desde la relación
                $loteUsuario = $lote->propietario; // Esto es un LoteUsuario o null
                $lote->unsetRelation('propietario');
                
                if ($loteUsuario && $loteUsuario->usuario) {
                    // Crear un objeto combinado con datos del usuario, pivote y tipo
                    $usuario = $loteUsuario->usuario;
                    $lote->propietario = (object) [
                        'id'             => $loteUsuario->id,
                        'id_usuario'     => $usuario->id,
                        'nombre'         => trim($usuario->nombre . ' ' . $usuario->apellido_paterno . ' ' . ($usuario->apellido_materno ?? '')),
                        'email'          => $usuario->email,
                        'telefono'       => $usuario->telefono,
                        'tipo'           => $loteUsuario->tipoResidente->nombre,
                    ];
                } else {
                    $lote->propietario = null;
                }
                
                // ─── PARSEAR COORDENADAS ─────────────────────
                if ($lote->coordenadas && is_string($lote->coordenadas)) {
                    $lote->coordenadas = json_decode($lote->coordenadas);
                }
                // Nota: si tu modelo ya tiene cast 'array', las coordenadas ya serán un array,
                // pero la verificación no hace daño
                
                $saldos = app(\App\Services\CargoService::class)->calcularAdeudo($lote, (int) $request->user()->id_rol === 2 ? $request->user()->id : null);
                foreach ($saldos as $campo => $valor) $lote->$campo = $valor;
                $cuotaMensual = (float) ($lote->conceptos->firstWhere('periodicidad', 'mensual')?->monto_base ?? 0);
                $lote->meses_adeudo = $cuotaMensual > 0 ? (int) ceil($saldos['saldo_pendiente'] / $cuotaMensual) : 0;
                $lote->residentes_asignados = $lote->usuarios->map(fn ($u) => [
                    'id' => $u->id,
                    'id_asignacion' => $u->pivot->id,
                    'id_tipo_residente' => $u->pivot->id_tipo_residente,
                    'nombre' => trim($u->nombre . ' ' . $u->apellido_paterno . ' ' . ($u->apellido_materno ?? '')),
                    'tipo' => $u->tipo_residente,
                ])->values();
                $lote->unsetRelation('usuarios');
                if ((int) $request->user()->id_rol === 2) {
                    $lote->residentes_asignados = $lote->residentes_asignados->where('id', $request->user()->id)->values();
                    if ($loteUsuario && (int) $loteUsuario->id_usuario !== (int) $request->user()->id) $lote->propietario = null;
                }

                $lote->status_lote = $lote->getRelation('statusLote');
                $actual = $lote->residentes_asignados->first();
                $lote->residente_actual = $actual ? [
                    'id' => $actual['id_asignacion'],
                    'id_usuario' => $actual['id'],
                    'id_tipo_residente' => $actual['id_tipo_residente'],
                    'nombre' => $actual['nombre'],
                    'tipo' => $actual['tipo'],
                ] : null;
                
                return $lote;
            });
            
        return response()->json($lotes);
    }

    public function store(Request $request)
    {
        $request->validate([
            'numero'        => 'required|string|max:20',
            'manzana'       => 'required|string|max:20',
            'id_statuslote' => 'required|exists:status_lote,id',
            'tiene_adeudo'  => 'sometimes|boolean',
            'coordenadas'   => 'nullable',
            'activo'        => 'sometimes|boolean',
        ]);

        if ($request->has('coordenadas') && $request->coordenadas) {
            $coords = is_string($request->coordenadas) 
            ? json_decode($request->coordenadas, true) 
            : $request->coordenadas;
        
        // Aceptar formato {x, y} (plano) o GeoJSON
        $esPlano = isset($coords['x']) && isset($coords['y']);
        $esGeoJSON = $this->isValidGeoJSON($coords);
        
        if (!$esPlano && !$esGeoJSON) {
            return response()->json([
                'message' => 'El formato de coordenadas es inválido'
            ], 422);
        }
    }

        $lote = new Lote();
        $lote->numero = $request->numero;
        $lote->manzana = $request->manzana;
        $lote->id_statuslote = $request->id_statuslote;
        $lote->id_fraccionamiento = $request->user()->id_fraccionamiento;
        $lote->tiene_adeudo = $request->tiene_adeudo ?? false;
        // Guardar coordenadas como JSON string
        $lote->coordenadas = $request->coordenadas ? json_encode($request->coordenadas) : null;
        $lote->activo = $request->activo ?? true;
        $lote->save();

        // Registro de creación
        Bitacora::registrar(1, "Se registró el lote {$lote->numero} en la manzana {$lote->manzana}");

        return response()->json([
            'message' => 'Lote creado correctamente',
            'lote'    => $lote->load('statusLote'),
        ], 201);
    }

    public function show(Request $request, $id)
    {
        \Illuminate\Support\Facades\Gate::authorize('consultar-finanzas');
            $lote = Lote::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->when((int) $request->user()->id_rol === 2, fn ($q) => $q->whereHas('usuarios', fn ($u) => $u->whereKey($request->user()->id)->where('lotes_usuarios.activo', true)))
            ->with(['statusLote', 'usuarios', 'propietario.usuario', 'propietario.tipoResidente'])
            ->withCount([
                'reportes as reportes_activos' => function ($query) {
                    $query->where('activo', 1)
                        ->whereIn('estatus', ['abierto', 'en_proceso']);
                }
            ])
            ->first();

        if (!$lote) {
            return response()->json(['message' => 'Lote no encontrado'], 404);
        }
        
        // ─── MISMA TRANSFORMACIÓN DEL PROPIETARIO ─────
        $loteUsuario = $lote->propietario;
                $lote->unsetRelation('propietario');
        if ($loteUsuario && $loteUsuario->usuario) {
            $usuario = $loteUsuario->usuario;
            $lote->propietario = (object) [
                'id'             => $loteUsuario->id,
                'nombre'         => trim($usuario->nombre . ' ' . $usuario->apellido_paterno . ' ' . ($usuario->apellido_materno ?? '')),
                'email'          => $usuario->email,
                'telefono'       => $usuario->telefono,
                'tipo'           => $loteUsuario->tipoResidente->nombre ?? 'Propietario',
                'fecha_ingreso'  => $loteUsuario->created_at,
                'id_usuario'     => $usuario->id,
            ];
        } else {
            $lote->propietario = null;
        }
        
        // Parsear coordenadas si es string
        if ($lote->coordenadas && is_string($lote->coordenadas)) {
            $lote->coordenadas = json_decode($lote->coordenadas);
        }
        
        $usuarioId = (int) $request->user()->id_rol === 2 ? $request->user()->id : null;
        $saldos = app(\App\Services\CargoService::class)->calcularAdeudo($lote, $usuarioId);
        foreach ($saldos as $campo => $valor) $lote->$campo = $valor;
        $cuotaMensual = (float) ($lote->conceptos->firstWhere('periodicidad', 'mensual')?->monto_base ?? 0);
        $lote->meses_adeudo = $cuotaMensual > 0 ? (int) ceil($saldos['saldo_pendiente'] / $cuotaMensual) : 0;
        $lote->reportes_lista = $lote->reportes()->visiblesPara($request->user())->where('activo', true)
            ->whereIn('estatus', ['abierto', 'en_proceso'])->get(['id', 'titulo', 'estatus', 'fecha_reporte']);
        $lote->cargos_pendientes = $lote->cargos()->where('activo', true)->whereIn('estatus', ['pendiente', 'vencido'])
            ->when($usuarioId !== null, fn ($q) => $q->where('id_usuario', $usuarioId))->with('conceptoPago')->get()
            ->map(fn ($cargo) => ['id' => $cargo->id, 'concepto' => $cargo->conceptoPago?->nombre ?? 'Comisión por reporte',
                'monto' => $cargo->total_a_pagar, 'fecha_cargo' => $cargo->fecha_emision]);
        if ($usuarioId !== null) {
            $lote->setRelation('usuarios', $lote->usuarios->where('id', $usuarioId)->values());
            if ($loteUsuario && (int) $loteUsuario->id_usuario !== $usuarioId) $lote->propietario = null;
        }

        return response()->json($lote);
    }

    public function update(Request $request, $id)
    {
        $lote = Lote::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->first();

        if (!$lote) {
            return response()->json(['message' => 'Lote no encontrado'], 404);
        }

        $request->validate([
            'numero'        => 'sometimes|string|max:20',
            'manzana'       => 'sometimes|string|max:20',
            'id_statuslote' => 'sometimes|exists:status_lote,id',
            'tiene_adeudo'  => 'sometimes|boolean',
            'coordenadas'   => 'nullable',
            'activo'        => 'sometimes|boolean',
        ]);

            if ($request->has('coordenadas') && $request->coordenadas) {
        $coords = is_string($request->coordenadas) 
            ? json_decode($request->coordenadas, true) 
            : $request->coordenadas;
        
        // Aceptar formato {x, y} (plano) o GeoJSON
        $esPlano = isset($coords['x']) && isset($coords['y']);
        $esGeoJSON = $this->isValidGeoJSON($coords);
        
        if (!$esPlano && !$esGeoJSON) {
            return response()->json([
                'message' => 'El formato de coordenadas es inválido'
            ], 422);
        }
    }

        $lote->numero        = $request->numero        ?? $lote->numero;
        $lote->manzana       = $request->manzana       ?? $lote->manzana;
        $lote->id_statuslote = $request->id_statuslote ?? $lote->id_statuslote;
        $lote->tiene_adeudo  = $request->tiene_adeudo  ?? $lote->tiene_adeudo;
        // Actualizar coordenadas como JSON string
        if ($request->has('coordenadas')) {
            $lote->coordenadas = $request->coordenadas ? json_encode($request->coordenadas) : null;
        }
        $lote->activo        = $request->activo        ?? $lote->activo;
        $lote->save();

        // Registro de edición
        Bitacora::registrar(2, "Se actualizaron los datos del lote {$lote->numero} - Manzana {$lote->manzana}");

        return response()->json([
            'message' => 'Lote actualizado correctamente',
            'lote'    => $lote->load('statusLote'),
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $lote = Lote::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->first();

        if (!$lote) {
            return response()->json(['message' => 'Lote no encontrado'], 404);
        }

        $tieneResidentes = $lote->usuarios()->wherePivot('activo', true)->exists();

        if ($tieneResidentes) {
            return response()->json([
                'message' => 'No se puede eliminar un lote con residentes activos'
            ], 422);
        }

        $lote->asegurarEliminable();
        // 4. Registro de eliminación (antes del delete)
        Bitacora::registrar(3, "Se eliminó el lote {$lote->numero} de la manzana {$lote->manzana}");

        $lote->delete();

        return response()->json(['message' => 'Lote eliminado correctamente']);
    }

    /**
     * Validar estructura GeoJSON básica
     */
    private function isValidGeoJSON($geojson)
    {
        // Si viene como string, intentar decodificar
        if (is_string($geojson)) {
            $geojson = json_decode($geojson, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                return false;
            }
        }

        if (!is_array($geojson)) {
            return false;
        }

        // Validar que tenga type y coordinates
        if (!isset($geojson['type']) || !isset($geojson['coordinates'])) {
            return false;
        }

        // Validar tipos permitidos (principalmente Polygon para lotes)
        $validTypes = ['Point', 'LineString', 'Polygon', 'MultiPoint', 'MultiLineString', 'MultiPolygon'];
        if (!in_array($geojson['type'], $validTypes)) {
            return false;
        }

        // Validar que coordinates sea un array
        if (!is_array($geojson['coordinates'])) {
            return false;
        }

        return true;
    }
}
