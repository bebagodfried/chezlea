<?php

namespace App\Repositories;

use App\Interfaces\UserRepositoryInterface;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

class UserRepository implements UserRepositoryInterface
{
    /**
     * Create a new class instance.
     */
    public function __construct(protected User $user)
    {
    }

    public function getUsers(array $filters = []): Collection
    {
        $users = $this->user;

        if (!empty($filters)) {
            foreach ($filters as $key => $value) {
                $users = $users->where($key, $value);
            }
        }

        return $users->paginate();
    }

    public function store(array $storeUserRequest): User
    {
        $user               = new User();

        $userName           = $storeUserRequest['username'];
        $firstName          = $storeUserRequest['firstname'];
        $lastName           = $storeUserRequest['lastname'];
        $userEmail          = $storeUserRequest['email'];
        $userPassword       = bcrypt($storeUserRequest['password']);

        $user->username     = $userName;
        $user->firstname    = $firstName;
        $user->lastname     = $lastName;
        $user->email        = $userEmail;
        $user->password     = $userPassword;

        $user->save();
        return $user;
    }

    public function update(User $user, array $updateUserRequest): bool
    {
        $userName           = $updateUserRequest['username'];
        $firstName          = $updateUserRequest['firstname'];
        $lastName           = $updateUserRequest['lastname'];
        $userEmail          = $updateUserRequest['email'];

        $user->username     = $userName  ?? $user->username;
        $user->firstname    = $firstName ?? $user->firstname;
        $user->lastname     = $lastName  ?? $user->lastname;
        $user->email        = $userEmail ?? $user->email;

        return $user->save();
    }

    public function findById(int $userId): ?User
    {
        return $this->user->query()->findOrFail($userId);
    }

    public function findByEmail(string $userEmail): ?User
    {
        return $this->user->query()->findOrFail($userEmail);
    }

    public function findByUsername(string $username): ?User
    {
        return $this->user->query()->where('username', $username)->first();
    }

    public function delete(User $user): void
    {
        $user->delete();
    }
}
