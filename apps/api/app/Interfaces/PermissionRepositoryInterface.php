<?php

declare(strict_types=1);

namespace App\Interfaces;

use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\Models\Permission;

interface PermissionRepositoryInterface
{
    public function all(): Collection;

    public function find(int $id): ?Permission;

    public function create(string $name): Permission;

    public function save(Permission $permission): Permission;

    public function delete(Permission $permission): void;
}
