<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\AuthTokenResult;
use App\Interfaces\TokenCreationServiceInterface;
use App\Interfaces\TokenRepositoryInterface;
use App\Models\User;
use Illuminate\Validation\UnauthorizedException;
use Symfony\Component\Finder\Exception\AccessDeniedException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

class RefreshTokenUseCase
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly TokenRepositoryInterface $tokenRepository,
        private readonly TokenCreationServiceInterface $tokenCreationService,
    ) {}

    public function execute(User $user, string $refreshToken): AuthTokenResult
    {
        if (empty($refreshToken)) {
            throw new UnprocessableEntityHttpException(__('validation.required', ['attribute' => 'refresh_token']));
        }

        $currentRefreshToken = $this->tokenRepository->findToken($refreshToken);

        if ($currentRefreshToken === null) {
            throw new UnauthorizedException(__('auth.failed'));
        }

        $tokenHasRefreshAbilities = in_array('api:refresh', $currentRefreshToken->abilities, true);

        if (! $tokenHasRefreshAbilities) {
            throw new AccessDeniedException(__('auth.failed'));
        }

        $username              = $currentRefreshToken->name;
        $isExpiredRefreshToken = $currentRefreshToken->expires_at->isPast();

        if ($isExpiredRefreshToken) {
            throw new UnauthorizedException(__('auth.failed'));
        }

        if ($currentRefreshToken->tokenable_id !== $user->id) {
            throw new AccessDeniedException(__('auth.failed'));
        }

        $this->tokenRepository->deleteUserToken($user, $currentRefreshToken);

        $auth = $this->tokenCreationService->createNewTokenPair($user);

        return new AuthTokenResult(
            success: true,
            accessToken: $auth->accessToken,
            refreshToken: $auth->refreshToken,
            user: $user,
        );
    }
}
