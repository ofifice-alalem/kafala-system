<?php

namespace App\Policies;

use App\Models\InKindAidDisbursement;
use App\Models\User;

class InKindAidDisbursementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('aid.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('aid.create');
    }

    public function update(User $user, InKindAidDisbursement $disbursement): bool
    {
        return $user->hasPermission('aid.update');
    }

    public function delete(User $user, InKindAidDisbursement $disbursement): bool
    {
        return false;
    }
}
