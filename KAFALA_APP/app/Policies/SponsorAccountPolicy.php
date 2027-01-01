<?php

namespace App\Policies;

use App\Models\SponsorAccountTransaction;
use App\Models\SponsorBalanceDisposition;
use App\Models\User;

class SponsorAccountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('sponsor_accounts.view');
    }

    public function view(User $user, SponsorBalanceDisposition|SponsorAccountTransaction $record): bool
    {
        return $user->hasPermission('sponsor_accounts.view');
    }

    public function disposePending(User $user): bool
    {
        return $user->hasPermission('sponsor_accounts.dispose_pending');
    }

    public function refund(User $user): bool
    {
        return $user->hasPermission('sponsor_accounts.refund');
    }

    public function donate(User $user): bool
    {
        return $user->hasPermission('sponsor_accounts.donate');
    }

    public function delete(User $user, SponsorBalanceDisposition|SponsorAccountTransaction $record): bool
    {
        return false;
    }
}
