<?php

namespace App\Console\Commands;

use App\Services\ResidentReminderService;
use Illuminate\Console\Command;

class ProcessResidentReminders extends Command
{
    protected $signature = 'residentes:recordatorios';
    protected $description = 'Preparar recordatorios y despachar la bandeja persistente por lotes';

    public function handle(ResidentReminderService $service): int
    {
        if (!app()->environment('testing') && !in_array(config('queue.connections.'.config('reminders.connection').'.driver'), ['database', 'redis', 'sqs'], true)) {
            $this->error('Los recordatorios requieren una cola persistente: database, redis o sqs.');
            return self::FAILURE;
        }
        // Recover/dispatch old work before materializing new work so failures do not starve recovery.
        $service->recover();
        $sent = $service->dispatchReady();
        $prepared = $service->collectDue();
        $sent += $service->dispatchReady();
        $this->info("Preparados: {$prepared}. Despachados: {$sent}.");
        return self::SUCCESS;
    }
}
