<?php

declare(strict_types=1);

namespace App\Services;

class TokenPair
{
    public function __construct(
        public string $accessToken,
        public string $refreshToken,
    ) {}
}
