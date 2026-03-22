<?php

namespace App\UseCases;

use App\Interfaces\UserRepositoryInterface;
use App\Models\User;

class DeleteUserUseCase
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {
    }

    public function execute(int $userId): ?User
    {
        $user = $this->userRepository->findById($userId);

        $this->userRepository->delete($user);

        return $user;
    }
}
