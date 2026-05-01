<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\OtpRequestResult;
use App\Interfaces\OtpServiceInterface;
use App\Interfaces\UserRepositoryInterface;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

readonly class OtpRequestUseCase
{
    public function __construct(
        private readonly OtpServiceInterface $otpService,
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(string $identifier): OtpRequestResult
    {
        $user = $this->userRepository->findByIdentifier($identifier);

        if (! $user) {
            return new OtpRequestResult(
                success : false,
                message : __('otp.invalid')
            );
        }

        $otpTokenResult = $this->otpService->generate($user);

        if (! $this->otpService->send($user, $otpTokenResult->code)) {
            Log::error(__('otp.request.failed')  . ':user:' . $user->email);

            return new OtpRequestResult(
                success: false,
                message: __('otp.request.failed', ['email' => $user->email])
            );
        }

        return new OtpRequestResult(
            success : true,
            otpToken: $otpTokenResult->otpToken,
            message : __('otp.request.sent', ['email' => $user->email])
        );
    }
}
