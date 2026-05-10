<?php

declare(strict_types=1);

namespace App\Interfaces;

use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Role;

interface RoleRepositoryInterface
{
    public function all(): Collection;

    public function find(int $id): ?Role;

    public function create(string $name): Role;

    public function save(Role $role): Role;

    public function syncPermissions(Role $role, array $permissions): Role;

    public function delete(Role $role): void;
}
