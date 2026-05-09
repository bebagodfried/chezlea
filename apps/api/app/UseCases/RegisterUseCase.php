<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\AuthTokenResult;
use App\Enums\Role;
use App\Interfaces\TokenCreationServiceInterface;
use App\Interfaces\TokenRepositoryInterface;
use App\Interfaces\UserRepositoryInterface;

readonly class RegisterUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly TokenCreationServiceInterface $tokenCreationService,
        private readonly TokenRepositoryInterface $tokenRepository,
    ) {}

    public function execute(array $data): AuthTokenResult
    {
        $user = $this->userRepository->store($data);

        $user->assignRole(Role::User->value);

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
