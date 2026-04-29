<?php

declare(strict_types=1);

namespace App\Services;

use App\Dto\OtpTokenResult;
use App\Dto\OtpVerifyResult;
use App\Interfaces\OtpServiceInterface;
use App\Models\User;
use App\Notifications\OtpNotification;
use Carbon\Carbon;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Random\RandomException;
use Str;

class RedisOtpService implements OtpServiceInterface
{
    public function __construct() {}

    /**
     * @throws RandomException
     */
    public function generate(User $user): OtpTokenResult
    {
        $otpToken   = Str::uuid()->toString();
        $otpCode    = random_int(100000, 999999);
        $otpExpires = now()->addSecond(config('otp.ttl_seconds'));

        $key = 'otp:' . $otpToken;

        Redis::hSet($key, [
            'user_id'    => $user->id,
            'code'       => $otpCode,
            'attempts'   => 0,
            'expires_at' => $otpExpires->timestamp,
        ]);

        Redis::expire($key, config('otp.ttl_seconds'));

        return new OtpTokenResult($otpToken, (string) $otpCode, Carbon::parse($otpExpires));
    }

    public function send(User $user, string $code): bool
    {
        try {
            $user->notify(new OtpNotification($code));

            return true;
        } catch (Exception $e) {
            Log::error($e);

            return false;
        }
    }

    public function verify(string $otpToken, string $code): OtpVerifyResult
    {
        $otp     = Redis::hGetAll('otp:' . $otpToken);
        $success = false;
        $message = __('otp.failed');

        // Expiry check
        if (empty($otp) || $otp['expires_at'] < now()->timestamp) {
            $message = __('otp.expired');
            $this->revoke($otpToken);

            return new OtpVerifyResult(false, $message);
        }

        // Attempts reach limit check
        if ((int) $otp['attempts'] === config('otp.allowed_attempts')) {
            $message = __('otp.revoked');
            $this->revoke($otpToken);

            return new OtpVerifyResult(false, $message);
        }

        // Validation check
        if (! hash_equals($otp['code'], $code)) {
            $attempts = (int) $this->incrementAttempts($otpToken);

            if ($attempts === config('otp.allowed_attempts')) {
                $message = __('otp.revoked');
                $this->revoke($otpToken);
            } else {
                $message = __('otp.failed', [
                    'attempts' => (int) config('otp.allowed_attempts') - $attempts,
                ]);
            }
        } else {
            $success = true;
            $message = __('otp.success');
            $this->revoke($otpToken);
        }

        return new OtpVerifyResult($success, $message, (int) $otp['user_id']);
    }

    public function incrementAttempts(string $otpToken): int
    {
        return Redis::hIncrBy('otp:' . $otpToken, 'attempts', 1);
    }

    public function revoke(string $otpToken): void
    {
        Redis::del('otp:' . $otpToken);
    }
}
