<?php

namespace app\UseCases;

use App\Models\User;

readonly class AuthLoginResult
{
    public function __construct(
        public bool     $success,
        public ?string  $accessToken    = null,
        public ?string  $refreshToken   = null,
        public ?string  $errorMessage   = null,
        public ?User    $user           = null
    ) {
    }
}
