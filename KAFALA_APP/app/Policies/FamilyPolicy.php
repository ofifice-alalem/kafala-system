<?php

namespace App\Policies;

use App\Models\Family;
use App\Models\User;

class FamilyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('families.view');
    }

    public function view(User $user, Family $family): bool
    {
        return $user->hasPermission('families.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('families.create');
    }

    public function update(User $user, Family $family): bool
    {
        return $user->hasPermission('families.update');
    }

    public function viewNotes(User $user, ?Family $family = null): bool
    {
        return $user->hasRole('system_admin', 'orphan_registrar');
    }

    public function updateNotes(User $user, ?Family $family = null): bool
    {
        return $user->hasRole('system_admin', 'orphan_registrar');
    }

    public function delete(User $user, Family $family): bool
    {
        return false;
    }
}
