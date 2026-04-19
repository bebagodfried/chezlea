<?php

namespace app\UseCases;

use App\Interfaces\TokenRepositoryInterface;
use App\Interfaces\UserRepositoryInterface;
use Illuminate\Support\Facades\Hash;

class AuthLoginUseCase
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly TokenRepositoryInterface $tokenRepository,
        private readonly UserRepositoryInterface $userRepository,
    ) {
    }

    /**
     * @param string $identifier
     * @param string $password
     * @return AuthLoginResult
     */
    public function execute(string $identifier, string $password): AuthLoginResult
    {
        $user = $this->userRepository->findByUsername($identifier) ?? $this->userRepository->findByEmail($identifier);

        if (!$user || !Hash::check($password, $user->password)) {
            return new AuthLoginResult(success: false, errorMessage: __('auth.failed'));
        }

        $this->tokenRepository->revokeAllUserTokens($user);

        $accessExpiryAt     = now()->addMinutes(config('sanctum.ttl_access'));
        $refreshExpiryAt    = now()->addMinutes(config('sanctum.ttl_refresh'));
        $accessAbilities    = ['api:access'];
        $refreshAbilities   = ['api:refresh'];

        $accessToken = $this->tokenRepository->createToken(
            $user,
            "access_token:{$identifier}",
            $accessAbilities,
            $accessExpiryAt
        )->plainTextToken;

        $refreshToken = $this->tokenRepository->createToken(
            $user,
            "refresh_token:{$identifier}",
            $refreshAbilities,
            $refreshExpiryAt
        )->plainTextToken;

        return new AuthLoginResult(success: true, accessToken: $accessToken, refreshToken: $refreshToken, user: $user);
    }
}
