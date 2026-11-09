<?php

namespace App\Services;

use App\Models\Cargo;
use App\Models\Lote;
use App\Models\Bitacora;
use App\Models\ConceptoPago;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CargoService
{
    public function aplicarReglasYGenerarCargo($lote, $concepto, ?\Carbon\CarbonInterface $fechaCiclo = null)
    {
        try {
            return DB::transaction(function () use ($lote, $concepto, $fechaCiclo) {
                $concepto = ConceptoPago::whereKey($concepto->id)->lockForUpdate()->firstOrFail();
                $lote = Lote::whereKey($lote->id)->lockForUpdate()->firstOrFail();

                // 1. Validar que Lote y Concepto estén activos
                if (!$lote->activo || !$concepto->activo) return null;
                if ($concepto->es_automatico_reporte) return null;

                // 2. Validar pertenencia al mismo fraccionamiento
                abort_unless((int) $lote->id_fraccionamiento === (int) $concepto->id_fraccionamiento, 422, 'El concepto no pertenece al fraccionamiento del lote.');

                // 3. Validar que la asignación pivot entre Lote y Concepto esté activa
                $pivot = $lote->conceptos()->whereKey($concepto->id)->first()?->pivot;
                if (!$pivot || (isset($pivot->activo) && !$pivot->activo)) return null;

                // 4. Validar que el lote tenga un propietario residente activo en el mismo fraccionamiento
                $propietarioPivot = $lote->propietario()->whereHas('usuario', fn ($q) => $q
                    ->where('activo', true)->where('id_rol', 2)->where('id_fraccionamiento', $lote->id_fraccionamiento))->first();

                if (!$propietarioPivot) {
                    Log::warning('Cobro omitido: lote sin propietario residente activo.', ['lote_id' => $lote->id]);
                    return null;
                }

                $vencimiento = Cargo::calcularFechaVencimiento($fechaCiclo ?? now(), $concepto);
                $periodo = $vencimiento->copy()->subDays((int) $concepto->dias_gracia)->startOfMonth();

                $yaExiste = Cargo::where('id_lote', $lote->id)
                    ->where('id_concepto_pago', $concepto->id)
                    ->where(function ($q) use ($vencimiento, $periodo, $fechaCiclo) {
                        $q->whereDate('periodo_cobro', $periodo->toDateString())
                            ->orWhereDate('fecha_vencimiento', $vencimiento->toDateString());
                        if (!$fechaCiclo) $q->orWhere(fn ($mes) => $mes->whereMonth('fecha_emision', now()->month)->whereYear('fecha_emision', now()->year));
                    })
                    ->exists();

                if ($yaExiste && $concepto->periodicidad !== 'unico') {
                    Log::info("Cargo ya procesado anteriormente para Lote {$lote->numero}");
                    return null;
                }

                // Creación del Cargo (El recargo inicial es 0.00 hasta que el cargo venza)
                $cargo = new Cargo();
                $cargo->id_lote            = $lote->id;
                $cargo->id_usuario         = $propietarioPivot->id_usuario;
                $cargo->id_fraccionamiento = $lote->id_fraccionamiento;
                $cargo->id_concepto_pago   = $concepto->id;
                $cargo->origen             = 'periodico';
                $cargo->monto              = $concepto->monto_base;
                $cargo->pago_total         = $concepto->monto_base;
                $cargo->monto_recargo      = 0.00;
                $cargo->fecha_emision      = now();
                $cargo->fecha_vencimiento = $vencimiento;
                $cargo->periodo_cobro      = $concepto->periodicidad === 'unico' ? null : $periodo;
                $cargo->sincronizarEstatusPorVencimiento();
                $cargo->activo             = true;
                $cargo->save();

                \App\Models\Notificacion::crearDePago($cargo->id_usuario, $concepto->nombre, (float) $cargo->monto);

                // Bitácora sin sesión HTTP ($idUsuario = null)
                Bitacora::registrar(
                    1,
                    "Cobro automático: {$concepto->nombre} - Lote {$lote->numero}",
                    $lote->id_fraccionamiento,
                    $propietarioPivot->id_usuario
                );

                // Lógica para ÚNICO: desactivar pivot tras la generación del cargo
                if ($concepto->periodicidad === 'unico') {
                    $lote->conceptos()->updateExistingPivot($concepto->id, ['activo' => false]);
                }
                return $cargo;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            Log::info("Intento de cargo duplicado capturado por restricción única en BD para Lote {$lote->numero}");
            return null;
        }
    }

    public function calcularAdeudo(Lote $lote, ?int $usuarioId = null): array
    {
        $cargos = $lote->cargos()->where('id_fraccionamiento', $lote->id_fraccionamiento)
            ->where('activo', true)->whereIn('estatus', ['pendiente', 'vencido', 'pagado'])
            ->when($usuarioId !== null, fn ($query) => $query->where('id_usuario', $usuarioId))
            ->with('pagos')->get();

        $cobrado = 0; 
        $pagado = 0;

        foreach ($cargos as $cargo) {
            $cobrado += (int) round((float) $cargo->total_a_pagar * 100);
            foreach ($cargo->pagos as $pago) {
                if ($pago->activo && $pago->estatus === 'pagado' && (int) $pago->id_usuario === (int) $cargo->id_usuario
                    && (int) $pago->id_fraccionamiento === (int) $cargo->id_fraccionamiento) {
                    $pagado += (int) round((float) $pago->monto * 100);
                }
            }
        }

        $saldo = max(0, $cobrado - $pagado);

        return [
            'total_cargos'    => $cobrado / 100,
            'total_pagos'     => $pagado / 100,
            'saldo_pendiente' => $saldo / 100,
            'tiene_adeudo'    => $saldo > 0
        ];
    }
}
