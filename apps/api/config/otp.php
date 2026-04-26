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
    'ttl_minutes'      => (int) config('auth.otp.ttl', 300) / 60,
    'allowed_attempts' => (int) env('OTP_ALLOWED_ATTENTS', 5),
    'warning_attempts' => (int) env('OTP_WARNING_ATTENTS', 3),
];
