<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Exceptions\GravelException;
use App\Interfaces\RoleRepositoryInterface;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpFoundation\Response;

readonly class UpdateRoleUseCase
{
    public function __construct(
        private readonly RoleRepositoryInterface $roleRepository,
    ) {}

    /**
     * @throws GravelException
     */
    public function execute(int $roleId, string $name): Role
    {
        $role = $this->roleRepository->find($roleId);

        if ($role === null) {
            throw new GravelException(
                message: __('validation.exists'),
                code   : Response::HTTP_NOT_FOUND,
            );
        }

        $role->name = $name;

        return $this->roleRepository->save($role);
    }
}
