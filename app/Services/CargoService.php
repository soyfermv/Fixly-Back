<?php

namespace App\Services;

use App\Models\Cargo;
use App\Models\Lote;
use App\Models\Bitacora;
use Carbon\Carbon;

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
            \Log::info("Cargo ya procesado anteriormente para Lote {$lote->numero}");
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
        $cargo->fecha_vencimiento  = now()->addDays($concepto->dias_gracia ?? 15);
        $cargo->estatus            = 'pendiente';
        $cargo->activo             = true;
        $cargo->save();

        Bitacora::registrar(1, "Cobro automático: {$concepto->nombre} - Lote {$lote->numero}", $lote->id_fraccionamiento);

        // Lógica para ÚNICO
        if ($concepto->periodicidad === 'unico') {
            $lote->conceptos()->updateExistingPivot($concepto->id, ['activo' => false]);
        }
    }
}
