<?php

declare(strict_types=1);

namespace App\Dto;

readonly class EmailVerificationResult
{
    public function __construct(
        public bool $success,
        public string $message,
    ) {}
}
