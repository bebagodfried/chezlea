<?php

namespace app\UseCases;

use App\Interfaces\TokenRepositoryInterface;
use App\Models\User;
use Illuminate\Validation\UnauthorizedException;
use Symfony\Component\Finder\Exception\AccessDeniedException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class AuthRefreshTokenUseCase
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly TokenRepositoryInterface $tokenRepository,
    ) {
    }

    public function execute(User $user, string $refreshToken): AuthRefreshResult
    {
        if (empty($refreshToken)) {
            throw new UnprocessableEntityHttpException(__('validation.required', ['attribute' => 'refresh_token']));
        }

        $currentRefreshToken = $this->tokenRepository->findToken($refreshToken);

        if ($currentRefreshToken === null) {
            throw new UnauthorizedException(__('auth.failed'));
        }

        $tokenHasRefreshAbilities = in_array('api:refresh', $currentRefreshToken->abilities, true);

        if (!$tokenHasRefreshAbilities) {
            throw new AccessDeniedException(__('auth.failed'));
        }

        $username               = $currentRefreshToken->name;
        $isExpiredRefreshToken  = $currentRefreshToken->expires_at->isPast();

        if ($isExpiredRefreshToken) {
            throw new UnauthorizedException(__('auth.failed'));
        }

        if ($currentRefreshToken->tokenable_id !== $user->id) {
            throw new AccessDeniedException(__('auth.failed'));
        }

        $this->tokenRepository->deleteUserToken($user, $currentRefreshToken);

        $accessExpiryAt         = now()->addMinutes(config('sanctum.ttl_access'));
        $refreshExpiryAt        = now()->addMinutes(config('sanctum.ttl_refresh'));
        $accessAbilities        = ['api:access'];
        $refreshAbilities       = ['api:refresh'];

        $newAccessToken = $this->tokenRepository->createToken(
            $user,
            "access_token:{$username}",
            $accessAbilities,
            $accessExpiryAt
        )->plainTextToken;
        $newRefreshToken = $this->tokenRepository->createToken(
            $user,
            "refresh_token:{$username}",
            $refreshAbilities,
            $refreshExpiryAt
        )->plainTextToken;

        return new AuthRefreshResult(success: true, accessToken: $newAccessToken, refreshToken: $newRefreshToken, user: $user);
    }
}
