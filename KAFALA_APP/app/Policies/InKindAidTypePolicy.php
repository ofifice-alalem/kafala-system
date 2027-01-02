<?php

namespace App\Policies;

use App\Models\InKindAidType;
use App\Models\User;

class InKindAidTypePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('aid.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('aid.manage');
    }

    public function update(User $user, InKindAidType $aidType): bool
    {
        return $user->hasPermission('aid.manage');
    }

    public function delete(User $user, InKindAidType $aidType): bool
    {
        return false;
    }
}
