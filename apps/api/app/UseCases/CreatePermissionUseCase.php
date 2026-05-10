<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\PermissionRepositoryInterface;
use Spatie\Permission\Models\Permission;

readonly class CreatePermissionUseCase
{
    public function __construct(
        private readonly PermissionRepositoryInterface $permissionRepository,
    ) {}

    public function execute(string $name): Permission
    {
        return $this->permissionRepository->create($name);
    }
}
