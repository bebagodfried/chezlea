<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\UserRepositoryInterface;
use App\Models\User;

readonly class Toggle2FAUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(User $user, bool $enabled): User
    {
        $this->userRepository->setTwoFA($user, $enabled);

        return $user;
    }
}
