<?php

return [
    // Shared durable database cache: scheduler and unique-job coordination.
    'coordination_store' => env('RECRUITMENT_COORDINATION_STORE', 'database'),
    'scheduler_enabled' => env('RECRUITMENT_SCHEDULER_ENABLED', false),
    // Opt-in, container-local scheduler liveness probe (not a business task).
    'scheduler_heartbeat' => env('RECRUITMENT_SCHEDULER_HEARTBEAT', false),
    'report_retention_days' => 7,
    'orphan_report_grace_hours' => 24,
    // Use an explicitly configured SMTP/provider transport for deployment.
    // Array is a safe local/test sink; avoid logging recipient addresses.
    'confirmation_mailer' => env('RECRUITMENT_CONFIRMATION_MAILER', 'array'),
];
