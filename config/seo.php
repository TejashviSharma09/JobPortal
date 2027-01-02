<?php

return [
    // Explicit opt-in. Never index staging or a second frontend accidentally.
    'indexable' => env('SEO_INDEXABLE', false),
    'frontend' => env('SEO_PUBLIC_FRONTEND', 'blade'),
    'origin' => env('SEO_PUBLIC_ORIGIN', env('APP_URL', 'http://localhost')),
    'hindi_listing_indexable' => env('SEO_HINDI_LISTING_INDEXABLE', false),
    'verification' => env('SEO_GOOGLE_VERIFICATION'),
    'indexing_enabled' => env('SEO_GOOGLE_INDEXING_ENABLED', false),
    'service_account_file' => env('SEO_GOOGLE_SERVICE_ACCOUNT_FILE'),
    'indexing_daily_quota' => (int) env('SEO_GOOGLE_INDEXING_DAILY_QUOTA', 150),
];
