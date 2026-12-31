<?php

namespace App\Policies;

use App\Models\Sponsorship;
use App\Models\User;

class SponsorshipPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('sponsorships.view');
    }

    public function view(User $user, Sponsorship $sponsorship): bool
    {
        return $user->hasPermission('sponsorships.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('sponsorships.create');
    }

    public function update(User $user, Sponsorship $sponsorship): bool
    {
        return $user->hasPermission('sponsorships.update');
    }

    public function override(User $user): bool
    {
        return $user->hasPermission('sponsorships.override');
    }

    public function delete(User $user, Sponsorship $sponsorship): bool
    {
        return false;
    }
}
