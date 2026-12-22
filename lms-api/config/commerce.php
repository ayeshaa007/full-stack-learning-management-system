<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Commerce
    |--------------------------------------------------------------------------
    |
    | The platform stores all monetary values as integer minor units (cents)
    | and records the ISO 4217 currency alongside every order and payment.
    |
    */

    'currency' => strtoupper((string) env('COMMERCE_CURRENCY', 'USD')),

    /*
    |--------------------------------------------------------------------------
    | Payment provider
    |--------------------------------------------------------------------------
    |
    | Only the clearly separated sandbox/test adapter is implemented in this
    | phase. Live payment providers are not enabled. The sandbox provider
    | requires a non-empty webhook secret; it never fabricates a successful
    | payment and only transitions payment state after a verified, signed
    | webhook event with matching amount, currency and reference.
    |
    */

    'payment_provider' => env('PAYMENT_PROVIDER', ''),

    'providers' => [
        'sandbox' => [
            'webhook_secret' => env('PAYMENT_SANDBOX_WEBHOOK_SECRET', ''),
            'webhook_tolerance' => (int) env('PAYMENT_SANDBOX_WEBHOOK_TOLERANCE', 300),
        ],
    ],

];
