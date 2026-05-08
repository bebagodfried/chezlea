<?php

declare(strict_types=1);

return [
    'failed'   => 'The provided credentials do not match our records. :attempts attempts left.',
    'expired'  => 'The provided Token not found or expired',
    'warning'  => 'The provided Token will be locked, next :attempts failed attempt.',
    'revoked'  => 'The provided credentials have been revoked.',
    'success'  => 'The provided credentials have been successfully confirmed.',
    'invalid'  => 'The verification credentials do not match our records.',
    'verified' => 'OTP verified successfully. You can now reset your password.',

    'request' => [
        'failed' => 'Unable to send your verification code.',
        'sent'   => 'A verification code has been sent to :email.',
    ],
];
