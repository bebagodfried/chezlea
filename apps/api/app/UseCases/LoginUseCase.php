<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\AuthTokenResult;
use App\Interfaces\TokenCreationServiceInterface;
use App\Interfaces\TokenRepositoryInterface;
use App\Interfaces\UserRepositoryInterface;
use Illuminate\Support\Facades\Hash;

readonly class LoginUseCase
{
    public function __construct(
        private readonly TokenCreationServiceInterface $tokenCreationService,
        private readonly TokenRepositoryInterface $tokenRepository,
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(string $identifier, string $password): AuthTokenResult
    {
        $user = $this->userRepository->findByIdentifier($identifier);

        if (! $user || ! Hash::check($password, $user->password)) {
            return new AuthTokenResult(
                success     : false,
                errorMessage: __('auth.failed'),
            );
        }

        if (! $user->active || $user->hasRole('cuisine')) {
            return new AuthTokenResult(
                success     : false,
                errorMessage: __('auth.inactive'),
            );
        }

        $this->tokenRepository->revokeAllUserTokens($user);

        $auth = $this->tokenCreationService->createNewTokenPair($user);

        return new AuthTokenResult(
            success     : true,
            accessToken : $auth->accessToken,
            refreshToken: $auth->refreshToken,
            user        : $user,
        );
    }
}
