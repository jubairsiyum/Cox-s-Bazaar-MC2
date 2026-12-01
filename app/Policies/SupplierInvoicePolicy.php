<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\BranchScope;

/**
 * Supplier invoices are generated and viewed in the Supplier Due section. Viewing
 * follows the branch the invoice was received at; generating needs the
 * supplier-dues.manage permission.
 */
class SupplierInvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyPermission(['supplier-dues.view', 'supplier-dues.manage']);
    }

    public function view(User $user, SupplierInvoice $supplierInvoice): bool
    {
        return $this->viewAny($user)
            && BranchScope::canAccess($user, $supplierInvoice->location_id);
    }

    public function create(User $user): bool
    {
        return $user->can('supplier-dues.manage');
    }
}
