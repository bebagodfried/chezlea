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
        return $this->userRepository->store($storeUserRequest->all());
    }
}
