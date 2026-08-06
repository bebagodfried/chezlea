<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * An admin cannot delete their own account through the admin management endpoints.
     */
    public function delete(User $actor, User $target): bool
    {
        return $actor->isNot($target);
    }

    /**
     * An admin cannot deactivate their own account through the admin management endpoints.
     */
    public function deactivate(User $actor, User $target): bool
    {
        return $actor->isNot($target);
    }
}
