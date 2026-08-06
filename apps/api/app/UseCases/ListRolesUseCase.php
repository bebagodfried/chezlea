<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\RoleRepositoryInterface;
use Illuminate\Database\Eloquent\Collection;

readonly class ListRolesUseCase
{
    public function __construct(
        private readonly RoleRepositoryInterface $roleRepository,
    ) {}

    public function execute(): Collection
    {
        return $this->roleRepository->all();
    }
}
