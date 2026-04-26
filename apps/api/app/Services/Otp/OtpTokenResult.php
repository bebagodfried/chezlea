<?php

declare(strict_types=1);

namespace App\Services\Otp;

use Carbon\Carbon;

class OtpTokenResult
{
    public function __construct(
        public string $otpToken,
        public string $code,
        public Carbon $expiresAt,
    ) {}
}
