<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use App\Jobs\GenerarCargosRecurrentes;
use App\Jobs\MarcarCargosVencidos;
use App\Jobs\AplicarRecargosDiarios;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ── Cargos Recurrentes (Ya existente) ──
Schedule::job(new GenerarCargosRecurrentes)->monthlyOn(1, '00:00');
// Descomentar el de abajo y comentar el de arriba para probar cargos recurrentes cada minuto
// Schedule::job(new GenerarCargosRecurrentes)->everyMinute();

// ── Automatización de Vencimientos y Recargos (Nuevos) ──
// 1. Revisa y cambia el estatus a 'vencido' todos los días a la medianoche
Schedule::job(new MarcarCargosVencidos)->daily();

// 2. Aplica los recargos diarios acumulativos 10 minutos después de la medianoche
Schedule::job(new AplicarRecargosDiarios)->dailyAt('00:10');