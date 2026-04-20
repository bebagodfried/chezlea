<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\TokenRepositoryInterface;
use App\Models\User;

class SessionUseCase
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly TokenRepositoryInterface $tokenRepository,
    ) {}

    public function execute(User $user): array
    {
        $tokens   = $this->tokenRepository->findAllTokens($user);
        $sessions = [];

        foreach ($tokens as $token) {
            $sessions[] = new SessionResult(
                id          : $token->id,
                name        : $token->name,
                abilities   : $token->abilities ?? [],
                last_used_at: $token->last_used_at,
                expires_at  : $token->expires_at,
                created_at  : $token->created_at,
            );
        }

        return $sessions;
    }
}
