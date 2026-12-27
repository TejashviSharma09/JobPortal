<?php

use App\Http\Middleware\EnsureCurrentSanctumSession;
use Laravel\Sanctum\Sanctum;

return [
    'stateful' => array_filter(array_map('trim', explode(',', env('SANCTUM_STATEFUL_DOMAINS',
        'localhost,localhost:8000,127.0.0.1,127.0.0.1:8000'.Sanctum::currentApplicationUrlWithPort())))),
    'guard' => ['web'],
    'expiration' => 43200, // Max thirty days even if a token has no explicit expiry.
    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'jp_'),
    'middleware' => [
        'authenticate_session' => EnsureCurrentSanctumSession::class,
        'encrypt_cookies' => \Illuminate\Cookie\Middleware\EncryptCookies::class,
        'validate_csrf_token' => \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    ],
];
