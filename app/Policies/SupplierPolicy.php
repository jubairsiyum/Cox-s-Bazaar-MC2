<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;

/**
 * Suppliers are managed by staff only. Suppliers have no logins, so every
 * ability is decided by the staff permissions.
 */
class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('suppliers.view') || $user->can('suppliers.manage');
    }

    public function view(User $user, Supplier $supplier): bool
    {
        return $user->can('suppliers.view') || $user->can('suppliers.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('suppliers.manage');
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $user->can('suppliers.manage');
    }

    public function toggleStatus(User $user, Supplier $supplier): bool
    {
        return $user->can('suppliers.manage');
    }

    public function delete(User $user, Supplier $supplier): bool
    {
        return $user->can('suppliers.manage');
    }

    public function import(User $user): bool
    {
        return $user->can('suppliers.manage');
    }
}
