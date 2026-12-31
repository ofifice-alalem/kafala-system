<?php

namespace App\Policies;

use App\Models\Orphan;
use App\Models\User;

class OrphanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('orphans.view');
    }

    public function view(User $user, Orphan $orphan): bool
    {
        return $user->hasPermission('orphans.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('orphans.create');
    }

    public function update(User $user, Orphan $orphan): bool
    {
        return $user->hasPermission('orphans.update');
    }

    public function terminateBenefit(User $user, Orphan $orphan): bool
    {
        return $user->hasPermission('orphans.terminate_benefit');
    }

    public function delete(User $user, Orphan $orphan): bool
    {
        return false;
    }
}
