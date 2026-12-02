<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\DsrProfile;
use App\Models\User;

class DsrProfilePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('dsr.view');
    }

    public function view(User $user, DsrProfile $profile): bool
    {
        return $user->can('dsr.view') && ($user->isSuperAdmin() || $user->can('dsr.manage') || $user->can('dsr-settlements.manage') || $profile->user_id === $user->id);
    }
}
