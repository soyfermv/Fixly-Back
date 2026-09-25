<?php

namespace App\Services;

use App\Models\Cargo;
use App\Models\ConceptoPago;
use App\Models\Reporte;
use Illuminate\Support\Facades\DB;

class CargoReporteService
{
    public function generar(Reporte $reporte): ?Cargo
    {
        return DB::transaction(function () use ($reporte) {
            $actual = Reporte::whereKey($reporte->id)->lockForUpdate()->firstOrFail();
            // Solo cuenta la imagen del reporte original, nunca las de sus seguimientos.
            if ($actual->estatus !== 'resuelto' || !filled($actual->imagen)) {
                return null;
            }
            $tipo = $actual->tipoReporte;
            if (!$tipo) {
                throw new \RuntimeException('No se encontró el tipo del reporte para generar su cargo.');
            }
            $cargo = new Cargo();
            $cargo->id_usuario = $actual->id_usuario;
            $cargo->id_lote = $actual->id_lote;
            $cargo->id_fraccionamiento = $actual->id_fraccionamiento;
            $cargo->id_concepto_pago = ConceptoPago::paraReportes($actual->id_fraccionamiento)->id;
            $cargo->origen = 'reporte';
            $cargo->monto = (float) $tipo->comision;
            $cargo->monto_recargo = (float) ($tipo->recargo ?? 0);
            $cargo->fecha_emision = now();
            $cargo->fecha_vencimiento = now()->addDays((int) ($tipo->dias_vencimiento ?? 15))->toDateString();
            $cargo->estatus = 'pendiente';
            $cargo->activo = true;
            $cargo->save();
            return $cargo;
        });
    }
}
