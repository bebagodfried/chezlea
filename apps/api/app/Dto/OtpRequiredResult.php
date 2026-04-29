<?php

declare(strict_types=1);

namespace App\Dto;

class OtpRequiredResult
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        public bool $success,
        public string $otpToken,
        public string $message,
    ) {}
}
