<?php

declare(strict_types=1);

namespace App\Dto;

readonly class ChangePasswordResult
{
    public function __construct(
        public bool $success,
        public ?string $message = null,
    ) {}
}
