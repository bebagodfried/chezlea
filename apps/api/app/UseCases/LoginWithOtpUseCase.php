<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\AuthTokenResult;
use App\Dto\OtpRequiredResult;
use App\Interfaces\OtpServiceInterface;
use App\Interfaces\UserRepositoryInterface;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

readonly class LoginWithOtpUseCase
{
    public function __construct(
        private readonly OtpServiceInterface $otpService,
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(string $identifier, string $password): AuthTokenResult|OtpRequiredResult
    {
        $user = $this->userRepository->findByIdentifier($identifier);

        if (! $user || ! Hash::check($password, $user->password)) {
            return new AuthTokenResult(
                success     : false,
                errorMessage: __('auth.failed'),
            );
        }

        $otpTokenResult = $this->otpService->generate($user);
        $sendSuccess    = $this->otpService->send($user, $otpTokenResult->code);

        if (! $sendSuccess) {
            Log::error('OTP send failed for user ' . $user->id);

            return new AuthTokenResult(
                success     : false,
                errorMessage: __('otp.request.failed'),
            );
        }

        return new OtpRequiredResult(
            success : false,
            otpToken: $otpTokenResult->otpToken,
            message : __('otp.request.sent'),
        );
    }
}
