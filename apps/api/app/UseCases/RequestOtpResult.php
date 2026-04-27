<?php

declare(strict_types=1);

namespace App\UseCases;

class RequestOtpResult
{
    public function __construct(
        public bool $success,
        public ?string $otpToken = null,
        public ?string $message = null,
    ) {}
}
