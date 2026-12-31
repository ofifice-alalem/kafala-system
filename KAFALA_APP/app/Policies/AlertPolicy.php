<?php

namespace App\Policies;

use App\Models\Alert;
use App\Models\User;

class AlertPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('alerts.view');
    }

    public function view(User $user, Alert $alert): bool
    {
        return $user->hasPermission('alerts.view');
    }

    public function manage(User $user): bool
    {
        return $user->hasPermission('alerts.manage');
    }

    public function update(User $user, Alert $alert): bool
    {
        return $user->hasPermission('alerts.manage');
    }

    public function delete(User $user, Alert $alert): bool
    {
        return false;
    }
}
