<?php

declare(strict_types=1);

namespace App\Services;

use App\Dto\TokenPairResult;
use App\Interfaces\TokenCreationServiceInterface;
use App\Interfaces\TokenRepositoryInterface;
use App\Models\User;

class TokenCreationService implements TokenCreationServiceInterface
{
    public function __construct(
        private readonly TokenRepositoryInterface $tokenRepository,
    ) {}

    public function createNewTokenPair(User $user): TokenPairResult
    {
        throw_if($user->hasRole('cuisine'), \Illuminate\Auth\Access\AuthorizationException::class, 'Le profil Cuisine est désactivé.');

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
