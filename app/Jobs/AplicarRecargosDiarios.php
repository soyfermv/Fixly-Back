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
        // Excluir cargos inactivos, lotes inactivos o conceptos dados de baja
        Cargo::whereIn('estatus', ['pendiente', 'vencido'])
            ->where('activo', true)
            ->whereHas('lote', fn ($q) => $q->where('activo', true))
            ->whereHas('conceptoPago', fn ($q) => $q->where('activo', true))
            ->whereDate('fecha_vencimiento', '<', today())
            ->whereDoesntHave('reporte', fn ($query) => $query->where('categoria', 'domicilio'))
            ->select('id')->chunkById(100, function ($cargos) {
                foreach ($cargos as $seleccionado) {
                    DB::transaction(function () use ($seleccionado) {
                        $cargo = Cargo::whereKey($seleccionado->id)->lockForUpdate()->first();
                        
                        // Revalidar que el cargo, su lote y su concepto sigan activos en el bloqueo pesimista
                        if (!$cargo || !$cargo->activo 
                            || !$cargo->lote?->activo 
                            || !$cargo->conceptoPago?->activo
                            || !in_array($cargo->estatus, ['pendiente', 'vencido'], true)
                            || !$cargo->fecha_vencimiento || $cargo->fecha_vencimiento->gte(today())
                            || $cargo->reporte?->categoria === 'domicilio') return;

                        // Evitar aplicar dos veces el recargo de un mismo día
                        if ($cargo->recargo_aplicado_hasta && $cargo->recargo_aplicado_hasta->gte(today())) return;

                        // Diferenciar la tarifa diaria desde el concepto de pago
                        $tarifaDiaria = (int) round((float) ($cargo->conceptoPago?->recargo ?? 0) * 100);
                        if ($tarifaDiaria <= 0) return;

                        // Determinar la fecha base (recargo_aplicado_hasta si existe, o fecha_vencimiento)
                        $fechaVencimiento = $cargo->fecha_vencimiento->copy()->startOfDay();
                        $desdeFecha = $cargo->recargo_aplicado_hasta
                            ? $cargo->recargo_aplicado_hasta->copy()->startOfDay()->max($fechaVencimiento)
                            : $fechaVencimiento;
                        $recargoAcumulado = (int) round((float) $cargo->monto_recargo * 100);

                        // Recuperar días pendientes sin duplicar recargos ya aplicados
                        $diasPendientes = (int) $desdeFecha->diffInDays(today());
                        if ($recargoAcumulado > 0 && (!$cargo->recargo_aplicado_hasta || $cargo->recargo_aplicado_hasta->lte($fechaVencimiento))) {
                            $diasPendientes--;
                        }
                        if ($diasPendientes <= 0) return;

                        $recargoAcumulado += ($diasPendientes * $tarifaDiaria);

                        $montoBase = (int) round((float) $cargo->monto * 100);

                        $cargo->monto_recargo = $recargoAcumulado / 100;
                        $cargo->pago_total = ($montoBase + $recargoAcumulado) / 100;
                        $cargo->recargo_aplicado_hasta = today();
                        $cargo->estatus = 'vencido';
                        $cargo->save();
                    }, 3);
                }
            });
    }
}
