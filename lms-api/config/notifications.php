<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Optional Email Notifications
    |--------------------------------------------------------------------------
    |
    | In-app notifications are always persisted immediately through Laravel's
    | database notification channel. Email delivery is strictly opt-in: it
    | requires NOTIFICATIONS_EMAIL_ENABLED=true AND an actually configured mail
    | transport (not the default "log" / "array" / "null" mailers). If email is
    | not configured, no delivery is attempted and nothing is claimed as sent.
    |
    */

    'email' => [
        'enabled' => (bool) env('NOTIFICATIONS_EMAIL_ENABLED', false),

        // When true, email delivery is dispatched to Laravel's configured
        // queue (QUEUE_CONNECTION) instead of running inline with the request.
        // In-app notifications remain synchronous either way.
        'queue' => (bool) env('NOTIFICATIONS_EMAIL_QUEUE', false),
    ],

    'frontend_url' => rtrim((string) env('FRONTEND_URL', 'http://localhost:5173'), '/'),

];
