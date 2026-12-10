<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Interfaces\RoleRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Role;

class RoleRepository implements RoleRepositoryInterface
{
    public function all(): Collection
    {
        return Role::with('permissions')->where('name', '!=', 'cuisine')->get();
    }

    public function find(int $id): ?Role
    {
        return Role::with('permissions')->find($id);
    }

    public function create(string $name): Role
    {
        $role             = new Role;
        $role->name       = $name;
        $role->guard_name = 'web';
        $role->save();

        return $role;
    }

    public function save(Role $role): Role
    {
        $role->save();

        return $role->load('permissions');
    }

    public function syncPermissions(Role $role, array $permissions): Role
    {
        $role->syncPermissions($permissions);

        return $role->load('permissions');
    }

    public function delete(Role $role): void
    {
        $role->delete();
    }
}
