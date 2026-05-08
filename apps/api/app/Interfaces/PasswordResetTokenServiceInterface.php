<?php

declare(strict_types=1);

namespace App\Interfaces;

interface PasswordResetTokenServiceInterface
{
    public function generate(int $userId): string;

    public function verify(string $resetToken): ?int;

    public function revoke(string $resetToken): void;
}
