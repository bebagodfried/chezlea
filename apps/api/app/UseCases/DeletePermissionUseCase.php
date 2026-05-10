<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Enums\Permission as PermissionEnum;
use App\Exceptions\GravelException;
use App\Interfaces\PermissionRepositoryInterface;
use Symfony\Component\HttpFoundation\Response;

readonly class DeletePermissionUseCase
{
    public function __construct(
        private readonly PermissionRepositoryInterface $permissionRepository,
    ) {}

    /**
     * @throws GravelException
     */
    public function execute(int $permissionId): void
    {
        $permission = $this->permissionRepository->find($permissionId);

        if ($permission === null) {
            throw new GravelException(
                message: __('validation.exists'),
                code   : Response::HTTP_NOT_FOUND,
            );
        }

        $protected = array_column(PermissionEnum::cases(), 'value');

        if (in_array($permission->name, $protected, true)) {
            throw new GravelException(
                message: __('auth.not_admin'),
                code   : Response::HTTP_FORBIDDEN,
            );
        }

        $this->permissionRepository->delete($permission);
    }
}
