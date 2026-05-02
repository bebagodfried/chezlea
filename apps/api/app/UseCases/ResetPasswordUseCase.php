<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\ResetPasswordResult;
use App\Interfaces\PasswordResetServiceInterface;
use App\Interfaces\UserRepositoryInterface;
use Illuminate\Support\Facades\Hash;

readonly class ResetPasswordUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly PasswordResetServiceInterface $passwordResetService,
    ) {}

    public function execute(string $email, string $token, string $password): ResetPasswordResult
    {
        if (!$this->passwordResetService->validateToken($email, $token)) {
            return new ResetPasswordResult(
                success: false,
                errorMessage: __('passwords.token')
            );
        }

        $user = $this->userRepository->findByEmail($email);

        if (!$user) {
            return new ResetPasswordResult(
                success: false,
                errorMessage: __('passwords.user')
            );
        }

        $user->password = Hash::make($password);
        $user->save();

        $this->passwordResetService->deleteToken($email);

        return new ResetPasswordResult(
            success: true,
            message: __('passwords.reset')
        );
    }
}
