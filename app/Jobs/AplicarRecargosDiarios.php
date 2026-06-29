<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Cargo;

class AplicarRecargosDiarios implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct()
    {
        //
    }

    public function handle(): void
    {
        // 1. Buscamos todos los cargos que ya estén marcados como 'vencido'
        $cargosVencidos = Cargo::where('estatus', 'vencido')->get();

        foreach ($cargosVencidos as $cargo) {
            // Obtener el concepto de pago para saber de cuánto es la penalización diaria
            $concepto = $cargo->conceptoPago; 

            if ($concepto && $concepto->recargo > 0) {
                // 2. Si por seguridad pago_total viene nulo, lo inicializamos con el monto
                if (is_null($cargo->pago_total) || $cargo->pago_total == 0) {
                    $cargo->pago_total = $cargo->monto;
                }

                // 3. Suma acumulativa diaria al pago_total
                $cargo->pago_total += $concepto->recargo;

                // 4. Acumulamos el recargo aquí para que se refleje en tu vista
                $cargo->monto_recargo += $concepto->recargo;
                
                $cargo->save();
            }
        }
    }
}