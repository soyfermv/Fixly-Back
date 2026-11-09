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
