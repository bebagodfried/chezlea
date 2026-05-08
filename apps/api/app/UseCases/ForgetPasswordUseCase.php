<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\OtpRequestResult;
use App\Interfaces\OtpServiceInterface;
use App\Interfaces\UserRepositoryInterface;

readonly class ForgetPasswordUseCase
{
    public function __construct(
        private readonly OtpServiceInterface $otpService,
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(string $email): OtpRequestResult
    {
        $user = $this->userRepository->findByEmail($email);

        if (! $user) {
            // Return success to prevent email enumeration attacks
            return new OtpRequestResult(
                success: true,
                otpToken: null,
                message: __('otp.request.sent', ['email' => $email]),
            );
        }

        $otpTokenResult = $this->otpService->generate($user);

        if (! $this->otpService->send($user, $otpTokenResult->code)) {
            return new OtpRequestResult(
                success: false,
                message: __('otp.request.failed', ['email' => $user->email]),
            );
        }

        return new OtpRequestResult(
            success: true,
            otpToken: $otpTokenResult->otpToken,
            message: __('otp.request.sent', ['email' => $user->email]),
        );
    }
}
