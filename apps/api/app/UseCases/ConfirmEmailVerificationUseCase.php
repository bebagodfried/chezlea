<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\EmailVerificationResult;
use App\Interfaces\OtpServiceInterface;
use App\Interfaces\UserRepositoryInterface;
use App\Models\User;

readonly class ConfirmEmailVerificationUseCase
{
    public function __construct(
        private readonly OtpServiceInterface $otpService,
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(User $user, string $otpToken, string $otpCode): EmailVerificationResult
    {
        if ($user->email_verified_at !== null) {
            return new EmailVerificationResult(
                success: false,
                message: __('auth.email_already_verified'),
            );
        }

        $result = $this->otpService->verify($otpToken, $otpCode);

        if (! $result->success) {
            return new EmailVerificationResult(
                success: false,
                message: $result->message,
            );
        }

        if ($result->userId !== $user->id) {
            return new EmailVerificationResult(
                success: false,
                message: __('otp.invalid'),
            );
        }

        $this->userRepository->verifyEmail($user);

        return new EmailVerificationResult(
            success: true,
            message: __('auth.email_verified'),
        );
    }
}
