<?php

namespace App\Interfaces;

use App\Models\User;
use DateTimeInterface;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;

interface TokenRepositoryInterface
{
    /**
     * @param User $user
     * @param string $name
     * @param array $abilities
     * @param DateTimeInterface|null $expiryAt
     * @return NewAccessToken
     */
    public function createToken(User $user, string $name, array $abilities = [], ?DateTimeInterface $expiryAt = null): NewAccessToken;

    /**
     * @param string $token
     * @return ?PersonalAccessToken
     */
    public function findToken(string $token): ?PersonalAccessToken;

    /**
     * @param User $user
     * @param PersonalAccessToken $personalAccessToken
     * @return void
     */
    public function deleteUserToken(User $user, PersonalAccessToken $personalAccessToken): void;

    /**
     * @param User $user
     * @return void
     */
    public function revokeAllUserTokens(User $user): void;
}
