<?php

namespace App\Jobs;

use App\Models\Lote;
use App\Services\CargoService;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\DB;

class GenerarCargosRecurrentes implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(CargoService $cargoService): void
    {
        $ultimo = DB::table('billing_checkpoints')->where('clave', 'cargos_recurrentes')->value('procesado_hasta');
        $desde = $ultimo ? Carbon::parse($ultimo)->addDay() : today();
        if ($desde->gt(today())) return;
        // Trabajo acotado y recuperación de ejecuciones perdidas, incluso entre meses.
        $hasta = $desde->copy()->startOfMonth()->addMonths(12)->subDay()->min(today());
        Lote::where('activo', true)->with(['conceptos', 'propietario'])->chunkById(100, function ($lotes) use ($cargoService, $desde, $hasta) {
            foreach ($lotes as $lote) {
                foreach ($lote->conceptos as $concepto) {
                    if (!$concepto->activo || $concepto->es_automatico_reporte) continue;
                    $asignado = $concepto->pivot->created_at ? Carbon::parse($concepto->pivot->created_at)->startOfDay() : $desde;
                    for ($mes = $desde->copy()->startOfMonth(); $mes->lte($hasta); $mes->addMonth()) {
                        $fecha = $mes->copy()->day(min((int) ($concepto->dia_cobro ?? 1), $mes->daysInMonth));
                        if ($fecha->lt($desde) || $fecha->gt($hasta) || $fecha->lt($asignado)) continue;
                        if ($this->tocaCobrarEsteMes($concepto->periodicidad, $mes->month, $fecha->day, $concepto->dia_cobro ?? 1, $mes->year)) {
                            $cargoService->aplicarReglasYGenerarCargo($lote, $concepto, $fecha);
                        }
                    }
                }
            }
        });
        // Solo avanzar si todos los lotes fueron evaluados; un fallo se reintenta sin duplicar cargos.
        DB::table('billing_checkpoints')->where('clave', 'cargos_recurrentes')->where('procesado_hasta', $ultimo)
            ->update(['procesado_hasta' => $hasta->toDateString()]);
    }

    private function tocaCobrarEsteMes($periodicidad, $mes, $diaActual = null, $diaCobro = null, $anio = null): bool
    {
        $diaActual ??= now()->day;
        $diaCobro ??= 1;
        $limite = Carbon::create($anio ?? now()->year, $mes, 1)->daysInMonth;
        if ((int) $diaActual !== min((int) $diaCobro, $limite)) return false;
        return match ($periodicidad) {
            'mensual', 'unico' => true,
            'bimestral' => in_array($mes, [1, 3, 5, 7, 9, 11]),
            'trimestral' => in_array($mes, [1, 4, 7, 10]),
            'semestral' => in_array($mes, [1, 7]),
            'anual' => $mes === 1,
            default => false,
        };
    }
}
