<?php

declare(strict_types=1);

namespace App\Dto;

readonly class OtpRequiredResult
{
    public function __construct(
        public bool $success,
        public string $otpToken,
        public string $message,
    ) {}
}
