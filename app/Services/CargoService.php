<?php

namespace App\Services;

use App\Models\Cargo;
use App\Models\Lote;
use App\Models\Bitacora;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CargoService
{
    public function aplicarReglasYGenerarCargo($lote, $concepto)
    {
        if (!$lote->activo) return;

        $propietarioPivot = $lote->propietario;

        if (!$propietarioPivot) {
            throw new \Exception("El lote no tiene un dueño activo (id_tipo_residente 1) asignado.");
        }

        $yaExiste = Cargo::where('id_lote', $lote->id)
            ->where('id_concepto_pago', $concepto->id)
            ->whereMonth('fecha_emision', now()->month)
            ->whereYear('fecha_emision', now()->year)
            ->exists();

        if ($yaExiste && $concepto->periodicidad !== 'unico') {
            Log::info("Cargo ya procesado anteriormente para Lote {$lote->numero}");
            return;
        }

        // Creación del Cargo
        $cargo = new Cargo();
        $cargo->id_lote            = $lote->id;
        $cargo->id_usuario         = $propietarioPivot->id_usuario;
        $cargo->id_fraccionamiento = $lote->id_fraccionamiento;
        $cargo->id_concepto_pago   = $concepto->id;
        $cargo->origen             = 'periodico'; 
        $cargo->monto              = $concepto->monto_base;
        $cargo->monto_recargo      = $concepto->recargo ?? 0;
        $cargo->fecha_emision      = now();
        $cargo->recalcularFechaVencimiento($concepto);
        $cargo->sincronizarEstatusPorVencimiento();
        $cargo->activo             = true;
        $cargo->save();

        Bitacora::registrar(1, "Cobro automático: {$concepto->nombre} - Lote {$lote->numero}", $lote->id_fraccionamiento);

        // Lógica para ÚNICO
        if ($concepto->periodicidad === 'unico') {
            $lote->conceptos()->updateExistingPivot($concepto->id, ['activo' => false]);
        }
    }
    // En app/Services/CargoService.php

    public function calcularAdeudo(Lote $lote): array
    {
        $totalCargos = $lote->cargos()
            ->where('activo', 1)
            ->sum('monto');

        $totalPagos = DB::table('pagos')
            ->join('cargos', 'pagos.id_cargo', '=', 'cargos.id')
            ->where('cargos.id_lote', $lote->id)
            ->where('pagos.activo', true)
            ->whereIn('pagos.estatus', ['pagado', 'pendiente', 'vencido'])
            ->sum('pagos.monto');

        $saldo = $totalCargos - $totalPagos;

        return [
            'total_cargos'    => $totalCargos,
            'total_pagos'     => $totalPagos,
            'saldo_pendiente' => $saldo,
            'tiene_adeudo'    => $saldo > 0,
        ];
    }

}
