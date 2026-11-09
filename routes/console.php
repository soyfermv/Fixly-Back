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
Schedule::job(new GenerarCargosRecurrentes)->dailyAt('00:00')->withoutOverlapping(10);

// -- Automatización de Vencimientos y Recargos --
// 1. Revisa y cambia el estatus a 'vencido' a la medianoche
Schedule::job(new MarcarCargosVencidos)->dailyAt('00:00')->withoutOverlapping(10);

// 2. Aplica los recargos diarios acumulativos después de marcar vencimientos
Schedule::job(new AplicarRecargosDiarios)->dailyAt('00:01')->withoutOverlapping(10);

// -- Comandos de Recordatorios --
Schedule::command('residentes:recordatorios')->everyMinute()->withoutOverlapping(2);
Schedule::command('residentes:recordatorios-estado')->everyFiveMinutes()->withoutOverlapping(2);
Schedule::command('residentes:recordatorios-limpiar')->dailyAt('03:00')->withoutOverlapping(10);
