<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\OtpServiceInterface;
use App\Interfaces\UserRepositoryInterface;
use Illuminate\Support\Facades\Log;

class RequestOtpUseCase
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly OtpServiceInterface $otpService,
    ) {}

    public function execute(string $identifier): RequestOtpResult
    {
        $user = $this->userRepository->findByUsername($identifier) ?? $this->userRepository->findByEmail($identifier);

        if (! $user) {
            return new RequestOtpResult(success: false, message: __('message.user_not_found'));
        }

        $otpTokenResult = $this->otpService->generate($user);

        if (! $this->otpService->send($user, $otpTokenResult->code)) {
            Log::error(__('otp.request.failed') . $user->email);

            return new RequestOtpResult(success: false, message: __('otp.request.failed'));
        }

        return new RequestOtpResult(success: true, otpToken: $otpTokenResult->otpToken, message: __('otp.success'));
    }
}
