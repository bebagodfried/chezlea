<?php

declare(strict_types=1);

namespace App\Dto;

readonly class ForgetPasswordResult
{
    public function __construct(
        public bool $success,
        public ?string $message = null,
        public ?string $errorMessage = null,
    ) {}
}
