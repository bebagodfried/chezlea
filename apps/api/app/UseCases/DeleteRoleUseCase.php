<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Enums\Role as RoleEnum;
use App\Exceptions\GravelException;
use App\Interfaces\RoleRepositoryInterface;
use Symfony\Component\HttpFoundation\Response;

readonly class DeleteRoleUseCase
{
    public function __construct(
        private readonly RoleRepositoryInterface $roleRepository,
    ) {}

    /**
     * @throws GravelException
     */
    public function execute(int $roleId): void
    {
        $role = $this->roleRepository->find($roleId);

        if ($role === null) {
            throw new GravelException(
                message: __('validation.exists'),
                code   : Response::HTTP_NOT_FOUND,
            );
        }

        $protected = array_column(RoleEnum::cases(), 'value');

        if (in_array($role->name, $protected, true)) {
            throw new GravelException(
                message: __('auth.not_admin'),
                code   : Response::HTTP_FORBIDDEN,
            );
        }

        $this->roleRepository->delete($role);
    }
}
