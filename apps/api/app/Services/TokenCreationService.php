<?php

declare(strict_types=1);

namespace App\Services;

use App\Dto\TokenPairResult;
use App\Interfaces\TokenCreationServiceInterface;
use App\Interfaces\TokenRepositoryInterface;
use App\Models\User;

class TokenCreationService implements TokenCreationServiceInterface
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly TokenRepositoryInterface $tokenRepository,
    ) {}

    public function createNewTokenPair(User $user): TokenPairResult
    {
        $accessExpiryAt   = now()->addMinutes(config('sanctum.ttl_access'));
        $refreshExpiryAt  = now()->addMinutes(config('sanctum.ttl_refresh'));
        $accessAbilities  = ['api:access'];
        $refreshAbilities = ['api:refresh'];

        $identifier = $user->username;

        $accessToken = $this->tokenRepository->createToken(
            $user,
            "access_token:{$identifier}",
            $accessAbilities,
            $accessExpiryAt,
        )->plainTextToken;

        $refreshToken = $this->tokenRepository->createToken(
            $user,
            "refresh_token:{$identifier}",
            $refreshAbilities,
            $refreshExpiryAt,
        )->plainTextToken;

        return new TokenPairResult(accessToken: $accessToken, refreshToken: $refreshToken);
    }
}
