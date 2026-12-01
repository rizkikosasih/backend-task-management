<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole('admin');
    }

    public function changeRole(User $actor, User $target): bool
    {
        return $actor->hasRole('admin');
    }

    public function changeStatus(User $actor, User $target): bool
    {
        return $actor->hasRole('admin');
    }
}
