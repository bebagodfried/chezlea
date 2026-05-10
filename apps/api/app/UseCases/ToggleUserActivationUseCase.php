<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\UserRepositoryInterface;
use App\Models\User;

readonly class ToggleUserActivationUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(User $user, bool $active): User
    {
        $this->userRepository->setActive($user, $active);

        return $user->fresh();
    }
}
