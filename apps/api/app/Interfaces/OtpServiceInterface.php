<?php

declare(strict_types=1);

namespace App\Interfaces;

use App\Models\User;
use App\Services\Otp\OtpTokenResult;
use App\Services\Otp\OtpVerifyResult;

interface OtpServiceInterface
{
    public function generate(User $user): OtpTokenResult;

    public function send(User $user, string $code): bool;

    public function verify(string $otpToken, string $code): OtpVerifyResult;

    public function incrementAttempts(string $otpToken): int;

    public function revoke(string $otpToken): void;
}
