<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Exceptions\GravelException;
use App\Interfaces\TokenRepositoryInterface;
use App\Models\User;
use Symfony\Component\HttpFoundation\Response;

readonly class RevokeSessionUseCase
{
    public function __construct(
        private readonly TokenRepositoryInterface $tokenRepository,
    ) {}

    /**
     * @throws GravelException
     */
    public function execute(User $user, int $sessionId): void
    {
        $token = $this->tokenRepository->findTokenById($sessionId);

        if ($token === null) {
            throw new GravelException(
                message: __('auth.failed'),
                code   : Response::HTTP_NOT_FOUND,
            );
        }

        if ($token->tokenable_id !== $user->id) {
            throw new GravelException(
                message: __('auth.failed'),
                code   : Response::HTTP_FORBIDDEN,
            );
        }

        $this->tokenRepository->deleteUserToken($user, $token);
    }
}
