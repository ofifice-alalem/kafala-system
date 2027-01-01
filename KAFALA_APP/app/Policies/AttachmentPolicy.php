<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\User;

class AttachmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('attachments.view');
    }

    public function view(User $user, Attachment $attachment): bool
    {
        return $user->hasPermission('attachments.view');
    }

    public function download(User $user, Attachment $attachment): bool
    {
        return $user->hasPermission('attachments.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('attachments.create');
    }

    public function delete(User $user, Attachment $attachment): bool
    {
        return false;
    }
}
