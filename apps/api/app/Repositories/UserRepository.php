<?php

namespace App\Repositories;

use App\Interfaces\UserRepositoryInterface;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class UserRepository implements UserRepositoryInterface
{
    /**
     * Create a new class instance.
     */
    public function __construct(protected User $user)
    {
    }

    public function createUserInstance(): User
    {
        return $this->user;
    }

    public function create(User $user): bool
    {
        return $user->save();
    }

    public function update(User $user): bool
    {
        return $user->save();
    }

    public function findById(int $userId): ?User
    {
        return $this->user->findOrFail($userId);
    }

    public function findByEmail(string $userEmail): ?User
    {
        return $this->user->findOrFail($userEmail);
    }

    public function delete(User $user): bool
    {
        return $user->delete();
    }

    public function trashed(int $perPage = 12, array $filters = []): LengthAwarePaginator
    {
        $trashedUsers = $this->user->where('deleted_at', 'IS NOT NULL');

        if (!empty($filters)) {
            foreach ($filters as $key => $value) {
                $trashedUsers = $trashedUsers->where($key, $value);
            }
        }

        return $trashedUsers->paginate($perPage);
    }

    public function all(array $filters = []): Collection
    {
        $users = $this->user;

        if (!empty($filters)) {
            foreach ($filters as $key => $value) {
                $users = $users->where($key, $value);
            }
        }

        return $users->paginate();
    }

    public function paginate(int $perPage = 12, array $filters = []): LengthAwarePaginator
    {
        $users = $this->user;

        if (!empty($filters)) {
            foreach ($filters as $key => $value) {
                $users = $users->where($key, $value);
            }
        }

        return $users->paginate($perPage);
    }
}
