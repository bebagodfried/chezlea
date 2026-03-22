<?php

namespace App\Interfaces;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

interface UserRepositoryInterface
{
    public function createUserInstance(): User;
    public function create(User $user): bool;
    public function update(User $user): bool;

    public function findById(int $userId): ?User;
    public function findByEmail(string $userEmail): ?User;

    public function delete(User $user): bool;
    public function trashed(int $perPage = 12, array $filters = []): LengthAwarePaginator;

    public function all(array $filters = []): Collection;
    public function paginate(int $perPage = 12, array $filters = []): LengthAwarePaginator;
}
