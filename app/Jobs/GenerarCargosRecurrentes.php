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
use Illuminate\Support\Facades\Log;

class GenerarCargosRecurrentes implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function handle(CargoService $cargoService): void
    {
        // 1. Conservar la zona horaria configurada en la aplicación
        $tz = config('app.timezone', 'America/Merida');
        $hoy = Carbon::now($tz)->startOfDay();

        $ultimo = DB::table('billing_checkpoints')->where('clave', 'cargos_recurrentes')->value('procesado_hasta');
        $desde = $ultimo ? Carbon::parse($ultimo, $tz)->addDay()->startOfDay() : $hoy->copy();

        if ($desde->gt($hoy)) return;

        // 2. Trabajo acotado para recuperar ejecuciones perdidas entre meses
        $hasta = $desde->copy()->startOfMonth()->addMonths(12)->subDay()->min($hoy);

        // Contadores de métricas reales
        $creados = 0;
        $omitidos = 0;
        $fallidos = 0;

        Lote::where('activo', true)->with(['conceptos', 'propietario'])->chunkById(100, function ($lotes) use ($cargoService, $desde, $hasta, $tz, &$creados, &$omitidos, &$fallidos) {
            foreach ($lotes as $lote) {
                foreach ($lote->conceptos as $concepto) {
                    if (!$concepto->activo || $concepto->es_automatico_reporte) {
                        $omitidos++;
                        continue;
                    }

                    $asignado = $concepto->pivot->created_at 
                        ? Carbon::parse($concepto->pivot->created_at, $tz)->startOfDay() 
                        : $desde;

                    // Recorrer los meses del periodo a recuperar
                    for ($mes = $desde->copy()->startOfMonth(); $mes->lte($hasta); $mes->addMonth()) {
                        
                        // 3. Ajustar días 29, 30 y 31 al último día disponible del mes
                        $diaCobroObjetivo = (int) ($concepto->dia_cobro ?? 1);
                        $diaCobroReal = min($diaCobroObjetivo, $mes->daysInMonth);
                        $fechaEmisionCalculada = $mes->copy()->day($diaCobroReal);

                        if ($fechaEmisionCalculada->lt($desde) || $fechaEmisionCalculada->gt($hasta) || $fechaEmisionCalculada->lt($asignado)) {
                            continue;
                        }

                        // 4. Identificar el periodo y evaluar periodicidad
                        if ($this->tocaCobrarEsteMes($concepto->periodicidad, $mes->month, $diaCobroReal, $diaCobroObjetivo, $mes->year)) {
                            try {
                                $cargo = $cargoService->aplicarReglasYGenerarCargo($lote, $concepto, $fechaEmisionCalculada);
                                if ($cargo) {
                                    $creados++;
                                } else {
                                    $omitidos++;
                                }
                            } catch (\Throwable $e) {
                                $fallidos++;
                                Log::error("Error al generar cargo recurrente para Lote {$lote->id}, Concepto {$concepto->id}: {$e->getMessage()}", [
                                    'exception' => $e
                                ]);
                                throw $e;
                            }
                        }
                    }
                }
            }
        });

        Log::info('Proceso automático de cargos recurrentes completado.', [
            'creados' => $creados,
            'omitidos' => $omitidos,
            'fallidos' => $fallidos,
        ]);

        $actualizado = DB::table('billing_checkpoints')
            ->where('clave', 'cargos_recurrentes')
            ->where('procesado_hasta', $ultimo)
            ->update(['procesado_hasta' => $hasta->toDateString()]);

        if ($actualizado !== 1) {
            throw new \RuntimeException('El checkpoint de cargos recurrentes cambió durante la ejecución.');
        }
    }

    private function tocaCobrarEsteMes($periodicidad, $mes, $diaReal, $diaCobroObjetivo, $anio = null): bool
    {
        $limite = Carbon::create($anio, $mes, 1)->daysInMonth;
        
        if ($diaReal !== min($diaCobroObjetivo, $limite)) {
            return false;
        }

        return match ($periodicidad) {
            'mensual', 'unico' => true,
            'bimestral'        => in_array($mes, [1, 3, 5, 7, 9, 11], true),
            'trimestral'       => in_array($mes, [1, 4, 7, 10], true),
            'semestral'        => in_array($mes, [1, 7], true),
            'anual'            => $mes === 1,
            default            => false,
        };
    }
}