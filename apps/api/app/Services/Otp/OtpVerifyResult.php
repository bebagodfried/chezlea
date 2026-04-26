<?php

declare(strict_types=1);

namespace App\Services\Otp;

class OtpVerifyResult
{
    public function __construct(
        public bool $success,
        public string $message,
    ) {}
}
