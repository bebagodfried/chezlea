<?php

namespace App\UseCases;

use App\Http\Requests\AuthRequest;
use App\Repositories\UserRepository;
use Illuminate\Auth\Authenticatable;

class AuthUseCases
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private readonly UserRepository $userRepository
    ) {}

    public function login(AuthRequest $authRequest) : Authenticatable
    {
        $credentials = $authRequest->only([]);
    }
}
