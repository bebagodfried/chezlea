<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\UserRepositoryInterface;
use App\Models\User;

readonly class AdminDeleteUserUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(User $user): void
    {
        $this->userRepository->delete($user);
    }
}
