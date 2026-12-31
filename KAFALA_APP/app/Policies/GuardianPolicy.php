<?php

namespace App\Policies;

use App\Models\Guardian;
use App\Models\User;

class GuardianPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('guardians.view');
    }

    public function view(User $user, Guardian $guardian): bool
    {
        return $user->hasPermission('guardians.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('guardians.create');
    }

    public function update(User $user, Guardian $guardian): bool
    {
        return $user->hasPermission('guardians.update');
    }

    public function delete(User $user, Guardian $guardian): bool
    {
        return false;
    }
}
