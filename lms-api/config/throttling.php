<?php

return [

    /*
    |--------------------------------------------------------------------------
    | API Rate Limits (requests per minute)
    |--------------------------------------------------------------------------
    |
    | Named limiters are registered in AppServiceProvider. Values are kept in
    | configuration so production deployments can tune them without code
    | changes, while tests can verify throttling deterministically.
    |
    */

    'auth_per_minute' => max(1, (int) env('THROTTLE_AUTH_PER_MINUTE', 10)),
    'public_per_minute' => max(1, (int) env('THROTTLE_PUBLIC_PER_MINUTE', 120)),
    'certificate_per_minute' => max(1, (int) env('THROTTLE_CERTIFICATE_PER_MINUTE', 60)),
    'webhook_per_minute' => max(1, (int) env('THROTTLE_WEBHOOK_PER_MINUTE', 120)),
    'authenticated_per_minute' => max(1, (int) env('THROTTLE_AUTHENTICATED_PER_MINUTE', 120)),

];
