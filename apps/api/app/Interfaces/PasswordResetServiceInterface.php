<?php

declare(strict_types=1);

namespace App\Interfaces;

interface PasswordResetServiceInterface
{
    public function createToken(string $email): string;

    public function validateToken(string $email, string $token): bool;

    public function deleteToken(string $email): void;
}
