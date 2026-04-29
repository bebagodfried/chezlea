<?php

declare(strict_types=1);

namespace App\Dto;

use Carbon\Carbon;

readonly class OtpTokenResult
{
    public function __construct(
        public string $otpToken,
        public string $code,
        public Carbon $expiresAt,
    ) {}
}
