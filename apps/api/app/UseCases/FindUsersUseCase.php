<?php

namespace App\UseCases;

use App\Interfaces\UserRepositoryInterface;

class FindUsersUseCase
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {
    }

    public function findById(int $userId)
    {
        return $this->userRepository->findById($userId);
    }

    public function findByEmail(string $userEmail)
    {
        return $this->userRepository->findByEmail($userEmail);
    }
}
