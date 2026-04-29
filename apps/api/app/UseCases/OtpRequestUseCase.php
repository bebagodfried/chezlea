<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\OtpRequestResult;
use App\Interfaces\OtpServiceInterface;
use App\Interfaces\UserRepositoryInterface;
use Illuminate\Support\Facades\Log;

class OtpRequestUseCase
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly OtpServiceInterface $otpService,
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(string $identifier): OtpRequestResult
    {
        $user = $this->userRepository->findByUsername($identifier) ?? $this->userRepository->findByEmail($identifier);

        if (! $user) {
            return new OtpRequestResult(success: false, message: __('message.user_not_found'));
        }

        $otpTokenResult = $this->otpService->generate($user);

        if (! $this->otpService->send($user, $otpTokenResult->code)) {
            Log::error(__('otp.request.failed') . $user->email);

            return new OtpRequestResult(success: false, message: __('otp.request.failed'));
        }

        return new OtpRequestResult(success: true, otpToken: $otpTokenResult->otpToken, message: __('otp.success'));
    }
}
