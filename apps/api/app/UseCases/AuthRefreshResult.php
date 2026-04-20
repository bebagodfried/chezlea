<?php

declare(strict_types=1);

namespace app\UseCases;

use App\Models\User;

readonly class AuthRefreshResult
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        public bool $success,
        public ?string $accessToken = null,
        public ?string $refreshToken = null,
        public ?string $errorMessage = null,
        public ?User $user = null,
    ) {}
}
