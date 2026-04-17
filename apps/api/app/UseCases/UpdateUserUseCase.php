<?php

namespace App\UseCases;

use App\Http\Requests\UpdateUserRequest;
use App\Interfaces\UserRepositoryInterface;
use App\Models\User;

class UpdateUserUseCase
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {
    }

    public function execute(UpdateUserRequest $updateUserProfileRequest, int $userId): ?User
    {
        return $this->userRepository->update($user, $updateUserProfileRequest);
    }
}
