<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | OTP
    |--------------------------------------------------------------------------
    |
    | ...
    |
    */

    'ttl_seconds'      => (int) env('OTP_TTL', 300),
    'ttl_minutes'      => (int) ceil(env('OTP_TTL', 300) / 60),
    'allowed_attempts' => (int) env('OTP_ALLOWED_ATTEMPTS', 5),
    'warning_attempts' => (int) env('OTP_WARNING_ATTEMPTS', 3),
];
