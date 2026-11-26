<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function dashboard(Request $request)
    {
        try {
            $idFracc = $request->user()->id_fraccionamiento;
            $anio = $request->query('anio', (string) now()->year); // '2026', '2025', 'todos'
            $mes  = $request->query('mes', 'todos');               // '1'..'12', 'todos'

            $esHistorico = ($anio === 'todos');
            $tieneMes    = (!$esHistorico && $mes !== 'todos');

            // Expresión de agrupación: por año si es histórico, por mes si es un año específico
            $cargoGroupExpr   = $esHistorico ? $this->yearExpression('fecha_emision') : $this->monthExpression('fecha_emision');
            $pagoGroupExpr    = $esHistorico ? $this->yearExpression('fecha_pago')    : $this->monthExpression('fecha_pago');
            $reporteGroupExpr = $esHistorico ? $this->yearExpression('created_at')    : $this->monthExpression('created_at');

            // ─── CARGOS ───────────────────────────────────────────────
            $qCargos = DB::table('cargos')
                ->leftJoinSub($this->abonosPorCargo($idFracc), 'abonos_dashboard', fn ($join) => $join->on('abonos_dashboard.id_cargo', '=', 'cargos.id'))
                ->where('id_fraccionamiento', $idFracc)
                ->where('activo', 1)
                ->where('estatus', '!=', 'cancelado');

            $this->aplicarFiltroFecha($qCargos, 'fecha_emision', $anio, $mes);

            $cargosAgrupados = (clone $qCargos)
                ->selectRaw("{$cargoGroupExpr} as periodo, SUM(".$this->saldoCargoExpression().") as saldo")
                ->groupByRaw($cargoGroupExpr)
                ->get()
                ->keyBy('periodo');

            // ─── PAGOS ────────────────────────────────────────────────
            $qPagos = DB::table('pagos')
                ->where('id_fraccionamiento', $idFracc)
                ->where('activo', true)
                ->where('estatus', 'pagado');

            $this->aplicarFiltroFecha($qPagos, 'fecha_pago', $anio, $mes);

            $pagosAgrupados = (clone $qPagos)
                ->selectRaw("{$pagoGroupExpr} as periodo, SUM(monto) as total")
                ->groupByRaw($pagoGroupExpr)
                ->get()
                ->keyBy('periodo');

            // ─── REPORTES ─────────────────────────────────────────────
            $qReportes = DB::table('reportes')
                ->where('id_fraccionamiento', $idFracc);

            $this->aplicarFiltroFecha($qReportes, 'created_at', $anio, $mes);

            $reportesAgrupados = (clone $qReportes)
                ->selectRaw("{$reporteGroupExpr} as periodo, COUNT(*) as total")
                ->groupByRaw($reporteGroupExpr)
                ->get()
                ->keyBy('periodo');

            // ─── CONSTRUCCIÓN DE SERIES TEMPORALES (FINANZAS Y REPORTES) ─
            if ($esHistorico) {
                $aniosDisponibles = collect()
                    ->merge($cargosAgrupados->keys())
                    ->merge($pagosAgrupados->keys())
                    ->merge($reportesAgrupados->keys())
                    ->filter()
                    ->unique()
                    ->sort()
                    ->values();

                if ($aniosDisponibles->isEmpty()) {
                    $aniosDisponibles = collect([(int) now()->year]);
                }

                $finanzas = $aniosDisponibles->map(function ($y) use ($cargosAgrupados, $pagosAgrupados) {
                    $saldo = $cargosAgrupados[$y]->saldo ?? 0;
                    $pagos  = isset($pagosAgrupados[$y])  ? $pagosAgrupados[$y]->total  : 0;

                    return [
                        'mes'      => (string) $y,
                        'ingresos' => round((float) $pagos, 2),
                        'adeudos'  => round((float) $saldo, 2),
                    ];
                });

                $reportes = $aniosDisponibles->map(function ($y) use ($reportesAgrupados) {
                    return [
                        'mes'      => (string) $y,
                        'reportes' => isset($reportesAgrupados[$y]) ? (int) $reportesAgrupados[$y]->total : 0,
                    ];
                });
            } else {
                $rangoMeses = $tieneMes ? [(int) $mes] : range(1, 12);

                $finanzas = collect($rangoMeses)->map(function ($m) use ($cargosAgrupados, $pagosAgrupados) {
                    $saldo = $cargosAgrupados[$m]->saldo ?? 0;
                    $pagos  = isset($pagosAgrupados[$m])  ? $pagosAgrupados[$m]->total  : 0;

                    return [
                        'mes'      => $this->mesNombre($m),
                        'ingresos' => round((float) $pagos, 2),
                        'adeudos'  => round((float) $saldo, 2),
                    ];
                });

                $reportes = collect($rangoMeses)->map(function ($m) use ($reportesAgrupados) {
                    return [
                        'mes'      => $this->mesNombre($m),
                        'reportes' => isset($reportesAgrupados[$m]) ? (int) $reportesAgrupados[$m]->total : 0,
                    ];
                });
            }

            // ─── ESTADO DE REPORTES (RESPETA EL FILTRO GLOBAL) ────────
            $estadoReportes = (clone $qReportes)
                ->select('estatus', DB::raw('COUNT(*) as total'))
                ->groupBy('estatus')
                ->get()
                ->map(fn ($item) => [
                    'name'  => $item->estatus,
                    'value' => (int) $item->total,
                ]);

            // ─── RESUMEN GENERAL (KPIs SUPERIORES) ────────────────────
            $totalCargos = (clone $qCargos)->sum(DB::raw('monto + monto_recargo'));
            $totalPagos  = (clone $qPagos)->sum('monto');
            $adeudoTotal = (clone $qCargos)->sum(DB::raw($this->saldoCargoExpression()));

            return response()->json([
                'finanzas'       => $finanzas->values(),
                'reportes'       => $reportes->values(),
                'estadoReportes' => $estadoReportes,
                'resumen'        => [
                    'total_cargos'   => round((float) $totalCargos, 2),
                    'total_ingresos' => round((float) $totalPagos, 2),
                    'total_adeudos'  => round((float) $adeudoTotal, 2),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error en dashboard',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    // ─── RANKINGS ANALÍTICOS (UNIFICADOS AL FILTRO GLOBAL) ───────────
    public function rankings(Request $request)
    {
        try {
            $idFracc = $request->user()->id_fraccionamiento;
            $anio = $request->query('anio', (string) now()->year);
            $mes  = $request->query('mes', 'todos');

            // 1. TOP 3 CONCEPTOS QUE GENERAN MÁS INGRESOS
            $queryConceptos = DB::table('pagos')
                ->join('cargos', 'pagos.id_cargo', '=', 'cargos.id')
                ->join('concepto_pago', 'cargos.id_concepto_pago', '=', 'concepto_pago.id')
                ->where('pagos.id_fraccionamiento', $idFracc)
                ->where('pagos.activo', true)
                ->where('pagos.estatus', 'pagado');

            $this->aplicarFiltroFecha($queryConceptos, 'pagos.fecha_pago', $anio, $mes);

            $topConceptos = $queryConceptos
                ->select('concepto_pago.nombre as concepto', DB::raw('SUM(pagos.monto) as total'))
                ->groupBy('concepto_pago.id', 'concepto_pago.nombre')
                ->orderByDesc('total')
                ->limit(3)
                ->get()
                ->map(fn ($item) => [
                    'concepto' => $item->concepto,
                    'total'    => (float) $item->total,
                ]);

            // 2. TOP TIPOS DE REPORTE CON MÁS INCIDENCIAS
            $queryReportes = DB::table('reportes')
                ->join('tipo_reporte', 'reportes.id_tipo_reporte', '=', 'tipo_reporte.id')
                ->where('reportes.id_fraccionamiento', $idFracc);

            $this->aplicarFiltroFecha($queryReportes, 'reportes.created_at', $anio, $mes);

            $topReportes = $queryReportes
                ->select('tipo_reporte.nombre as tipo', DB::raw('COUNT(reportes.id) as total'))
                ->groupBy('tipo_reporte.id', 'tipo_reporte.nombre')
                ->orderByDesc('total')
                ->limit(5)
                ->get()
                ->map(fn ($item) => [
                    'tipo'  => $item->tipo,
                    'total' => (int) $item->total,
                ]);

            // 3. MESES CON MÁS INGRESOS (Del año elegido, o acumulado histórico por mes)
            $pagoMonthExpression = $this->monthExpression('fecha_pago');

            $queryMeses = DB::table('pagos')
                ->where('id_fraccionamiento', $idFracc)
                ->where('activo', true)
                ->where('estatus', 'pagado');

            $this->aplicarFiltroFecha($queryMeses, 'fecha_pago', $anio, $mes);

            $mesesMasIngresos = $queryMeses
                ->selectRaw("{$pagoMonthExpression} as mes_num, SUM(monto) as total")
                ->groupByRaw($pagoMonthExpression)
                ->orderByDesc('total')
                ->get()
                ->map(fn ($item) => [
                    'mes'   => $this->mesNombre((int) $item->mes_num),
                    'total' => (float) $item->total,
                ]);

            return response()->json([
                'topConceptos'     => $topConceptos,
                'topReportes'      => $topReportes,
                'mesesMasIngresos' => $mesesMasIngresos,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error al obtener rankings del dashboard',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    // ─── MÉTRICAS AVANZADAS (UNIFICADAS AL FILTRO GLOBAL) ────────────
    public function metricasAvanzadas(Request $request)
    {
        try {
            $idFracc = $request->user()->id_fraccionamiento;
            $anio = $request->query('anio', (string) now()->year);
            $mes  = $request->query('mes', 'todos');
            $driver = DB::connection()->getDriverName();

            $esHistorico = ($anio === 'todos');
            $tieneMes    = (!$esHistorico && $mes !== 'todos');

            // 1. TIEMPO PROMEDIO DE RESOLUCIÓN DE REPORTES (EN HORAS) POR TIPO
            $diffHoursExpr = match ($driver) {
                'sqlite' => "(julianday(resoluciones.fecha_resolucion) - julianday(reportes.created_at)) * 24",
                'mysql', 'mariadb' => "TIMESTAMPDIFF(SECOND, reportes.created_at, resoluciones.fecha_resolucion) / 3600.0",
                default => "EXTRACT(EPOCH FROM (resoluciones.fecha_resolucion - reportes.created_at)) / 3600",
            };

            // Primera resolución registrada, sin inferir fechas a partir de ediciones posteriores.
            $resoluciones = DB::table('seguimiento_reporte as s')
                ->join('reportes as origen', 'origen.id', '=', 's.id_reporte')
                ->where('s.id_fraccionamiento', $idFracc)->where('origen.id_fraccionamiento', $idFracc)
                ->whereIn('s.estatus', ['resuelto', 'cerrado'])
                ->whereColumn('s.fecha_actualizacion', '>=', 'origen.created_at')
                ->selectRaw('s.id_reporte, MIN(s.fecha_actualizacion) as fecha_resolucion')->groupBy('s.id_reporte');

            $queryResolucion = DB::table('reportes')
                ->joinSub($resoluciones, 'resoluciones', fn ($join) => $join->on('resoluciones.id_reporte', '=', 'reportes.id'))
                ->join('tipo_reporte', 'reportes.id_tipo_reporte', '=', 'tipo_reporte.id')
                ->where('reportes.id_fraccionamiento', $idFracc)
                ->whereIn('reportes.estatus', ['resuelto', 'cerrado']);

            $this->aplicarFiltroFecha($queryResolucion, 'reportes.created_at', $anio, $mes);

            $tiempoResolucion = $queryResolucion
                ->select(
                    'tipo_reporte.nombre as tipo',
                    DB::raw("ROUND(AVG({$diffHoursExpr}), 1) as horas_promedio")
                )
                ->groupBy('tipo_reporte.id', 'tipo_reporte.nombre')
                ->orderByDesc('horas_promedio')
                ->limit(5)
                ->get()
                ->map(fn ($item) => [
                    'tipo'  => $item->tipo,
                    'horas' => max(0, (float) $item->horas_promedio),
                ]);

            // 2. INGRESOS: CARGOS NORMALES (BASE) VS. RECARGOS
            $pagoGroupExpr = $esHistorico
                ? $this->yearExpression('pagos.fecha_pago')
                : $this->monthExpression('pagos.fecha_pago');

            $queryComposicion = DB::table('pagos')
                ->join('cargos', 'pagos.id_cargo', '=', 'cargos.id')
                ->where('pagos.id_fraccionamiento', $idFracc)
                ->where('pagos.activo', true)
                ->where('pagos.estatus', 'pagado');

            $this->aplicarFiltroFecha($queryComposicion, 'pagos.fecha_pago', $anio, $mes);

            $ingresosDesgloseRaw = $queryComposicion
                ->selectRaw("
                    {$pagoGroupExpr} as periodo,
                    SUM(CASE WHEN pagos.monto < cargos.monto THEN pagos.monto ELSE cargos.monto END) as normal,
                    SUM(CASE WHEN pagos.monto > cargos.monto THEN pagos.monto - cargos.monto ELSE 0 END) as recargos
                ")
                ->groupByRaw($pagoGroupExpr)
                ->get()
                ->keyBy('periodo');

            if ($esHistorico) {
                $aniosComposicion = $ingresosDesgloseRaw->keys()->filter()->sort()->values();
                if ($aniosComposicion->isEmpty()) {
                    $aniosComposicion = collect([(int) now()->year]);
                }

                $composicionIngresos = $aniosComposicion->map(function ($y) use ($ingresosDesgloseRaw) {
                    $row = $ingresosDesgloseRaw[$y] ?? null;
                    return [
                        'mes'      => (string) $y,
                        'normal'   => $row ? (float) $row->normal : 0,
                        'recargos' => $row ? (float) $row->recargos : 0,
                    ];
                });
            } else {
                $rangoMeses = $tieneMes ? [(int) $mes] : range(1, 12);
                $composicionIngresos = collect($rangoMeses)->map(function ($m) use ($ingresosDesgloseRaw) {
                    $row = $ingresosDesgloseRaw[$m] ?? null;
                    return [
                        'mes'      => $this->mesNombre($m),
                        'normal'   => $row ? (float) $row->normal : 0,
                        'recargos' => $row ? (float) $row->recargos : 0,
                    ];
                });
            }

            // 3. ANTIGÜEDAD DE ADEUDOS (CARTERA VENCIDA POR DÍAS DE ATRASO Y LOTES)
            $queryVencidos = DB::table('cargos')
                ->leftJoinSub($this->abonosPorCargo($idFracc), 'abonos_dashboard', fn ($join) => $join->on('abonos_dashboard.id_cargo', '=', 'cargos.id'))
                ->join('lotes', 'cargos.id_lote', '=', 'lotes.id')
                ->where('cargos.id_fraccionamiento', $idFracc)
                ->where('cargos.activo', true)
                ->whereIn('cargos.estatus', ['vencido', 'pendiente'])
                ->whereDate('cargos.fecha_vencimiento', '<', now()->toDateString());

            $this->aplicarFiltroFecha($queryVencidos, 'cargos.fecha_emision', $anio, $mes);

            $cargosVencidos = $queryVencidos
                ->select(
                    'cargos.fecha_vencimiento',
                    'lotes.numero as lote_numero',
                    DB::raw($this->saldoCargoExpression().' as total_adeudo')
                )
                ->get();

            $buckets = [
                '1-30 d'  => ['monto' => 0, 'lotes' => [], 'nivel' => 'Atraso reciente'],
                '31-60 d' => ['monto' => 0, 'lotes' => [], 'nivel' => 'Atraso moderado'],
                '61-90 d' => ['monto' => 0, 'lotes' => [], 'nivel' => 'Atraso alto'],
                '+90 d'   => ['monto' => 0, 'lotes' => [], 'nivel' => 'Atraso crítico'],
            ];

            $hoy = now()->startOfDay();
            foreach ($cargosVencidos as $c) {
                $dias = (int) \Carbon\Carbon::parse($c->fecha_vencimiento)->startOfDay()->diffInDays($hoy);
                $monto = (float) $c->total_adeudo;
                if ($monto <= 0) continue;
                $lote = $c->lote_numero;

                if ($dias <= 30) {
                    $key = '1-30 d';
                } elseif ($dias <= 60) {
                    $key = '31-60 d';
                } elseif ($dias <= 90) {
                    $key = '61-90 d';
                } else {
                    $key = '+90 d';
                }

                $buckets[$key]['monto'] += $monto;
                if ($lote && !in_array($lote, $buckets[$key]['lotes'], true)) {
                    $buckets[$key]['lotes'][] = $lote;
                }
            }

            $antiguedadAdeudos = collect($buckets)->map(fn ($data, $rango) => [
                'rango' => $rango,
                'nivel' => $data['nivel'],
                'monto' => round($data['monto'], 2),
                'lotes' => $data['lotes'],
            ])->values();

            return response()->json([
                'tiempoResolucion'    => $tiempoResolucion,
                'composicionIngresos' => $composicionIngresos->values(),
                'antiguedadAdeudos'   => $antiguedadAdeudos,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error al calcular métricas avanzadas',
                'error'   => $e->getMessage()
            ], 500);
        }
    }

    // ─── HELPERS DE FECHA Y PERIODO ──────────────────────────────────
    private function abonosPorCargo($fraccionamiento)
    {
        // El saldo actual usa los pagos del cargo, aunque se hayan registrado en otro periodo.
        return DB::table('pagos')->where('id_fraccionamiento', $fraccionamiento)
            ->where('activo', true)->where('estatus', 'pagado')
            ->selectRaw('id_cargo, SUM(monto) as total_pagado')->groupBy('id_cargo');
    }

    private function saldoCargoExpression(): string
    {
        $saldo = 'cargos.monto + cargos.monto_recargo - COALESCE(abonos_dashboard.total_pagado, 0)';
        return "CASE WHEN cargos.estatus = 'pagado' THEN 0 WHEN {$saldo} > 0 THEN {$saldo} ELSE 0 END";
    }

    private function aplicarFiltroFecha($query, string $column, $anio, $mes): void
    {
        if ($anio !== 'todos') {
            $query->whereYear($column, (int) $anio);
            if ($mes !== 'todos') {
                $query->whereMonth($column, (int) $mes);
            }
        }
    }

    private function mesNombre($mes)
    {
        $meses = [
            1 => 'Ene', 2 => 'Feb', 3 => 'Mar',
            4 => 'Abr', 5 => 'May', 6 => 'Jun',
            7 => 'Jul', 8 => 'Ago', 9 => 'Sep',
            10 => 'Oct', 11 => 'Nov', 12 => 'Dic'
        ];

        return $meses[$mes] ?? '';
    }

    private function monthExpression(string $column): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "CAST(strftime('%m', {$column}) AS INTEGER)",
            'mysql', 'mariadb' => "MONTH({$column})",
            default => "EXTRACT(MONTH FROM {$column})::int",
        };
    }

    private function yearExpression(string $column): string
    {
        return match (DB::connection()->getDriverName()) {
            'sqlite' => "CAST(strftime('%Y', {$column}) AS INTEGER)",
            'mysql', 'mariadb' => "YEAR({$column})",
            default => "EXTRACT(YEAR FROM {$column})::int",
        };
    }

    // Obtener token de mapbox para el cliente
    public function getClientConfig()
    {
        return response()->json([
            'mapbox_token' => env('MAPBOX_TOKEN'),
        ]);
    }
}
