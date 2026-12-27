<?php

return [
    'default' => env('PAYMENT_DEFAULT', 'stripe'),
    // One-time 30-day promotion; amounts are integer minor units, not floats.
    'days' => 30,
    'gateways' => [
        'stripe' => ['enabled' => env('STRIPE_ENABLED', false), 'secret' => env('STRIPE_SECRET'), 'webhook' => env('STRIPE_WEBHOOK_SECRET'), 'currency' => 'USD', 'amount' => (int) env('STRIPE_PROMOTION_AMOUNT', 999)],
        'paypal' => ['enabled' => env('PAYPAL_ENABLED', false), 'client' => env('PAYPAL_CLIENT_ID'), 'secret' => env('PAYPAL_CLIENT_SECRET'), 'webhook' => env('PAYPAL_WEBHOOK_ID'), 'sandbox' => env('PAYPAL_SANDBOX', true), 'currency' => 'USD', 'amount' => (int) env('PAYPAL_PROMOTION_AMOUNT', 999)],
        'razorpay' => ['enabled' => env('RAZORPAY_ENABLED', false), 'client' => env('RAZORPAY_KEY_ID'), 'secret' => env('RAZORPAY_KEY_SECRET'), 'webhook' => env('RAZORPAY_WEBHOOK_SECRET'), 'currency' => 'INR', 'amount' => (int) env('RAZORPAY_PROMOTION_AMOUNT', 79900)],
        'upi_qr' => ['enabled' => env('UPI_QR_ENABLED', false), 'client' => env('RAZORPAY_KEY_ID'), 'secret' => env('RAZORPAY_KEY_SECRET'), 'webhook' => env('RAZORPAY_WEBHOOK_SECRET'), 'currency' => 'INR', 'amount' => (int) env('RAZORPAY_PROMOTION_AMOUNT', 79900)],
    ],
];
