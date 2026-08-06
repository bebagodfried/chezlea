<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Exceptions\GravelException;
use App\Interfaces\TokenRepositoryInterface;
use App\Interfaces\UserRepositoryInterface;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

readonly class DeleteAccountUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly TokenRepositoryInterface $tokenRepository,
    ) {}

    /**
     * @throws GravelException
     */
    public function execute(User $user, string $password): void
    {
        if (! Hash::check($password, $user->password)) {
            throw new GravelException(
                message: __('auth.password'),
                code   : Response::HTTP_FORBIDDEN,
            );
        }

        $this->tokenRepository->revokeAllUserTokens($user);
        $this->userRepository->delete($user);
    }
}
