<?php

declare(strict_types=1);

namespace App\Services;

use App\Interfaces\PasswordResetServiceInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class PasswordResetService implements PasswordResetServiceInterface
{
    /**
     * Create a new class instance.
     */
    public function __construct() {}

    public function createToken(string $email): string
    {
        $token = Str::random(60);

        DB::table('password_resets')->updateOrInsert(
            ['email' => $email],
            [
                'token' => Hash::make($token),
                'created_at' => now(),
            ]
        );

        return $token;
    }

    public function validateToken(string $email, string $token): bool
    {
        $record = DB::table('password_resets')
            ->where('email', $email)
            ->first();

        if (!$record) {
            return false;
        }

        // Check if token is expired (1 hour)
        if (now()->diffInHours($record->created_at) > 1) {
            return false;
        }

        return Hash::check($token, $record->token);
    }

    public function deleteToken(string $email): void
    {
        DB::table('password_resets')
            ->where('email', $email)
            ->delete();
    }
}
