<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\LocationScope;

/**
 * Purchases are received through the Purchase Orders section
 * (purchase-orders.manage) and managed from the Purchase Invoices register
 * (purchase-invoices.* permissions). Outlet Managers are limited to their
 * assigned location.
 */
class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission(['purchase-invoices.view', 'purchase-invoices.manage', 'purchase-invoices.post']);
    }

    public function view(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $this->viewAny($user)
            && LocationScope::canAccess($user, $purchaseOrder->location_id);
    }

    public function create(User $user): bool
    {
        return $user->can('purchase-orders.manage');
    }

    public function update(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->can('purchase-invoices.manage')
            && LocationScope::canAccess($user, $purchaseOrder->location_id);
    }

    public function delete(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $this->update($user, $purchaseOrder);
    }
}
