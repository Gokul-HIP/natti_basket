<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Stateless WhatsApp order link key
    |--------------------------------------------------------------------------
    |
    | Base64-encoded 32 random bytes used with XChaCha20-Poly1305 AEAD to seal
    | stateless /m/{token} links. Generate one with:
    |
    |     php artisan whatsapp:make-link-key
    |
    | Never falls back to APP_KEY.
    |
    */

    'link_key' => env('WHATSAPP_LINK_KEY'),

    'link_ttl_minutes' => (int) env('WHATSAPP_LINK_TTL_MINUTES', 120),

];
