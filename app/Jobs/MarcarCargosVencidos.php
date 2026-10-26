<?php

namespace App\Jobs;

use App\Models\Cargo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};

class MarcarCargosVencidos implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        // Actualización condicional atómica: nunca reabre un pago confirmado.
        Cargo::where('estatus', 'pendiente')->where('activo', true)
            ->whereDate('fecha_vencimiento', '<', today())->update(['estatus' => 'vencido']);
    }
}
