<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Exceptions\GravelException;
use App\Interfaces\TokenRepositoryInterface;
use App\Models\User;
use Symfony\Component\HttpFoundation\Response;

readonly class LogoutUseCase
{
    public function __construct(
        private readonly TokenRepositoryInterface $tokenRepository,
    ) {}

    /**
     * @throws GravelException
     */
    public function execute(User $user, string $accessToken): void
    {
        $personalAccessToken = $this->tokenRepository->findToken($accessToken);

        if ($personalAccessToken === null) {
            throw new GravelException(
                message : __('auth.failed'),
                code    : Response::HTTP_UNAUTHORIZED,
            );
        }

        if ($user->id !== $personalAccessToken->tokenable_id) {
            throw new GravelException(
                message : __('auth.failed'),
                code    : Response::HTTP_FORBIDDEN,
            );
        }

        $this->tokenRepository->deleteUserToken($user, $personalAccessToken);
    }
}
