<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\ResetPasswordResult;
use App\Interfaces\PasswordResetTokenServiceInterface;
use App\Interfaces\UserRepositoryInterface;
use Illuminate\Support\Facades\Hash;

readonly class ResetPasswordUseCase
{
    public function __construct(
        private readonly PasswordResetTokenServiceInterface $passwordResetTokenService,
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(string $resetToken, string $newPassword): ResetPasswordResult
    {
        $userId = $this->passwordResetTokenService->verify($resetToken);

        if (! $userId) {
            return new ResetPasswordResult(
                success : false,
                message : __('passwords.token'),
            );
        }

        $user = $this->userRepository->findById($userId);

        if (! $user) {
            return new ResetPasswordResult(
                success : false,
                message : __('passwords.user'),
            );
        }

        $this->userRepository->updatePassword($user, Hash::make($newPassword));

        $this->passwordResetTokenService->revoke($resetToken);

        return new ResetPasswordResult(
            success : true,
            message : __('passwords.reset'),
        );
    }
}
