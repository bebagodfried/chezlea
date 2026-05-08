<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\ChangePasswordResult;
use App\Interfaces\TokenRepositoryInterface;
use App\Interfaces\UserRepositoryInterface;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

readonly class ChangePasswordUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly TokenRepositoryInterface $tokenRepository,
    ) {}

    public function execute(User $user, string $currentPassword, string $newPassword): ChangePasswordResult
    {
        if (! Hash::check($currentPassword, $user->password)) {
            return new ChangePasswordResult(
                success: false,
                message: __('auth.password'),
            );
        }

        $this->userRepository->updatePassword($user, Hash::make($newPassword));
        $this->tokenRepository->revokeAllUserTokens($user);

        return new ChangePasswordResult(
            success: true,
            message: __('passwords.reset'),
        );
    }
}
