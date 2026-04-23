<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use App\Jobs\GenerarCargosRecurrentes;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new GenerarCargosRecurrentes)->monthlyOn(1, '00:00');
// Descomentar el de abajo y comentar el de arriba para probar cargos recurrentes cada minuto
// Schedule::job(new GenerarCargosRecurrentes)->everyMinute();