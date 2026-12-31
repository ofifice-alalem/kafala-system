<?php

namespace App\Policies;

use App\Models\SponsorshipRate;
use App\Models\User;

class SponsorshipRatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('rates.view');
    }

    public function view(User $user, SponsorshipRate $rate): bool
    {
        return $user->hasPermission('rates.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('rates.manage');
    }

    public function update(User $user, SponsorshipRate $rate): bool
    {
        return $user->hasPermission('rates.manage') && ! $rate->isApproved();
    }

    public function approve(User $user, SponsorshipRate $rate): bool
    {
        if (! $user->hasPermission('rates.approve')) {
            return false;
        }

        // B8 Separation of duties: creator or last modifier cannot approve their own rate version.
        if ($rate->created_by === $user->id || $rate->last_modified_by === $user->id) {
            return false;
        }

        return true;
    }

    public function delete(User $user, SponsorshipRate $rate): bool
    {
        return false;
    }
}
