<?php

namespace App\Http\Controllers;

use App\Models\ConceptoPago;
use App\Models\Bitacora;
use App\Models\Cargo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ConceptoPagoController extends Controller
{
    public function listado(Request $request)
    {
        $data = $request->validate([
            'estado' => 'sometimes|in:todos,activos,inactivos',
            'periodicidad' => 'nullable|in:mensual,bimestral,trimestral,semestral,anual,unico',
            'buscar' => 'nullable|string|max:255',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);
        $tenant = $request->user()->id_fraccionamiento;
        $conceptos = DB::table('concepto_pago as cp')->where('cp.id_fraccionamiento', $tenant)
            ->whereNotIn(DB::raw('LOWER(TRIM(cp.nombre))'), [
                'comisión por gestion de reporte', 'comisión por gestión de reporte',
                'comision por gestion de reporte', 'comisión por reporte', 'comision por reporte',
                'comisión por ayuda a domicilio', 'comision por ayuda a domicilio', 'servicios a domicilio',
            ])
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('cargos')
                ->whereColumn('cargos.id_concepto_pago', 'cp.id')->where('origen', 'reporte'))
            ->selectRaw("cp.id, 'concepto' as tipo_fila, cp.nombre, cp.descripcion, cp.monto_base,
                cp.periodicidad, cp.dia_cobro, cp.recargo, cp.dias_gracia, cp.activo,
                0 as es_automatico_reporte, NULL as id_reporte, NULL as residente_nombre,
                NULL as residente_apellido, NULL as lote_numero, NULL as lote_manzana,
                NULL as estado_pago, NULL as fecha_vencimiento");
        $comisiones = DB::table('cargos as c')
            ->leftJoin('reportes as r', fn ($join) => $join->on('r.id', '=', 'c.id_reporte')->where('r.id_fraccionamiento', $tenant))
            ->leftJoin('tipo_reporte as tr', 'tr.id', '=', 'r.id_tipo_reporte')
            ->leftJoin('usuarios as u', fn ($join) => $join->on('u.id', '=', 'c.id_usuario')->where('u.id_fraccionamiento', $tenant))
            ->leftJoin('lotes as l', fn ($join) => $join->on('l.id', '=', 'c.id_lote')->where('l.id_fraccionamiento', $tenant))
            ->where('c.id_fraccionamiento', $tenant)->where('c.origen', 'reporte')
            ->selectRaw("c.id, 'comision' as tipo_fila,
                COALESCE(NULLIF(r.servicio_solicitado, ''), tr.nombre, 'Comisión por reporte') as nombre,
                COALESCE(r.titulo, 'Reporte anterior') as descripcion, c.monto as monto_base,
                'unico' as periodicidad, NULL as dia_cobro, c.monto_recargo as recargo,
                NULL as dias_gracia, c.activo, 1 as es_automatico_reporte, r.id as id_reporte,
                u.nombre as residente_nombre, u.apellido_paterno as residente_apellido,
                l.numero as lote_numero, l.manzana as lote_manzana,
                c.estatus as estado_pago, c.fecha_vencimiento");
        $filas = DB::query()->fromSub($conceptos->unionAll($comisiones), 'filas');
        if (($data['estado'] ?? 'activos') !== 'todos') {
            $filas->where('activo', ($data['estado'] ?? 'activos') === 'activos');
        }
        if (!empty($data['periodicidad'])) $filas->where('periodicidad', $data['periodicidad']);
        if (filled($data['buscar'] ?? null)) {
            $buscar = '%'.trim($data['buscar']).'%';
            $filas->where(fn ($query) => $query->where('nombre', 'like', $buscar)
                ->orWhere('descripcion', 'like', $buscar)->orWhere('residente_nombre', 'like', $buscar)
                ->orWhere('residente_apellido', 'like', $buscar)->orWhere('lote_numero', 'like', $buscar)
                ->orWhere('lote_manzana', 'like', $buscar));
        }
        return response()->json($filas->orderBy('es_automatico_reporte')->orderByDesc('id')
            ->paginate($data['per_page'] ?? 5));
    }

    public function index(Request $request)
    {
        return response()->json(
            ConceptoPago::where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->withExists(['cargos as tiene_cargos_reporte' => fn ($query) => $query->where('origen', 'reporte')])
                ->withCount(['cargos as reportes_cobrados' => fn ($query) => $query
                    ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                    ->where('origen', 'reporte')->where('activo', true)])
                ->withMin(['cargos as comision_minima' => fn ($query) => $query
                    ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                    ->where('origen', 'reporte')->where('activo', true)], 'monto')
                ->withMax(['cargos as comision_maxima' => fn ($query) => $query
                    ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                    ->where('origen', 'reporte')->where('activo', true)], 'monto')
                ->get()
        );
    }

    public function store(Request $request)
    {
        $request->merge([
    'monto_base'      => $request->monto_base === "" ? 0 : $request->monto_base,
            'dia_cobro'       => $request->dia_cobro === "" ? null : $request->dia_cobro,
            'recargo'         => $request->recargo === "" ? null : $request->recargo,
    'dias_gracia' => $request->dias_gracia === "" ? null : $request->dias_gracia,
        ]);

        $request->validate([
            'nombre'          => 'required|string|max:255',
            'descripcion'     => 'required|string',
            'periodicidad'    => 'required|in:mensual,bimestral,trimestral,semestral,anual,unico',
            'monto_base'      => 'nullable|numeric|min:0|decimal:0,2',
            'dia_cobro'       => 'nullable|integer|min:1|max:31',
            'recargo'         => 'nullable|numeric|min:0|decimal:0,2',
            'dias_gracia'     => 'nullable|integer|min:0',
        ]);

        $concepto = new ConceptoPago();
        $concepto->nombre             = $request->nombre;
        $concepto->descripcion        = $request->descripcion;
        $concepto->periodicidad       = $request->periodicidad;
        $concepto->monto_base         = $request->monto_base ?? 0;
        $concepto->dia_cobro          = $request->dia_cobro ?? 1;
        $concepto->recargo            = $request->recargo ?? 0;
        $concepto->dias_gracia          = $request->dias_gracia ?? 0;
        $concepto->id_fraccionamiento = $request->user()->id_fraccionamiento;
        $concepto->activo             = true;
        $concepto->save();

        Bitacora::registrar(1, "Se creó el concepto: '{$concepto->nombre}'");

        return response()->json(['message' => 'Concepto creado', 'concepto' => $concepto], 201);
    }

    public function show(Request $request, $id)
    {
        $concepto = ConceptoPago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->with('lotes')
            ->firstOrFail();

        return response()->json($concepto);
    }

    public function update(Request $request, $id)
    {
        $concepto = ConceptoPago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();

        $concepto->asegurarManual();

        $request->merge([
            'dia_cobro'       => $request->dia_cobro === "" ? null : $request->dia_cobro,
            'recargo'         => $request->recargo === "" ? null : $request->recargo,
            'dias_gracia'     => $request->dias_gracia === "" ? null : $request->dias_gracia,
        ]);

        $request->validate([
            'nombre'          => 'sometimes|string|max:255',
            'monto_base'      => 'sometimes|numeric|min:0|decimal:0,2',
            'periodicidad'    => 'sometimes|in:mensual,bimestral,trimestral,semestral,anual,unico',
            'dia_cobro'       => 'nullable|integer|min:1|max:31',
            'recargo' => 'sometimes|nullable|numeric|min:0|decimal:0,2',
            'dias_gracia' => 'sometimes|nullable|integer|min:0',
        ]);

        $concepto->nombre       = $request->nombre       ?? $concepto->nombre;
        $concepto->descripcion  = $request->descripcion  ?? $concepto->descripcion;
        $concepto->monto_base   = $request->monto_base   ?? $concepto->monto_base;
        $concepto->periodicidad = $request->periodicidad ?? $concepto->periodicidad;
        $concepto->dia_cobro    = $request->dia_cobro    ?? $concepto->dia_cobro;
        $concepto->recargo      = $request->recargo      ?? $concepto->recargo;
        $concepto->dias_gracia          = $request->dias_gracia ?? $concepto->dias_gracia;

        $concepto->save();

        Bitacora::registrar(2, "Se actualizó el concepto: '{$concepto->nombre}'");

        return response()->json(['message' => 'Concepto actualizado correctamente', 'concepto' => $concepto]);
    }

    public function destroy(Request $request, $id)
    {
        $concepto = ConceptoPago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();

        $concepto->asegurarManual();

        $concepto->lotes()->detach();

        Bitacora::registrar(3, "Se eliminó el concepto: '{$concepto->nombre}'");

        $concepto->delete();

        return response()->json(['message' => 'Concepto eliminado correctamente']);
    }

    public function asignarLotes(Request $request, $id)
    {
        $request->validate([
            'lotes'   => 'present|array',
            'generar_primer_cargo' => 'sometimes|boolean',
            'lotes.*' => ['integer', 'distinct', Rule::exists('lotes', 'id')->where('id_fraccionamiento', $request->user()->id_fraccionamiento)]
        ]);

        $concepto = ConceptoPago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();

        $idFraccionamiento = $concepto->id_fraccionamiento;
        $concepto->asegurarManual();

        // 1. Validamos que todos los lotes seleccionados tengan al menos un usuario en la intermedia
        if (strtolower($concepto->periodicidad) === 'unico' || $request->boolean('generar_primer_cargo')) {
            foreach ($request->lotes as $loteId) {
                $lote = \App\Models\Lote::find($loteId);

                // Buscamos el primer usuario asignado a este lote en la tabla intermedia
                $relacion = $this->propietarioActivo($loteId, $idFraccionamiento)->first();

                if (!$relacion) {
                    return response()->json([
                        'message' => "El lote {$lote->numero} necesita un propietario activo antes de generar el cargo."
                    ], 422);
                }
            }
        }

        // 2. Procesamos la transacción condicional
        $generados = DB::transaction(function () use ($concepto, $request, $idFraccionamiento) {
            $concepto = ConceptoPago::whereKey($concepto->id)->lockForUpdate()->firstOrFail();
            $concepto->asegurarManual();
            abort_unless($concepto->activo, 422, 'Este concepto está inactivo.');
            $generados = 0;

            if (strtolower($concepto->periodicidad) === 'unico') {
                // PARA CARGO ÚNICO (Se eliminó la restricción de duplicados para permitir múltiples cobros del mismo concepto)
                foreach ($request->lotes as $loteId) {
                    // Obtenemos el id_usuario directo desde la intermedia lotes_usuarios
                    $relacion = $this->propietarioActivo($loteId, $idFraccionamiento)->lockForUpdate()->first();
                    abort_unless($relacion, 422, 'El lote necesita un propietario activo del mismo fraccionamiento.');

                    Cargo::create([
                        'id_lote'           => $loteId,
                        'id_concepto_pago'  => $concepto->id,
                        'id_usuario'        => $relacion->id_usuario,
                        'id_fraccionamiento'=> $idFraccionamiento,
                        'monto'             => $concepto->monto_base,
                        'pago_total'        => $concepto->monto_base,
                        'estatus'           => 'pendiente',
                        'fecha_emision'     => now(),
                        'fecha_vencimiento' => now()->addDays($concepto->dias_gracia ?? 0),
                    ]);
                    $generados++;
                }

                // Desmarcamos inmediatamente los lotes asignados para este concepto
                $concepto->lotes()->detach();

            } else {
                // PARA CARGOS RECURRENTES (Mensual, Anual, etc.)
                $concepto->lotes()->syncWithPivotValues($request->lotes, ['activo' => true]);
                if ($request->boolean('generar_primer_cargo')) {
                    $lotes = \App\Models\Lote::whereIn('id', $request->lotes)->orderBy('id')->get();
                    foreach ($lotes as $lote) {
                        abort_unless($lote->activo, 422, "El lote {$lote->numero} está inactivo.");
                        if (app(\App\Services\CargoService::class)->aplicarReglasYGenerarCargo($lote, $concepto)) $generados++;
                    }
                }
            }
            return $generados;
        }, 3);

        Bitacora::registrar(2, "Se actualizó la asignación de lotes y emisión de cargos para el concepto: '{$concepto->nombre}'");

        return response()->json([
            'message' => $generados > 0 ? "Asignación guardada. Cargos generados: {$generados}." : 'Asignación guardada. No se generaron cargos nuevos.',
            'cargos_generados' => $generados,
            'lotes_asignados' => $concepto->lotes()->pluck('lotes.id')
        ]);
    }

    public function getLotesAsignados(Request $request, $id)
    {
        $concepto = ConceptoPago::where('id', $id)
            ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
            ->firstOrFail();

        return response()->json($concepto->lotes()->pluck('lotes.id'));
    }

    private function propietarioActivo($idLote, $idFraccionamiento)
    {
        return DB::table('lotes_usuarios')
            ->join('usuarios', 'usuarios.id', '=', 'lotes_usuarios.id_usuario')
            ->where('lotes_usuarios.id_lote', $idLote)
            ->where('lotes_usuarios.id_tipo_residente', 1)
            ->where('lotes_usuarios.activo', true)
            ->where('usuarios.activo', true)
            ->where('usuarios.id_fraccionamiento', $idFraccionamiento)
            ->select('lotes_usuarios.*')->orderBy('lotes_usuarios.id');
    }
}
