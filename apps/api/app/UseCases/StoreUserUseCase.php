<?php

namespace App\UseCases;

use App\Http\Requests\StoreUserRequest;
use App\Models\User;
use App\Repositories\UserRepository;

class StoreUserUseCase
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly UserRepository $userRepository
    ) {
    }

    public function execute(StoreUserRequest $storeUserRequest): ?User
    {
        $user           = $this->userRepository->createUserInstance();
        $userName       = $storeUserRequest['name'];
        $userEmail      = $storeUserRequest['email'];
        $userPassword   = bcrypt($storeUserRequest['password']);

        $user->name     = $userName;
        $user->email    = $userEmail;
        $user->password = $userPassword;

        $userCreated    = $this->userRepository->create($user);

        return ($userCreated) ? $user : null;
    }
}
