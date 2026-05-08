<?php

declare(strict_types=1);

namespace App\Services;

use App\Interfaces\PasswordResetTokenServiceInterface;
use Illuminate\Support\Facades\Redis;
use Str;

class RedisPasswordResetTokenService implements PasswordResetTokenServiceInterface
{
    private const TTL_SECONDS = 600; // 10 minutes

    public function __construct() {}

    public function generate(int $userId): string
    {
        $resetToken = Str::uuid()->toString();
        $key        = 'password_reset:' . $resetToken;

        Redis::set($key, $userId);
        Redis::expire($key, self::TTL_SECONDS);

        return $resetToken;
    }

    public function verify(string $resetToken): ?int
    {
        $key    = 'password_reset:' . $resetToken;
        $userId = Redis::get($key);

        if (! $userId) {
            return null;
        }

        // Extend expiry on verification to allow time for password reset
        Redis::expire($key, 300); // 5 more minutes

        return (int) $userId;
    }

    public function revoke(string $resetToken): void
    {
        $key = 'password_reset:' . $resetToken;
        Redis::del($key);
    }
}
