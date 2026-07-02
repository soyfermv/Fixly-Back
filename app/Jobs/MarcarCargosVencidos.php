<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Cargo;
use Carbon\Carbon;

class MarcarCargosVencidos implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct()
    {
        //
    }

    public function handle(): void
    {
        // 1. Buscamos cargos 'pendiente' cuya fecha de vencimiento ya pasó de hoy
        $cargosExpirados = Cargo::where('estatus', 'pendiente')
            ->where('fecha_vencimiento', '<=', Carbon::now())
            ->get();

        foreach ($cargosExpirados as $cargo) {
            // 2. Si es la primera vez que se vence, pago_total hereda el monto base original
            if (is_null($cargo->pago_total) || $cargo->pago_total == 0) {
                $cargo->pago_total = $cargo->monto;
            }

            // 3. Cambiamos el estatus a vencido
            $cargo->estatus = 'vencido';
            $cargo->save();
        }
    }
}