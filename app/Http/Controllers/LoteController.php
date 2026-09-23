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
        $lotes = Lote::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with(['statusLote', 'propietario.usuario', 'propietario.tipoResidente'])
            ->withCount([
                'reportes as reportes_activos' => function ($query) {
                    $query->where('activo', 1)
                        ->whereIn('estatus', ['abierto', 'en_proceso']);
                }
            ])
            ->get()
            ->map(function ($lote) {
                // Obtener datos del propietario desde la relación
                $loteUsuario = $lote->propietario; // Esto es un LoteUsuario o null
                
                if ($loteUsuario && $loteUsuario->usuario) {
                    // Crear un objeto combinado con datos del usuario, pivote y tipo
                    $usuario = $loteUsuario->usuario;
                    $lote->propietario = (object) [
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
                
                // ─── CALCULAR ADEUDOS ───────────────────────
                $totalCargos = $lote->cargos()
                    ->where('activo', 1)
                    ->sum('monto');
                
                $totalPagos = DB::table('pagos')
                    ->join('cargos', 'pagos.id_cargo', '=', 'cargos.id')
                    ->where('cargos.id_lote', $lote->id)
                    ->where('pagos.activo', true)
                    ->whereIn('pagos.estatus', ['pagado', 'pendiente', 'vencido'])
                    ->sum('pagos.monto');
                
                $saldoPendiente = $totalCargos - $totalPagos;
                $lote->total_cargos = $totalCargos;
                $lote->total_pagos = $totalPagos;
                $cuotaMensual = $lote->conceptos->first()->monto_base ?? 500;
                $lote->meses_adeudo = $saldoPendiente > 0 ? ceil($saldoPendiente / $cuotaMensual) : 0;
                $lote->tiene_adeudo = $saldoPendiente > 0;

                $lote->status_lote = $lote->getRelation('statusLote');
                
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
            $lote = Lote::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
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
        if ($loteUsuario && $loteUsuario->usuario) {
            $usuario = $loteUsuario->usuario;
            $lote->propietario = (object) [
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
        
        // CALCULAR ADEUDOS (filtro de pagos solo por activo = 1)
        $totalCargos = $lote->cargos()
            ->where('activo', 1)
            ->sum('monto');
        
        $totalPagos = DB::table('pagos')
            ->join('cargos', 'pagos.id_cargo', '=', 'cargos.id')
            ->where('cargos.id_lote', $lote->id)
            ->where('pagos.activo', 1)
            ->sum('pagos.monto');
        
        $saldoPendiente = $totalCargos - $totalPagos;
        
        $lote->total_cargos = $totalCargos;
        $lote->total_pagos = $totalPagos;
        $lote->saldo_pendiente = $saldoPendiente;
        $lote->tiene_adeudo = $saldoPendiente > 0;
        
        // Meses de adeudo (cuota fija $500, puedes ajustarlo)
        $cuotaMensual = $lote->conceptos->first()->monto_base;
        $lote->meses_adeudo = $saldoPendiente > 0 ? ceil($saldoPendiente / $cuotaMensual) : 0;
        
        // Listados adicionales para el modal
        $lote->reportes_lista = $lote->reportes()
            ->where('activo', 1)
            ->whereIn('estatus', ['abierto', 'en_proceso'])
            ->get(['id', 'titulo', 'estatus', 'fecha_reporte']);
        
        $lote->cargos_pendientes = $lote->cargos()
            ->where('activo', 1)
            ->whereDoesntHave('pagos', function($query) {
                $query->where('activo', 1);
            })
            ->get(['id', 'concepto', 'monto', 'fecha_cargo']);
        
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