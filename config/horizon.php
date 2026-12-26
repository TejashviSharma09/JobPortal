<?php

return [
    'name' => env('HORIZON_NAME', 'JobPortal'),
    'domain' => env('HORIZON_DOMAIN'),
    'path' => env('HORIZON_PATH', 'horizon'),

    // Horizon creates its reserved "horizon" Redis connection from this.
    // Durable server, separate logical DB and Horizon-owned prefix.
    'use' => 'horizon_meta',
    'prefix' => env('HORIZON_PREFIX', 'jobportal:horizon:'),

    // Covers the SPA, JSON APIs and retry/monitoring mutation endpoints.
    'middleware' => ['web', 'auth', 'auth.session', 'verified', 'can:viewHorizon'],

    'waits' => [
        'redis:notifications' => 30,
        'redis:default' => 60,
        'redis:reports' => 120,
    ],

    // Minutes. Keep operational data bounded, especially on noeviction Redis.
    'trim' => [
        'recent' => 60,
        'pending' => 60,
        'completed' => 60,
        'recent_failed' => 1440,
        'failed' => 10080,
        'monitored' => 1440,
    ],

    'silenced' => [],
    'silenced_tags' => [],

    // 288 five-minute snapshots ≈ 24 hours.
    'metrics' => ['trim_snapshots' => ['job' => 288, 'queue' => 288]],
    'fast_termination' => false,
    'memory_limit' => 64,

    // Each named queue receives dedicated capacity; slow reports cannot
    // occupy notification workers. Job-specific tries/backoff override these.
    'defaults' => [
        'notifications-supervisor' => [
            'connection' => 'redis',
            'queue' => ['notifications'],
            'balance' => 'auto',
            'autoScalingStrategy' => 'time',
            'minProcesses' => 1,
            'maxProcesses' => 2,
            'balanceMaxShift' => 1,
            'balanceCooldown' => 3,
            'maxTime' => 3600,
            'maxJobs' => 500,
            'memory' => 128,
            'tries' => 5,
            'backoff' => 15,
            'timeout' => 75,
            'nice' => 0,
            'sleep' => 1,
        ],
        'default-supervisor' => [
            'connection' => 'redis',
            'queue' => ['default'],
            'balance' => 'simple',
            'maxProcesses' => 1,
            'maxTime' => 3600,
            'maxJobs' => 500,
            'memory' => 128,
            'tries' => 5,
            'backoff' => 15,
            'timeout' => 75,
            'nice' => 0,
            'sleep' => 1,
        ],
        'reports-supervisor' => [
            'connection' => 'redis',
            'queue' => ['reports'],
            'balance' => 'simple',
            'maxProcesses' => 1,
            'maxTime' => 3600,
            'maxJobs' => 100,
            'memory' => 128,
            'tries' => 5,
            'backoff' => 15,
            'timeout' => 75,
            'nice' => 5,
            'sleep' => 1,
        ],
    ],

    'environments' => [
        'local' => [
            'notifications-supervisor' => ['maxProcesses' => 2],
            'default-supervisor' => ['maxProcesses' => 1],
            'reports-supervisor' => ['maxProcesses' => 1],
        ],
        'staging' => [
            'notifications-supervisor' => ['maxProcesses' => 2],
            'default-supervisor' => ['maxProcesses' => 1],
            'reports-supervisor' => ['maxProcesses' => 1],
        ],
        'production' => [
            'notifications-supervisor' => ['maxProcesses' => 3],
            'default-supervisor' => ['maxProcesses' => 2],
            'reports-supervisor' => ['maxProcesses' => 1],
        ],
    ],

    'watch' => ['app', 'bootstrap', 'config/**/*.php', 'routes', 'composer.lock', 'composer.json', '.env'],
];
