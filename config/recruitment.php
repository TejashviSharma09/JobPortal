<?php

return [
    // Use an explicitly configured SMTP/provider transport for deployment.
    // Array is a safe local/test sink; avoid logging recipient addresses.
    'confirmation_mailer' => env('RECRUITMENT_CONFIRMATION_MAILER', 'array'),
];
