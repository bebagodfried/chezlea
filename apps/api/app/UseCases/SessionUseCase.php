<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\SessionResult;
use App\Interfaces\TokenRepositoryInterface;
use App\Models\User;
use Illuminate\Support\Collection;

class SessionUseCase
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly TokenRepositoryInterface $tokenRepository,
    ) {}

    public function execute(User $user): Collection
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

        return collect($sessions);
    }
}
