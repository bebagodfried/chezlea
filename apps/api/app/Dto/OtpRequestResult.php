<?php

declare(strict_types=1);

namespace App\Dto;

readonly class OtpRequestResult
{
    public function __construct(
        public bool $success,
        public ?string $otpToken = null,
        public ?string $message = null,
    ) {}
}
