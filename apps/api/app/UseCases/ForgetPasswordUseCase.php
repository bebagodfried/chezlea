<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\ForgetPasswordResult;
use App\Interfaces\PasswordResetServiceInterface;
use App\Interfaces\UserRepositoryInterface;
use App\Notifications\ResetPasswordNotification;

readonly class ForgetPasswordUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly PasswordResetServiceInterface $passwordResetService,
    ) {}

    public function execute(string $email): ForgetPasswordResult
    {
        $user = $this->userRepository->findByEmail($email);

        if (!$user) {
            // Return success to prevent email enumeration attacks
            return new ForgetPasswordResult(
                success: true,
                message: __('passwords.sent')
            );
        }

        $token = $this->passwordResetService->createToken($email);

        $user->notify(new ResetPasswordNotification($token));

        return new ForgetPasswordResult(
            success: true,
            message: __('passwords.sent')
        );
    }
}
