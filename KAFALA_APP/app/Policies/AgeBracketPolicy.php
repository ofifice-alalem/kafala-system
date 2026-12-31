<?php

namespace App\Policies;

use App\Models\AgeBracket;
use App\Models\User;

class AgeBracketPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('age_brackets.view');
    }

    public function view(User $user, AgeBracket $ageBracket): bool
    {
        return $user->hasPermission('age_brackets.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('age_brackets.manage');
    }

    public function update(User $user, AgeBracket $ageBracket): bool
    {
        return $user->hasPermission('age_brackets.manage');
    }

    public function delete(User $user, AgeBracket $ageBracket): bool
    {
        return false;
    }
}
