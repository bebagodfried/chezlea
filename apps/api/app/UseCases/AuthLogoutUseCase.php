<?php

declare(strict_types=1);

namespace app\UseCases;

use App\Interfaces\TokenRepositoryInterface;
use App\Models\User;
use Illuminate\Validation\UnauthorizedException;
use Symfony\Component\Finder\Exception\AccessDeniedException;

readonly class AuthLogoutUseCase
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private TokenRepositoryInterface $tokenRepository,
    ) {}

    public function execute(User $user, string $accessToken): void
    {
        $personalAccessToken = $this->tokenRepository->findToken($accessToken);

        if ($personalAccessToken === null) {
            throw new UnauthorizedException(__('auth.failed'));
        }

        if ($user->id !== $personalAccessToken->tokenable_id) {
            throw new AccessDeniedException(__('auth.failed'));
        }

        $this->tokenRepository->deleteUserToken($user, $personalAccessToken);
    }
}
