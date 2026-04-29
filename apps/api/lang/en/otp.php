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

    'failed'  => 'The provided credentials do not match our records. :attempts attempts left.',
    'expired' => 'The provided Token not found or expired',
    'warning' => 'The provided Token will be locked, next :attempts failed attempt.',
    'revoked' => 'The provided credentials have been revoked.',
    'success' => 'The provided credentials have been successfully confirmed.',
    'invalid' => 'The provided credentials do not match our records.',

    'request' => [
        'failed' => 'Unable to send otp code.',
        'sent'   => 'Your otp sent.',
    ],
];
