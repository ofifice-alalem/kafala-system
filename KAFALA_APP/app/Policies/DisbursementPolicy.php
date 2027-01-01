<?php

namespace App\Policies;

use App\Models\Disbursement;
use App\Models\User;

class DisbursementPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('disbursements.view');
    }

    public function view(User $user, Disbursement $disbursement): bool
    {
        return $user->hasPermission('disbursements.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('disbursements.create');
    }

    public function reverse(User $user, Disbursement $disbursement): bool
    {
        return $user->hasPermission('disbursements.reverse');
    }

    public function print(User $user, Disbursement $disbursement): bool
    {
        return $user->hasPermission('disbursements.print');
    }

    public function approveException(User $user): bool
    {
        return $user->hasPermission('disbursements.approve_exception');
    }

    public function delete(User $user, Disbursement $disbursement): bool
    {
        return false;
    }
}
