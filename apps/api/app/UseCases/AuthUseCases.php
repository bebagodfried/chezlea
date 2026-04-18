<?php

namespace App\UseCases;

use App\Http\Requests\Auth\LoginRequest;
use App\Repositories\UserRepository;
use Illuminate\Auth\Authenticatable;

class AuthUseCases
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly UserRepository $userRepository
    ) {
    }

    public function login(LoginRequest $authRequest): Authenticatable
    {
        $credentials = $authRequest->only([]);
    }
}
