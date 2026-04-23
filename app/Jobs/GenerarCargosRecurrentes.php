<?php

namespace App\Jobs;

use App\Models\Lote;
use App\Services\CargoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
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
        $procesados = 0;

        foreach ($lotes as $lote) {
            foreach ($lote->conceptos as $concepto) {
                \Log::info("Evaluando Lote {$lote->numero} para concepto {$concepto->nombre}");

                if ($this->tocaCobrarEsteMes($concepto->periodicidad, $mesActual)) {
                    try {
                        $cargoService->aplicarReglasYGenerarCargo($lote, $concepto);
                        $procesados++;
                    } catch (\Exception $e) {
                        \Log::error("❌ ERROR CRÍTICO en Lote {$lote->numero}: " . $e->getMessage());
                    }
                }
            }
        }

        \Log::info("✅ Automatización finalizada. Cargos generados con éxito: {$procesados}");
    }

    /**
     * Determina si corresponde realizar el cobro según la periodicidad y el mes actual.
     * Se asume que los ciclos inician en Enero (Mes 1).
     */
    private function tocaCobrarEsteMes($periodicidad, $mes)
    {
        switch ($periodicidad) {
            case 'mensual':
                return true; // Se cobra todos los meses

            case 'bimestral':
                // Se cobra meses nones: 1, 3, 5, 7, 9, 11
                return ($mes % 2 !== 0);

            case 'trimestral':
                // Se cobra cada 3 meses: 1, 4, 7, 10
                return in_array($mes, [1, 4, 7, 10]);

            case 'semestral':
                // Se cobra cada 6 meses: 1 y 7
                return in_array($mes, [1, 7]);

            case 'anual':
                // Se cobra una vez al año: Enero (Mes 1)
                return ($mes === 1);

            case 'unico':
                // El cobro único se dispara la primera vez que el Job lo encuentra activo.
                // La desactivación la haremos en el Service para que no se repita.
                return true;

            default:
                return false;
        }
    }
}
