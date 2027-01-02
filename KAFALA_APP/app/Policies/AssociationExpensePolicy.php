<?php

namespace App\Policies;

use App\Models\AssociationExpense;
use App\Models\User;

class AssociationExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('expenses.view');
    }

    public function view(User $user, AssociationExpense $expense): bool
    {
        return $user->hasPermission('expenses.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('expenses.create');
    }

    public function reverse(User $user, AssociationExpense $expense): bool
    {
        return $user->hasPermission('expenses.reverse');
    }

    public function delete(User $user, AssociationExpense $expense): bool
    {
        return false;
    }
}
