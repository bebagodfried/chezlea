<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Exceptions\GravelException;
use App\Interfaces\PermissionRepositoryInterface;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpFoundation\Response;

readonly class UpdatePermissionUseCase
{
    public function __construct(
        private readonly PermissionRepositoryInterface $permissionRepository,
    ) {}

    /**
     * @throws GravelException
     */
    public function execute(int $permissionId, string $name): Permission
    {
        $permission = $this->permissionRepository->find($permissionId);

        if ($permission === null) {
            throw new GravelException(
                message: __('validation.exists'),
                code   : Response::HTTP_NOT_FOUND,
            );
        }

        $permission->name = $name;

        return $this->permissionRepository->save($permission);
    }
}
