<?php

declare(strict_types=1);

namespace App\Interfaces;

use App\Dto\TokenPairResult;
use App\Models\User;

interface TokenCreationServiceInterface
{
    public function createNewTokenPair(User $user): TokenPairResult;
}
