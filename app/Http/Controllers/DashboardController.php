<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function dashboard(Request $request, $anio)
    {
        try {
            $cargoMonthExpression = $this->monthExpression('fecha_emision');
            $pagoMonthExpression = $this->monthExpression('fecha_pago');
            $reporteMonthExpression = $this->monthExpression('created_at');

            // ─── CARGOS POR MES (incluye recargos) ─────────────────────
            $cargosPorMes = DB::table('cargos')
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->selectRaw("{$cargoMonthExpression} as mes_num, SUM(monto + monto_recargo) as total")
                ->whereYear('fecha_emision', $anio)
                ->where('activo', 1)
                ->where('estatus', '!=', 'cancelado')
                ->groupByRaw($cargoMonthExpression)
                ->get()
                ->keyBy('mes_num');

            // ─── PAGOS POR MES ────────────────────────────────────────
            $pagosPorMes = DB::table('pagos')
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->selectRaw("{$pagoMonthExpression} as mes_num, SUM(monto) as total")
                ->whereYear('fecha_pago', $anio)
                ->where('activo', true)
                ->where('estatus', 'pagado')
                ->groupByRaw($pagoMonthExpression)
                ->get()
                ->keyBy('mes_num');

            // ─── FINANZAS (12 MESES COMPLETOS) ────────────────────────
            $finanzas = collect(range(1, 12))->map(function ($mes) use ($cargosPorMes, $pagosPorMes) {
                $cargos = isset($cargosPorMes[$mes]) ? $cargosPorMes[$mes]->total : 0;
                $pagos  = isset($pagosPorMes[$mes])  ? $pagosPorMes[$mes]->total  : 0;

                return [
                    'mes' => $this->mesNombre($mes),
                    'ingresos' => (int) $pagos,
                    'adeudos'  => (int) max($cargos - $pagos, 0),
                ];
            });

            // ─── REPORTES POR MES ─────────────────────────────────────
            $reportesRaw = DB::table('reportes')
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->selectRaw("{$reporteMonthExpression} as mes_num, COUNT(*) as total")
                ->whereYear('created_at', $anio)
                ->groupByRaw($reporteMonthExpression)
                ->get()
                ->keyBy('mes_num');

            $reportes = collect(range(1, 12))->map(function ($mes) use ($reportesRaw) {
                return [
                    'mes' => $this->mesNombre($mes),
                    'reportes' => isset($reportesRaw[$mes])
                        ? (int) $reportesRaw[$mes]->total
                        : 0,
                ];
            });

            // ─── ESTADO DE REPORTES ───────────────────────────────────
            $estadoReportes = DB::table('reportes')
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->select('estatus', DB::raw('COUNT(*) as total'))
                ->groupBy('estatus')
                ->get()
                ->map(function ($item) {
                    return [
                        'name' => $item->estatus,
                        'value' => (int) $item->total
                    ];
                });

            // ─── RESUMEN GENERAL (PRO) ────────────────────────────────
            $totalCargos = DB::table('cargos')
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->whereYear('fecha_emision', $anio)
                ->where('activo', 1)
                ->where('estatus', '!=', 'cancelado')
                ->sum(DB::raw('monto + monto_recargo'));

            $totalPagos = DB::table('pagos')
                ->where('id_fraccionamiento', $request->user()->id_fraccionamiento)
                ->whereYear('fecha_pago', $anio)
                ->where('activo', true)
                ->where('estatus', 'pagado')
                ->sum('monto');

            $adeudoTotal = $totalCargos - $totalPagos;

            // ─── RESPONSE FINAL ───────────────────────────────────────
            return response()->json([
                'finanzas' => $finanzas->values(),
                'reportes' => $reportes->values(),
                'estadoReportes' => $estadoReportes,
                'resumen' => [
                    'total_cargos'   => (int) $totalCargos,
                    'total_ingresos' => (int) $totalPagos,
                    'total_adeudos'  => (int) max($adeudoTotal, 0),
                ]
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error en dashboard',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    // ─── RANKINGS ANALÍTICOS (TOP CONCEPTOS, REPORTES Y MESES) ───────
    public function rankings(Request $request)
    {
        try {
            $idFracc = $request->user()->id_fraccionamiento;
            $filtroConceptos = $request->query('filtro_conceptos', 'global'); // 'mes', 'anio', 'global'
            $filtroReportes  = $request->query('filtro_reportes', 'global');  // 'mes', 'anio', 'global'
            $anio = (int) $request->query('anio', now()->year);
            $mes  = (int) $request->query('mes', now()->month);

            // 1. TOP 3 CONCEPTOS QUE GENERAN MÁS INGRESOS
            $queryConceptos = DB::table('pagos')
                ->join('cargos', 'pagos.id_cargo', '=', 'cargos.id')
                ->join('concepto_pago', 'cargos.id_concepto_pago', '=', 'concepto_pago.id')
                ->where('pagos.id_fraccionamiento', $idFracc)
                ->where('pagos.activo', true)
                ->where('pagos.estatus', 'pagado');

            if ($filtroConceptos === 'anio') {
                $queryConceptos->whereYear('pagos.fecha_pago', $anio);
            } elseif ($filtroConceptos === 'mes') {
                $queryConceptos->whereYear('pagos.fecha_pago', $anio)
                               ->whereMonth('pagos.fecha_pago', $mes);
            }

            $topConceptos = $queryConceptos
                ->select('concepto_pago.nombre as concepto', DB::raw('SUM(pagos.monto) as total'))
                ->groupBy('concepto_pago.id', 'concepto_pago.nombre')
                ->orderByDesc('total')
                ->limit(3)
                ->get()
                ->map(function ($item) {
                    return [
                        'concepto' => $item->concepto,
                        'total'    => (float) $item->total,
                    ];
                });

            // 2. TOP TIPOS DE REPORTE CON MÁS INCIDENCIAS
            $queryReportes = DB::table('reportes')
                ->join('tipo_reporte', 'reportes.id_tipo_reporte', '=', 'tipo_reporte.id')
                ->where('reportes.id_fraccionamiento', $idFracc);

            if ($filtroReportes === 'anio') {
                $queryReportes->whereYear('reportes.created_at', $anio);
            } elseif ($filtroReportes === 'mes') {
                $queryReportes->whereYear('reportes.created_at', $anio)
                              ->whereMonth('reportes.created_at', $mes);
            }

            $topReportes = $queryReportes
                ->select('tipo_reporte.nombre as tipo', DB::raw('COUNT(reportes.id) as total'))
                ->groupBy('tipo_reporte.id', 'tipo_reporte.nombre')
                ->orderByDesc('total')
                ->limit(5)
                ->get()
                ->map(function ($item) {
                    return [
                        'tipo'  => $item->tipo,
                        'total' => (int) $item->total,
                    ];
                });

            // 3. MESES CON MÁS INGRESOS DEL AÑO SELECCIONADO
            $pagoMonthExpression = $this->monthExpression('fecha_pago');

            $mesesMasIngresos = DB::table('pagos')
                ->where('id_fraccionamiento', $idFracc)
                ->where('activo', true)
                ->where('estatus', 'pagado')
                ->whereYear('fecha_pago', $anio)
                ->selectRaw("{$pagoMonthExpression} as mes_num, SUM(monto) as total")
                ->groupByRaw($pagoMonthExpression)
                ->orderByDesc('total')
                ->get()
                ->map(function ($item) {
                    return [
                        'mes'   => $this->mesNombre((int) $item->mes_num),
                        'total' => (float) $item->total,
                    ];
                });

            return response()->json([
                'topConceptos'     => $topConceptos,
                'topReportes'      => $topReportes,
                'mesesMasIngresos' => $mesesMasIngresos,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Error al obtener rankings del dashboard',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    // ─── HELPER MESES ────────────────────────────────────────────────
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
        return DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%m', {$column}) AS INTEGER)"
            : "EXTRACT(MONTH FROM {$column})";
    }

    // Obtener token de mapbox para el cliente
    public function getClientConfig()
    {
        return response()->json([
            'mapbox_token' => env('MAPBOX_TOKEN'),
        ]);
    }
}