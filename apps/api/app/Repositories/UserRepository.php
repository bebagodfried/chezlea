<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Interfaces\UserRepositoryInterface;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Hash;

class UserRepository implements UserRepositoryInterface
{
    public function __construct(protected User $user) {}

    public function getUsers(array $filters = []): LengthAwarePaginator
    {
        $users = $this->user;

        if (! empty($filters)) {
            foreach ($filters as $key => $value) {
                $users = $users->where($key, $value);
            }
        }

        return $users->paginate();
    }

    public function store(array $storeUserRequest): User
    {
        $user = new User;

        $userName     = $storeUserRequest['username'];
        $firstName    = $storeUserRequest['firstname'];
        $lastName     = $storeUserRequest['lastname'];
        $userEmail    = $storeUserRequest['email'];
        $userPassword = Hash::make($storeUserRequest['password']);

        $user->username  = $userName;
        $user->firstname = $firstName;
        $user->lastname  = $lastName;
        $user->email     = $userEmail;
        $user->password  = $userPassword;
        $user->active    = true;

        $user->save();

        return $user;
    }

    public function update(User $user, array $updateUserRequest): bool
    {
        $userName  = $updateUserRequest['username'];
        $firstName = $updateUserRequest['firstname'];
        $lastName  = $updateUserRequest['lastname'];
        $userEmail = $updateUserRequest['email'];

        $user->username  = $userName ?? $user->username;
        $user->firstname = $firstName ?? $user->firstname;
        $user->lastname  = $lastName ?? $user->lastname;
        $user->email     = $userEmail ?? $user->email;

        return $user->save();
    }

    public function findById(int $userId): ?User
    {
        return $this->user->query()->find($userId);
    }

    public function findByEmail(string $userEmail): ?User
    {
        return $this->user->query()->where('email', $userEmail)->first();
    }

    public function findByUsername(string $username): ?User
    {
        return $this->user->query()->where('username', $username)->first();
    }

    public function findByIdentifier(string $identifier): ?User
    {
        return $this->user->where('username', $identifier)
            ->orWhere('email', $identifier)
            ->first();
    }

    public function updatePassword(User $user, string $hashedPassword): bool
    {
        $user->password = $hashedPassword;

        return $user->save();
    }

    public function verifyEmail(User $user): bool
    {
        $user->email_verified_at = now();

        return $user->save();
    }

    public function setTwoFA(User $user, bool $enabled): bool
    {
        $user->two_fa_enabled = $enabled;

        return $user->save();
    }

    public function existsByEmail(string $email): bool
    {
        return $this->user->query()->where('email', $email)->exists();
    }

    public function existsByUsername(string $username): bool
    {
        return $this->user->query()->where('username', $username)->exists();
    }

    public function setActive(User $user, bool $active): bool
    {
        $user->active = $active;

        return $user->save();
    }

    public function delete(User $user): void
    {
        $user->delete();
    }
}
