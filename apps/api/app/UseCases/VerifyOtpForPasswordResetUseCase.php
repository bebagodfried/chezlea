<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\VerifyOtpForPasswordResetResult;
use App\Interfaces\OtpServiceInterface;
use App\Interfaces\PasswordResetTokenServiceInterface;

readonly class VerifyOtpForPasswordResetUseCase
{
    public function __construct(
        private readonly OtpServiceInterface $otpService,
        private readonly PasswordResetTokenServiceInterface $passwordResetTokenService,
    ) {}

    public function execute(string $otpToken, string $code): VerifyOtpForPasswordResetResult
    {
        $otpVerifyResult = $this->otpService->verify($otpToken, $code);

        if (! $otpVerifyResult->success) {
            return new VerifyOtpForPasswordResetResult(
                success: false,
                message: $otpVerifyResult->message,
            );
        }

        $userId     = $otpVerifyResult->userId;
        $resetToken = $this->passwordResetTokenService->generate($userId);

        return new VerifyOtpForPasswordResetResult(
            success     : true,
            message     : __('OTP verified successfully. You can now reset your password.'),
            resetToken  : $resetToken,
        );
    }
}
