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

// -- Cargos Recurrentes --
// Se ejecuta cada día para validar el día de cobro configurado por concepto.
Schedule::job(new GenerarCargosRecurrentes)->dailyAt('00:00');
// Descomentar el de abajo y comentar el de arriba para probar cargos recurrentes cada minuto
// Schedule::job(new GenerarCargosRecurrentes)->everyMinute();

// -- Automatización de Vencimientos y Recargos --
// 1. Revisa y cambia el estatus a 'vencido' todos los días a la medianoche
Schedule::job(new MarcarCargosVencidos)->daily();

// 2. Aplica los recargos diarios acumulativos después de la medianoche
Schedule::job(new AplicarRecargosDiarios)->dailyAt('00:01');