<?php

return [

    /*
    |--------------------------------------------------------------------------
    | WhatsJet API
    |--------------------------------------------------------------------------
    |
    | Credentials live only in .env. The token is sent as a Bearer header and
    | must never be logged.
    |
    */

    'base_url' => rtrim((string) env('WHATSJET_BASE_URL', 'https://wa.codebliss.in/api'), '/'),

    'vendor_uid' => env('WHATSJET_VENDOR_UID'),

    'token' => env('WHATSJET_TOKEN'),

    'webhook_secret' => env('WHATSJET_WEBHOOK_SECRET'),

    'phone_number_id' => env('WHATSJET_PHONE_NUMBER_ID'),

    'timeout_seconds' => 10,

    /*
    |--------------------------------------------------------------------------
    | WhatsApp ordering
    |--------------------------------------------------------------------------
    */

    'greeting_keywords' => array_values(array_filter(array_map(
        static fn (string $keyword): string => mb_strtolower(trim($keyword)),
        explode(',', (string) env('WHATSJET_GREETING_KEYWORDS', 'hi,hii,hello,hey,order,start')),
    ))),

    'order_link_ttl_minutes' => 120,

    'order_link_rate_limit_minutes' => 2,

    'repeat_greeting_text' => 'Your order link was just sent. Please check the message above.',

    'order_cta' => [
        'header_text' => 'Naati Fresh',
        'body_text' => 'Welcome to Naati Fresh. Tap below to order fresh vegetables',
        'footer_text' => 'This link is valid for 2 hours.',
        'button_text' => 'Order now',
    ],

];
