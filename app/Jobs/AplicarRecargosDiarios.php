<?php

namespace App\Jobs;

use App\Models\Cargo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\DB;

class AplicarRecargosDiarios implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        Cargo::whereIn('estatus', ['pendiente', 'vencido'])->where('activo', true)
            ->whereDate('fecha_vencimiento', '<', today())
            ->whereDoesntHave('reporte', fn ($query) => $query->where('categoria', 'domicilio'))
            ->select('id')->chunkById(100, function ($cargos) {
                foreach ($cargos as $seleccionado) {
                    DB::transaction(function () use ($seleccionado) {
                        // Mismo bloqueo que los pagos: no se puede modificar un cargo ya confirmado.
                        $cargo = Cargo::whereKey($seleccionado->id)->lockForUpdate()->first();
                        if (!$cargo || !$cargo->activo || !in_array($cargo->estatus, ['pendiente', 'vencido'], true)
                            || !$cargo->fecha_vencimiento || $cargo->fecha_vencimiento->gte(today())
                            || $cargo->reporte?->categoria === 'domicilio') return;
                        if ($cargo->recargo_aplicado_hasta?->gte(today())) return;
                        $tarifa = (int) round((float) $cargo->conceptoPago?->recargo * 100);
                        if ($tarifa <= 0) return;
                        $recargo = (int) round((float) $cargo->monto_recargo * 100);
                        if ($cargo->recargo_aplicado_hasta && $cargo->recargo_aplicado_hasta->gt($cargo->fecha_vencimiento->copy()->startOfDay())) {
                            $dias = (int) $cargo->recargo_aplicado_hasta->copy()->startOfDay()->diffInDays(today());
                        } else {
                            $dias = (int) $cargo->fecha_vencimiento->copy()->startOfDay()->diffInDays(today());
                            // El recargo base ya cubre el primer día vencido.
                            if ($recargo > 0) $dias--;
                        }
                        $recargo += max(0, $dias) * $tarifa;
                        $cargo->monto_recargo = $recargo / 100;
                        $cargo->pago_total = ((int) round((float) $cargo->monto * 100) + $recargo) / 100;
                        $cargo->recargo_aplicado_hasta = today();
                        $cargo->estatus = 'vencido';
                        $cargo->save();
                    }, 3);
                }
            });
    }
}
