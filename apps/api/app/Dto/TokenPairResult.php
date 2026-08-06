<?php

declare(strict_types=1);

namespace App\Dto;

readonly class TokenPairResult
{
    public function __construct(
        public string $accessToken,
        public string $refreshToken,
    ) {}
}
