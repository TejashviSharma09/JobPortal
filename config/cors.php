<?php

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie', 'auth', 'two-factor-challenge', 'logout'],
    'allowed_methods' => ['GET', 'POST', 'DELETE', 'OPTIONS'],
    'allowed_origins' => array_values(array_filter(array_map('trim', explode(',', env('SPA_ALLOWED_ORIGINS', ''))))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-XSRF-TOKEN', 'X-CSRF-TOKEN', 'X-Requested-With', 'Idempotency-Key'],
    'exposed_headers' => ['Idempotency-Replayed', 'Retry-After'],
    'max_age' => 600,
    'supports_credentials' => true,
];
