<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Interfaces\PermissionRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Permission;

class PermissionRepository implements PermissionRepositoryInterface
{
    public function all(): Collection
    {
        return Permission::all();
    }

    public function find(int $id): ?Permission
    {
        return Permission::query()->find($id);
    }

    public function create(string $name): Permission
    {
        $permission             = new Permission;
        $permission->name       = $name;
        $permission->guard_name = 'web';
        $permission->save();

        return $permission;
    }

    public function save(Permission $permission): Permission
    {
        $permission->save();

        return $permission;
    }

    public function delete(Permission $permission): void
    {
        $permission->delete();
    }
}
