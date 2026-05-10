<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\PermissionRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

readonly class ListPermissionsUseCase
{
    public function __construct(
        private readonly PermissionRepositoryInterface $permissionRepository,
    ) {}

    public function execute(): Collection
    {
        return $this->permissionRepository->all();
    }
}
