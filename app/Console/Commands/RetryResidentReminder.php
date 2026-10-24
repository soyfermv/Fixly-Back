<?php

namespace App\Console\Commands;

use App\Models\ReminderDelivery;
use Illuminate\Console\Command;

class RetryResidentReminder extends Command
{
    protected $signature = 'residentes:recordatorios-reintentar {id}';
    protected $description = 'Reactivar una entrega fallida sin duplicar la campana ni los dispositivos confirmados';

    public function handle(): int
    {
        $updated = ReminderDelivery::whereKey($this->argument('id'))->where('status', 'failed')->update([
            'status' => 'pending', 'attempts' => 0, 'available_at' => now(),
            'finished_at' => null, 'last_error' => null, 'lease_token' => null,
        ]);
        if (!$updated) { $this->error('No existe una entrega fallida con ese ID.'); return self::FAILURE; }
        $this->info('Entrega reactivada. Se validará nuevamente antes de enviarla.');
        return self::SUCCESS;
    }
}
