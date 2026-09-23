<?php

namespace App\Jobs;

use App\Models\Lote;
use App\Services\CargoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class GenerarCargosRecurrentes implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(CargoService $cargoService)
    {
        // Cargamos lotes con sus conceptos activos y su propietario
        $lotes = Lote::with(['conceptos', 'propietario'])
            ->where('activo', true)
            ->get();

        $mesActual = now()->month;
        $diaActual = now()->day;
        $procesados = 0;

        foreach ($lotes as $lote) {
            foreach ($lote->conceptos as $concepto) {
                Log::info("Evaluando Lote {$lote->numero} para concepto {$concepto->nombre}");

                if ($this->tocaCobrarEsteMes($concepto->periodicidad, $mesActual, $diaActual, $concepto->dia_cobro ?? 1)) {
                    try {
                        $cargoService->aplicarReglasYGenerarCargo($lote, $concepto);
                        $procesados++;
                    } catch (\Exception $e) {
                        Log::error("❌ ERROR CRÍTICO en Lote {$lote->numero}: " . $e->getMessage());
                    }
                }
            }
        }

        Log::info(" Automatización finalizada. Cargos generados con éxito: {$procesados}");
    }

    /**
     * Determina si corresponde realizar el cobro según la periodicidad, el mes y el día configurado.
     * Se asume que los ciclos inician en Enero (Mes 1).
     */
    private function tocaCobrarEsteMes($periodicidad, $mes, $diaActual = null, $diaCobro = null)
    {
        $diaActual = $diaActual ?? now()->day;
        $diaCobro = $diaCobro ?? 1;

        // Si el día actual no coincide con el día de cobro configurado, no genera cargo.
        if ((int) $diaActual !== (int) $diaCobro) {
            return false;
        }

        switch ($periodicidad) {
            case 'mensual':
                return true;

            case 'bimestral':
                return in_array($mes, [1, 3, 5, 7, 9, 11]);

            case 'trimestral':
                return in_array($mes, [1, 4, 7, 10]);

            case 'semestral':
                return in_array($mes, [1, 7]);

            case 'anual':
                return $mes === 1;

            case 'unico':
                return true;

            default:
                return false;
        }
    }
}
