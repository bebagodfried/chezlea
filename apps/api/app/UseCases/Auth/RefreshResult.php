<?php

namespace App\UseCases\Auth;

use App\Models\User;

class RefreshResult
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        public bool $success,
        public ?string $accessToken     = null,
        public ?string $refreshToken    = null,
        public ?string $errorMessage    = null,
        public ?User $user              = null,
    ) {
    }
}
