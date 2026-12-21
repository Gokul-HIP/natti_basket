<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Payment gateway
    |--------------------------------------------------------------------------
    |
    | Razorpay is the only runtime payment gateway across non-testing
    | environments. Automated PHPUnit tests in APP_ENV=testing may bind
    | SandboxPaymentGateway via in-memory test configuration.
    |
    | Preferred credential names: RAZORPAY_KEY_ID, RAZORPAY_KEY_SECRET,
    | RAZORPAY_WEBHOOK_SECRET. Aliases: RAZORPAY_KEY, RAZORPAY_SECRET.
    |
    */

    'gateway' => 'razorpay',

    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID', env('RAZORPAY_KEY')),
        'key_secret' => env('RAZORPAY_KEY_SECRET', env('RAZORPAY_SECRET')),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
        'base_url' => env('RAZORPAY_API_BASE', 'https://api.razorpay.com/v1'),
    ],

];
