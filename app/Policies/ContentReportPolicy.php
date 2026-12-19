<?php

namespace App\Policies;

use App\Models\User;

class ContentReportPolicy
{
    public function review(User $user): bool
    {
        return $user->isAdmin();
    }
}
