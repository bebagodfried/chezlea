<?php

namespace app\UseCases\Auth;

use App\Models\User;

readonly class LoginResult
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
