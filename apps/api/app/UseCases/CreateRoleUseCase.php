<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\RoleRepositoryInterface;
use Spatie\Permission\Models\Role;

readonly class CreateRoleUseCase
{
    public function __construct(
        private readonly RoleRepositoryInterface $roleRepository,
    ) {}

    public function execute(string $name, array $permissions = []): Role
    {
        $role = $this->roleRepository->create($name);

        if (! empty($permissions)) {
            $role = $this->roleRepository->syncPermissions($role, $permissions);
        }

        return $role->load('permissions');
    }
}
