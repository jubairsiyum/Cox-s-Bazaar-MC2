<?php

namespace App\Policies;

use App\Models\Retailer;
use App\Models\User;

class RetailerPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('customers.view') || $user->can('customers.manage') || $user->dsrProfile()->exists();
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Retailer $retailer): bool
    {
        if ($user->can('customers.manage')) {
            return true;
        }

        $profile = $user->dsrProfile;
        if ($profile === null || ! $user->can('customers.view')) {
            return false;
        }

        if ($profile->isSr()) {
            return $retailer->status === 'active' && $retailer->customer?->status === 'active';
        }

        return $retailer->assignments()
            ->where('dsr_profile_id', $profile->id)
            ->where('active', true)
            ->exists();
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->can('customers.manage');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Retailer $retailer): bool
    {
        return $user->can('customers.manage');
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Retailer $retailer): bool
    {
        return $user->can('customers.manage');
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Retailer $retailer): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Retailer $retailer): bool
    {
        return false;
    }
}
