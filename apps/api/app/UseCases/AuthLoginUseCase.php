<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\UserRepositoryInterface;
use App\Services\TokenCreationService;
use Illuminate\Support\Facades\Hash;

class AuthLoginUseCase
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly TokenCreationService    $tokenCreationService,
    ) {}

    public function execute(string $identifier, string $password): AuthLoginResult
    {
        $user = $this->userRepository->findByUsername($identifier) ?? $this->userRepository->findByEmail($identifier);

        if (! $user || ! Hash::check($password, $user->password)) {
            return new AuthLoginResult(success: false, errorMessage: __('auth.failed'));
        }

        $auth = $this->tokenCreationService->createNewTokenPair($user);

        return new AuthLoginResult(
            success: true,
            accessToken: $auth->accessToken,
            refreshToken: $auth->refreshToken,
            user: $user,
        );
    }
}
