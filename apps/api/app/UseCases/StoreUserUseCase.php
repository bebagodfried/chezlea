<?php

namespace App\UseCases;

use App\Http\Requests\CreateUserRequest;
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

    public function execute(CreateUserRequest $storeUserRequest): ?User
    {
        $user           = $this->userRepository->createUserInstance();
        $userName       = $storeUserRequest['username'];
        $firstName      = $storeUserRequest['firstname'];
        $lastName       = $storeUserRequest['lastname'];
        $userEmail      = $storeUserRequest['email'];
        $userPassword   = bcrypt($storeUserRequest['password']);

        $user->username = $userName;
        $user->firstname = $firstName;
        $user->lastname = $lastName;
        $user->email    = $userEmail;
        $user->password = $userPassword;

        $userCreated    = $this->userRepository->create($user);

        return ($userCreated) ? $user : null;
    }
}
