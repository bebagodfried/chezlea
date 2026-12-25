<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\AuthTokenResult;
use App\Dto\OtpRequiredResult;
use App\Interfaces\OtpServiceInterface;
use App\Interfaces\TokenCreationServiceInterface;
use App\Interfaces\TokenRepositoryInterface;
use App\Interfaces\UserRepositoryInterface;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

readonly class LoginWithOtpUseCase
{
    public function __construct(
        private readonly OtpServiceInterface $otpService,
        private readonly UserRepositoryInterface $userRepository,
        private readonly TokenCreationServiceInterface $tokenCreationService,
        private readonly TokenRepositoryInterface $tokenRepository,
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

        if (! $user->active || $user->hasRole('cuisine')) {
            return new AuthTokenResult(
                success     : false,
                errorMessage: __('auth.inactive'),
            );
        }

        $use2fa = config('auth.2fa.enabled') || $user->two_fa_enabled;

        if (! $use2fa) {
            $this->tokenRepository->revokeAllUserTokens($user);
            $auth = $this->tokenCreationService->createNewTokenPair($user);

            return new AuthTokenResult(
                success     : true,
                accessToken : $auth->accessToken,
                refreshToken: $auth->refreshToken,
                user        : $user,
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
            message : __('otp.request.sent', ['email' => $user->email]),
        );
    }
}
