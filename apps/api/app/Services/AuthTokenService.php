<?php

namespace App\Services;

use App\Interfaces\TokenRepositoryInterface;
use App\Models\User;

class AuthTokenService
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        //        private readonly TokenRepositoryInterface $tokenRepository
    ) {
    }

    public function createUserToken(User $user)
    {
        //        $username           = $user->username;
        //
        //        $accessExpiryAt     = now()->addMinutes(config('sanctum.ttl_access'));
        //        $refreshExpiryAt    = now()->addMinutes(config('sanctum.ttl_refresh'));
        //        $accessAbilities    = ['api:access'];
        //        $refreshAbilities   = ['api:refresh'];
        //
        //        $newAccessToken     = $this->tokenRepository->createToken(
        //            $user,
        //            "access_token:{$username}",
        //            $accessAbilities,
        //            $accessExpiryAt
        //        )->plainTextToken;
        //
        //        $newRefreshToken    = $this->tokenRepository->createToken(
        //            $user,
        //            "refresh_token:{$username}",
        //            $refreshAbilities,
        //            $refreshExpiryAt
        //        )->plainTextToken;
    }
}
