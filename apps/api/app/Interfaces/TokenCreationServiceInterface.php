<?php

declare(strict_types=1);

namespace App\Interfaces;

use App\Models\User;
use App\Services\TokenPair;

interface TokenCreationServiceInterface
{
    public function createNewTokenPair(User $user): TokenPair;
}
