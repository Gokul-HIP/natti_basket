<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Customer terms version
    |--------------------------------------------------------------------------
    |
    | Recorded on public registration when the customer accepts terms.
    |
    */
    'terms_version' => env('NAATIBASKET_TERMS_VERSION', '1.0'),

    /*
    |--------------------------------------------------------------------------
    | Support chat sessions
    |--------------------------------------------------------------------------
    |
    | session_minutes:   length of a new chat session (server clock is authoritative).
    | extension_minutes: time added by one "Extend session" action by authorised staff.
    | expiring_minutes:  UI switches to the "expiring soon" state below this threshold.
    |
    */
    'admin_notifications' => [
        /*
        | Bell safety-net polling. New alerts arrive instantly over Reverb/Echo; the bell only re-checks every
        | poll_seconds while Echo is connected, and every fallback_poll_seconds while it is not. Polling pauses
        | while the tab is hidden and refreshes once when the tab is visible again.
        */
        'poll_seconds' => max(5, (int) env('ADMIN_NOTIFICATION_POLL_SECONDS', 45)),
        'fallback_poll_seconds' => max(5, (int) env('ADMIN_NOTIFICATION_FALLBACK_POLL_SECONDS', 15)),
    ],

    'support_chat' => [
        'session_minutes' => (int) env('SUPPORT_CHAT_SESSION_MINUTES', 60),
        'extension_minutes' => (int) env('SUPPORT_CHAT_EXTENSION_MINUTES', 30),
        'expiring_minutes' => (int) env('SUPPORT_CHAT_EXPIRING_MINUTES', 5),
    ],
];
