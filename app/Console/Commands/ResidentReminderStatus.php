<?php

namespace App\Console\Commands;

use App\Models\{ReminderDelivery, ResidentItemState};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ResidentReminderStatus extends Command
{
    protected $signature = 'residentes:recordatorios-estado';
    protected $description = 'Métricas JSON y código de error ante atrasos o entregas agotadas';

    public function handle(): int
    {
        $cutoff = now()->subMinutes(config('reminders.alert_after_minutes'));
        $stats = [
            'overdue' => ResidentItemState::where('recordar_en', '<=', $cutoff)->count(),
            'delivery_backlog' => ReminderDelivery::whereIn('status', ['pending', 'processing'])->where('scheduled_at', '<=', $cutoff)->count(),
            'failed' => ReminderDelivery::where('status', 'failed')->count(),
            'expired_leases' => ReminderDelivery::where('status', 'processing')->where('available_at', '<=', now())->count(),
        ];
        $this->line(json_encode($stats, JSON_THROW_ON_ERROR));
        if (array_sum($stats)) {
            Log::error('reminders.health_degraded', $stats);
            return self::FAILURE;
        }
        return self::SUCCESS;
    }
}
