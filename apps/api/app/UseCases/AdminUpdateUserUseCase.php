<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Interfaces\UserRepositoryInterface;
use App\Models\User;

readonly class AdminUpdateUserUseCase
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {}

    public function execute(User $user, array $data): User
    {
        $this->userRepository->update($user, [
            'username'  => $data['username'] ?? $user->username,
            'firstname' => $data['firstname'],
            'lastname'  => $data['lastname'],
            'email'     => $data['email'],
        ]);

        return $user->fresh();
    }
}
