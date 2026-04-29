<?php

declare(strict_types=1);

namespace App\Dto;

use App\Models\User;

readonly class AuthTokenResult
{
    public function __construct(
        public bool $success,
        public ?string $accessToken = null,
        public ?string $refreshToken = null,
        public ?string $errorMessage = null,
        public ?User $user = null,
    ) {}
}
