<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Payment gateway
    |--------------------------------------------------------------------------
    |
    | sandbox — local and automated tests.
    | razorpay — production. Production refuses sandbox and refuses to boot
    | the Razorpay gateway when key id or key secret is empty. Production also
    | requires RAZORPAY_WEBHOOK_SECRET.
    |
    | Preferred credential names: RAZORPAY_KEY_ID, RAZORPAY_KEY_SECRET,
    | RAZORPAY_WEBHOOK_SECRET. Aliases: RAZORPAY_KEY, RAZORPAY_SECRET.
    |
    */

    'gateway' => env('PAYMENT_GATEWAY', 'sandbox'),

    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID', env('RAZORPAY_KEY')),
        'key_secret' => env('RAZORPAY_KEY_SECRET', env('RAZORPAY_SECRET')),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
        'base_url' => env('RAZORPAY_API_BASE', 'https://api.razorpay.com/v1'),
    ],

];
