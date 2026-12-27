<?php

return [
    'driver' => env('SCOUT_DRIVER', 'database'),
    'prefix' => env('SCOUT_PREFIX', 'jobportal_'),
    // Only our ID-only synchronization job writes the external index.
    'queue' => false,
    'after_commit' => true,
    'soft_delete' => false,
    'meilisearch' => [
        'host' => env('MEILISEARCH_HOST', 'http://127.0.0.1:7700'),
        'key' => env('MEILISEARCH_KEY'),
        'index-settings' => [
            \App\Models\Job::class => [
                'searchableAttributes' => ['title', 'description'],
                'displayedAttributes' => ['id'],
            ],
        ],
    ],
];
