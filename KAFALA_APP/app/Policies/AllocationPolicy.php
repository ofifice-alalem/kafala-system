<?php

namespace App\Policies;

use App\Models\SponsorshipAllocation;
use App\Models\User;

class AllocationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('allocations.view');
    }

    public function view(User $user, SponsorshipAllocation $allocation): bool
    {
        return $user->hasPermission('allocations.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('allocations.create');
    }

    public function reverse(User $user, SponsorshipAllocation $allocation): bool
    {
        return $user->hasPermission('allocations.reverse');
    }

    public function delete(User $user, SponsorshipAllocation $allocation): bool
    {
        return false;
    }
}
