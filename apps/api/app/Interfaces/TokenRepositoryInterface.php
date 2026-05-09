<?php

declare(strict_types=1);

namespace App\Interfaces;

use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

interface TokenRepositoryInterface
{
    public function createToken(User $user, string $name, array $abilities = [], ?DateTimeInterface $expiryAt = null): NewAccessToken;

    public function findToken(string $token): ?PersonalAccessToken;

    public function findTokenById(int $id): ?PersonalAccessToken;

    public function findAllTokens(User $user): Collection;

    public function deleteUserToken(User $user, PersonalAccessToken $personalAccessToken): void;

    public function revokeAllUserTokens(User $user): void;
}
