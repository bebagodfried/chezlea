<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Dto\AuthTokenResult;
use App\Interfaces\OtpServiceInterface;
use App\Interfaces\TokenCreationServiceInterface;
use App\Interfaces\TokenRepositoryInterface;
use App\Interfaces\UserRepositoryInterface;

readonly class OtpVerifyUseCase
{
    public function __construct(
        private readonly OtpServiceInterface $otpService,
        private readonly TokenCreationServiceInterface $tokenCreationService,
        private readonly TokenRepositoryInterface $tokenRepository,
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(string $otpToken, string $code): AuthTokenResult
    {
        $otpVerifyResult = $this->otpService->verify($otpToken, $code);

        if (! $otpVerifyResult->success) {
            return new AuthTokenResult(
                success     : false,
                errorMessage: $otpVerifyResult->message,
            );
        }

        $userId = $otpVerifyResult->userId;
        $user   = $this->userRepository->findById($userId);

        if (! $user || ! $user->active || $user->hasRole('cuisine')) {
            return new AuthTokenResult(
                success     : false,
                errorMessage: __('auth.failed'),
            );
        }

        $this->tokenRepository->revokeAllUserTokens($user);

        $tokenPair = $this->tokenCreationService->createNewTokenPair($user);

        return new AuthTokenResult(
            success     : true,
            accessToken : $tokenPair->accessToken,
            refreshToken: $tokenPair->refreshToken,
            user        : $user,
        );
    }
}
