<?php

namespace App\Repositories;

use App\Interfaces\TokenRepositoryInterface;
use App\Models\User;
use DateTimeInterface;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\Finder\Exception\AccessDeniedException;

class TokenRepository implements TokenRepositoryInterface
{
    public function __construct()
    {
        //
    }

    public function createToken(User $user, string $name, array $abilities = [], ?DateTimeInterface $expiryAt = null): NewAccessToken
    {
        return $user->createToken($name, $abilities, $expiryAt);
    }

    public function findToken(string $token): ?PersonalAccessToken
    {
        return PersonalAccessToken::findToken($token);
    }

    public function deleteUserToken(User $user, PersonalAccessToken $personalAccessToken): void
    {
        if ($personalAccessToken->tokenable_id === $user->id) {
            $personalAccessToken->delete();
        } else {
            throw new AccessDeniedException('Can\'t delete user\'s personal token.');
        }
    }

    public function revokeAllUserTokens(User $user): void
    {
        $user->tokens()->delete();
    }
}
