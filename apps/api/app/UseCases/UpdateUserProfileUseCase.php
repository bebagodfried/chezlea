<?php

namespace App\UseCases;

use App\Http\Requests\UpdateUserProfileRequest;
use App\Interfaces\UserRepositoryInterface;
use App\Models\User;

class UpdateUserProfileUseCase
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {
    }

    public function execute(UpdateUserProfileRequest $updateUserProfileRequest, int $userId): ?User
    {
        $user           = $this->userRepository->findById($userId);
        $userName       = $updateUserProfileRequest['username'];
        $firstName      = $updateUserProfileRequest['firstname'];
        $lastName       = $updateUserProfileRequest['lastname'];
        $userEmail      = $updateUserProfileRequest['email'];

        $user->username = $userName;
        $user->firstname = $firstName;
        $user->lastname = $lastName;
        $user->email    = $userEmail;

        $userUpdated    = $this->userRepository->update($user);

        return ($userUpdated) ? $user : null;
    }
}
