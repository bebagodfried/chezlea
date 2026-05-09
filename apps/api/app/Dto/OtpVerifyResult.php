<?php

declare(strict_types=1);

namespace App\Dto;

readonly class OtpVerifyResult
{
    public function __construct(
        public bool $success,
        public string $message,
        public ?int $userId = null,
    ) {}
}
