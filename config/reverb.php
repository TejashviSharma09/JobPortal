<?php

// Hosts, not URL paths. Reject wildcards; set your actual application hostname(s).
$origins = array_values(array_filter(
    array_map('trim', explode(',', env('REVERB_ALLOWED_ORIGINS', 'localhost,127.0.0.1'))),
    fn ($host) => preg_match('/^[A-Za-z0-9.-]+$/D', $host) === 1,
));

return [
    'default' => 'reverb',
    'servers' => [
        'reverb' => [
            'host' => env('REVERB_SERVER_HOST', '127.0.0.1'),
            'port' => (int) env('REVERB_SERVER_PORT', 8080),
            'path' => '',
            'hostname' => env('REVERB_HOST', '127.0.0.1'),
            'options' => ['tls' => []],
            'max_request_size' => 10000,
            // Start with one process; use dedicated non-evictable Redis coordination
            // and a reviewed topology if horizontal scaling is needed later.
            'scaling' => [
                'enabled' => false,
                'channel' => 'jobportal:reverb',
                'server' => [],
            ],
            'pulse_ingest_interval' => 15,
            'telescope_ingest_interval' => 15,
        ],
    ],
    'apps' => [
        'provider' => 'config',
        'apps' => [
            [
                'key' => env('REVERB_APP_KEY'),
                'secret' => env('REVERB_APP_SECRET'),
                'app_id' => env('REVERB_APP_ID'),
                'options' => [
                    'host' => env('REVERB_HOST', '127.0.0.1'),
                    'port' => (int) env('REVERB_PORT', 8080),
                    'scheme' => env('REVERB_SCHEME', 'http'),
                    'useTLS' => env('REVERB_SCHEME', 'http') === 'https',
                ],
                'allowed_origins' => $origins,
                'ping_interval' => 60,
                'activity_timeout' => 30,
                'max_connections' => (int) env('REVERB_APP_MAX_CONNECTIONS', 500),
                'max_message_size' => 10000,
                'max_channels_per_connection' => 20,
                'accept_client_events_from' => 'none',
                'rate_limiting' => [
                    'enabled' => true,
                    'max_attempts' => 60,
                    'decay_seconds' => 60,
                    'terminate_on_limit' => true,
                ],
            ],
        ],
    ],
];
