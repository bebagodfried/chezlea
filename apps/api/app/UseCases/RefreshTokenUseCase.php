<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\AuthTokenResult;
use App\Exceptions\GravelException;
use App\Interfaces\TokenCreationServiceInterface;
use App\Interfaces\TokenRepositoryInterface;
use App\Models\User;
use Symfony\Component\HttpFoundation\Response;

readonly class RefreshTokenUseCase
{
    public function __construct(
        private readonly TokenCreationServiceInterface $tokenCreationService,
        private readonly TokenRepositoryInterface $tokenRepository,
    ) {}

    /**
     * @throws GravelException
     */
    public function execute(User $user, string $refreshToken): AuthTokenResult
    {
        if (empty($refreshToken)) {
            throw new GravelException(
                message : __('validation.required', ['attribute' => 'refresh_token']),
                code    : Response::HTTP_BAD_REQUEST,
            );
        }

        $currentRefreshToken = $this->tokenRepository->findToken($refreshToken);

        if ($currentRefreshToken === null) {
            throw new GravelException(
                message : __('auth.failed'),
                code    : Response::HTTP_UNAUTHORIZED,
            );
        }

        $tokenHasRefreshAbilities = in_array('api:refresh', $currentRefreshToken->abilities, true);

        if (! $tokenHasRefreshAbilities) {
            throw new GravelException(
                message : __('auth.failed'),
                code    : Response::HTTP_UNAUTHORIZED,
            );
        }

        $username              = $currentRefreshToken->name;
        $isExpiredRefreshToken = $currentRefreshToken->expires_at->isPast();

        if ($isExpiredRefreshToken) {
            throw new GravelException(
                message : __('auth.failed'),
                code    : Response::HTTP_UNAUTHORIZED,
            );
        }

        if ($currentRefreshToken->tokenable_id !== $user->id) {
            throw new GravelException(
                message : __('auth.failed'),
                code    : Response::HTTP_UNAUTHORIZED,
            );
        }

        if (! $user->active || $user->hasRole('cuisine')) {
            throw new GravelException(
                message : __('auth.failed'),
                code    : Response::HTTP_UNAUTHORIZED,
            );
        }

        $this->tokenRepository->deleteUserToken($user, $currentRefreshToken);

        $auth = $this->tokenCreationService->createNewTokenPair($user);

        return new AuthTokenResult(
            success     : true,
            accessToken : $auth->accessToken,
            refreshToken: $auth->refreshToken,
            user        : $user,
        );
    }
}
