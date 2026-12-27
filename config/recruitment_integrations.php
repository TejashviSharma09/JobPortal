<?php

return [
    'partner' => [
        'enabled' => env('RECRUITMENT_WEBHOOK_ENABLED', false),
        'company_id' => env('RECRUITMENT_WEBHOOK_COMPANY_ID'),
        'url' => env('RECRUITMENT_WEBHOOK_URL'),
        'outgoing_secret' => env('RECRUITMENT_WEBHOOK_OUTGOING_SECRET'),
        'incoming_secret' => env('RECRUITMENT_WEBHOOK_INCOMING_SECRET'),
    ],
    'calendar' => [
        'enabled' => env('GOOGLE_CALENDAR_ENABLED', false),
        'client_id' => env('GOOGLE_CALENDAR_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CALENDAR_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_CALENDAR_REDIRECT_URI', rtrim(env('APP_URL', 'http://localhost'), '/').'/security/calendar/callback'),
    ],
];
