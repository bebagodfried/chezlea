<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\ResetPasswordResult;
use App\Interfaces\OtpServiceInterface;
use App\Interfaces\UserRepositoryInterface;
use Illuminate\Support\Facades\Hash;

readonly class ResetPasswordWithOtpUseCase
{
    public function __construct(
        private readonly OtpServiceInterface $otpService,
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(string $otpToken, string $code, string $newPassword): ResetPasswordResult
    {
        $otpVerifyResult = $this->otpService->verify($otpToken, $code);

        if (!$otpVerifyResult->success) {
            return new ResetPasswordResult(
                success     : false,
                errorMessage: $otpVerifyResult->message
            );
        }

        $userId = $otpVerifyResult->userId;
        $user   = $this->userRepository->findById($userId);

        if (!$user) {
            return new ResetPasswordResult(
                success     : false,
                errorMessage: __('User not found.')
            );
        }

        $user->password = Hash::make($newPassword);
        $user->save();

        $this->otpService->revoke($otpToken);

        return new ResetPasswordResult(
            success: true,
            message: __('passwords.reset')
        );
    }
}
