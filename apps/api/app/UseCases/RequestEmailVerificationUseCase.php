<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\OtpRequestResult;
use App\Interfaces\OtpServiceInterface;
use App\Models\User;
use Illuminate\Support\Facades\Log;

readonly class RequestEmailVerificationUseCase
{
    public function __construct(
        private readonly OtpServiceInterface $otpService,
    ) {}

    public function execute(User $user): OtpRequestResult
    {
        if ($user->email_verified_at !== null) {
            return new OtpRequestResult(
                success: false,
                message: __('auth.email_already_verified'),
            );
        }

        $otpTokenResult = $this->otpService->generate($user);

        if (! $this->otpService->send($user, $otpTokenResult->code)) {
            Log::error('Email verification OTP send failed for user ' . $user->id);

            return new OtpRequestResult(
                success: false,
                message: __('otp.request.failed'),
            );
        }

        return new OtpRequestResult(
            success : true,
            otpToken: $otpTokenResult->otpToken,
            message : __('otp.request.sent', ['email' => $user->email]),
        );
    }
}
