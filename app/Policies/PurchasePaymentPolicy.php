<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PurchasePayment;
use App\Models\User;
use App\Services\BranchScope;

/**
 * Supplier payments are recorded and reversed in Finance. They are applied the
 * moment they are recorded, so there is no edit or approval step.
 */
class PurchasePaymentPolicy
{
    /**
     * @var array<int, string>
     */
    protected const PERMISSIONS = [
        'purchase-invoices.view',
        'purchase-invoices.manage',
        'supplier-payments.view',
        'supplier-payments.manage',
    ];

    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission(self::PERMISSIONS);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyPermission(['supplier-payments.manage', 'finance.manage']);
    }

    public function delete(User $user, PurchasePayment $purchasePayment): bool
    {
        return $this->create($user)
            && BranchScope::canAccess($user, $purchasePayment->locationId());
    }
}
