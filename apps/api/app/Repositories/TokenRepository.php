<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Interfaces\TokenRepositoryInterface;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Sanctum\NewAccessToken;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\Finder\Exception\AccessDeniedException;

class TokenRepository implements TokenRepositoryInterface
{
    public function createToken(User $user, string $name, array $abilities = [], ?DateTimeInterface $expiryAt = null): NewAccessToken
    {
        return $user->createToken($name, $abilities, $expiryAt);
    }

    public function findAllTokens(User $user): Collection
    {
        $sessions = PersonalAccessToken::query()->where('personal_access_tokens.tokenable_id', $user->id)->latest();

        return $sessions->get();
    }

    public function findToken(string $token): ?PersonalAccessToken
    {
        return PersonalAccessToken::findToken($token);
    }

    public function findTokenById(int $id): ?PersonalAccessToken
    {
        return PersonalAccessToken::find($id);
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
