<?php

declare(strict_types=1);

namespace App\UseCases;

use App\Models\User;

class GetAuthenticatedUserUseCase
{
    public function execute(User $user): User
    {
        return $user;
    }
}
