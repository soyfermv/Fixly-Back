<?php

namespace App\Console\Commands;

use App\Models\ReminderDelivery;
use Illuminate\Console\Command;

class PruneResidentReminders extends Command
{
    protected $signature = 'residentes:recordatorios-limpiar';
    protected $description = 'Limpiar entregas terminadas antiguas en lotes limitados';

    public function handle(): int
    {
        $deleted = 0;
        // Never prune failed rows: keep them for investigation and explicit retry.
        for ($i = 0; $i < 50; $i++) {
            $ids = ReminderDelivery::whereIn('status', ['sent', 'cancelled'])
                ->where('finished_at', '<', now()->subDays(config('reminders.retention_days')))->limit(200)->pluck('id');
            if ($ids->isEmpty()) break;
            $deleted += ReminderDelivery::whereIn('id', $ids)->delete();
        }
        $this->info("Entregas eliminadas: {$deleted}");
        return self::SUCCESS;
    }
}
