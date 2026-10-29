<?php

namespace App\Jobs;

use App\Models\Cargo;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\DB;

class MarcarCargosVencidos implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        // Excluir cargos inactivos, lotes inactivos o conceptos inactivos
        Cargo::where('estatus', 'pendiente')
            ->where('activo', true)
            ->whereHas('lote', fn ($q) => $q->where('activo', true))
            ->whereHas('conceptoPago', fn ($q) => $q->where('activo', true))
            ->whereDate('fecha_vencimiento', '<', today())
            ->whereDoesntHave('reporte', fn ($query) => $query->where('categoria', 'domicilio'))
            ->select('id')
            ->chunkById(100, function ($cargos) {
                foreach ($cargos as $seleccionado) {
                    DB::transaction(function () use ($seleccionado) {
                        // Bloqueo pesimista para evitar colisiones con pagos simultáneos
                        $cargo = Cargo::whereKey($seleccionado->id)->lockForUpdate()->first();

                        // Verificar estado y actividad dentro de la transacción
                        if (!$cargo || !$cargo->activo 
                            || !$cargo->lote?->activo 
                            || !$cargo->conceptoPago?->activo 
                            || $cargo->estatus !== 'pendiente') {
                            return;
                        }

                        // Verificar si existe un pago confirmado en curso
                        $tienePagoConfirmado = $cargo->pagos()
                            ->where('activo', true)
                            ->where('estatus', 'pagado')
                            ->exists();

                        if ($tienePagoConfirmado) {
                            $cargo->estatus = 'pagado';
                            $cargo->save();
                            return;
                        }

                        // Marcar como vencido únicamente si sigue pendiente y sin pago
                        $cargo->estatus = 'vencido';
                        $cargo->save();
                    }, 3);
                }
            });
    }
}
