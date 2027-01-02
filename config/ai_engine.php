<?php
return [
    'enabled' => env('AIENGINE_ENABLED', false),
    'url' => env('AIENGINE_URL', 'http://127.0.0.1:8010'),
    'secret' => env('AIENGINE_SERVICE_SECRET'),
    'private_text' => env('AIENGINE_ALLOW_PRIVATE_TEXT', false),
    'documents' => env('AIENGINE_DOCUMENTS_ENABLED', false),
    'vectors' => env('AIENGINE_VECTORS_ENABLED', false),
];
