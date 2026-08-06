<?php

declare(strict_types=1);

namespace App\Dto;

readonly class VerifyOtpForPasswordResetResult
{
    public function __construct(
        public bool $success,
        public string $message,
        public ?string $resetToken = null,
    ) {}
}
