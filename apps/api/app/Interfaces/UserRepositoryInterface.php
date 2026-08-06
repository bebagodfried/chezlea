<?php

declare(strict_types=1);

namespace App\Interfaces;

use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

interface UserRepositoryInterface
{
    public function getUsers(array $filters = []): LengthAwarePaginator;

    public function store(array $storeUserRequest): User;

    public function update(User $user, array $updateUserRequest): bool;

    public function findById(int $userId): ?User;

    public function findByEmail(string $userEmail): ?User;

    public function findByUsername(string $username): ?User;

    public function findByIdentifier(string $identifier): ?User;

    public function updatePassword(User $user, string $hashedPassword): bool;

    public function verifyEmail(User $user): bool;

    public function setTwoFA(User $user, bool $enabled): bool;

    public function existsByEmail(string $email): bool;

    public function existsByUsername(string $username): bool;

    public function setActive(User $user, bool $active): bool;

    public function delete(User $user): void;
}
