<?php

return [
    'connection' => env('REMINDERS_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'database')),
    'queue' => env('REMINDERS_QUEUE', 'reminders'),
    'batch_size' => 200,
    'max_per_run' => max(1, (int) env('REMINDERS_MAX_PER_RUN', 5000)),
    // Must exceed job timeout and queue retry_after. Also recovers lost broker messages.
    'lease_seconds' => 300,
    'max_attempts' => 8,
    'backoff' => [60, 120, 300, 600, 1800, 3600, 7200],
    'max_age_hours' => 24,
    'alert_after_minutes' => 5,
    'retention_days' => 30,
];
