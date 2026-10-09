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
            // El bloqueo del reporte y el índice único impiden duplicar su cargo.
            if (Cargo::where('id_reporte', $actual->id)->exists()) {
                return null;
            }
            $tipo = $actual->tipoReporte;
            if (!$tipo) {
                throw new \RuntimeException('No se encontró el tipo del reporte para generar su cargo.');
            }
            $cargo = new Cargo();
            $cargo->id_reporte = $actual->id;
            $cargo->id_usuario = $actual->id_usuario;
            $idLote = $actual->id_lote;
            if (!$idLote && $actual->id_usuario) {
                // Recuperar únicamente un lote activo del mismo fraccionamiento.
                $idLote = DB::table('lotes_usuarios')
                    ->join('lotes', 'lotes.id', '=', 'lotes_usuarios.id_lote')
                    ->where('lotes_usuarios.id_usuario', $actual->id_usuario)
                    ->where('lotes_usuarios.activo', 1)
                    ->where('lotes.id_fraccionamiento', $actual->id_fraccionamiento)
                    ->orderBy('lotes_usuarios.id')
                    ->value('lotes_usuarios.id_lote');
            }
            $cargo->id_lote = $idLote;
            $cargo->id_fraccionamiento = $actual->id_fraccionamiento;
            $cargo->id_concepto_pago = ConceptoPago::paraReportes($actual->id_fraccionamiento)->id;
            $cargo->origen = 'reporte';
            $cargo->monto = (float) $tipo->comision;
            $cargo->pago_total = $cargo->monto;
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
