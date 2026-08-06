<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Exceptions\GravelException;
use App\Interfaces\UserRepositoryInterface;
use App\Models\User;
use Symfony\Component\HttpFoundation\Response;

readonly class AssignUserRoleUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    /**
     * @throws GravelException
     */
    public function execute(int $userId, string $role): User
    {
        $user = $this->userRepository->findById($userId);

        if ($user === null) {
            throw new GravelException(
                message : __('validation.exists'),
                code    : Response::HTTP_NOT_FOUND,
            );
        }

        $user->assignRole($role);

        return $user;
    }
}
