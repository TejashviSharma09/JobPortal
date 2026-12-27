<?php

return [
    // Independent of CACHE_STORE (sessions and other framework cache consumers).
    'enabled' => env('RECRUITMENT_CACHE_ENABLED', false),
    'store' => 'redis',
    'catalogue_ttl' => 30,
    'related_ttl' => 30,
    'counts_ttl' => 60,
];
