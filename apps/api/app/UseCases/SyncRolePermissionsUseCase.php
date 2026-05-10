<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Exceptions\GravelException;
use App\Interfaces\RoleRepositoryInterface;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\Response;

readonly class SyncRolePermissionsUseCase
{
    public function __construct(
        private readonly RoleRepositoryInterface $roleRepository,
    ) {}

    /**
     * @throws GravelException
     */
    public function execute(int $roleId, array $permissions): Role
    {
        $role = $this->roleRepository->find($roleId);

        if ($role === null) {
            throw new GravelException(
                message: __('validation.exists'),
                code   : Response::HTTP_NOT_FOUND,
            );
        }

        return $this->roleRepository->syncPermissions($role, $permissions);
    }
}
