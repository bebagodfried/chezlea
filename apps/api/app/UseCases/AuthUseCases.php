<?php

namespace App\UseCases;

use app\Http\Requests\AuthLoginRequest;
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

    public function login(AuthLoginRequest $authRequest): Authenticatable
    {
        $credentials = $authRequest->only([]);
    }
}
