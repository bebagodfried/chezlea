<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\UserRepositoryInterface;

readonly class CheckAvailabilityUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function checkEmail(string $email): bool
    {
        return ! $this->userRepository->existsByEmail($email);
    }

    public function checkUsername(string $username): bool
    {
        return ! $this->userRepository->existsByUsername($username);
    }
}
