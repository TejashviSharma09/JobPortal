<?php
return [
    'embed_key' => env('GOOGLE_MAPS_EMBED_KEY'),
    'places_key' => env('GOOGLE_PLACES_KEY'),
    'reviews_enabled' => env('GOOGLE_REVIEWS_ENABLED', false),
    'daily_requests' => (int) env('GOOGLE_REVIEWS_DAILY_REQUESTS', 50),
];
