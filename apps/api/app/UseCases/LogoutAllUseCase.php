<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\TokenRepositoryInterface;
use App\Models\User;

readonly class LogoutAllUseCase
{
    public function __construct(
        private readonly TokenRepositoryInterface $tokenRepository,
    ) {}

    public function execute(User $user): void
    {
        $this->tokenRepository->revokeAllUserTokens($user);
    }
}
