<?php

declare(strict_types=1);

namespace App\Services;

use App\Helpers\Money;
use App\Models\Customer;
use App\Models\CustomerCollection;
use App\Models\DsrCashDeposit;
use App\Models\DsrProfile;
use App\Models\DsrSettlement;
use App\Models\DsrStockReturn;
use App\Models\Location;
use App\Models\SalesInvoice;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * In-app notifications for SR / DSR field operations.
 *
 * Representative-targeted alerts pass locationId = null so they always surface
 * in that representative's personal feed, while management/warehouse alerts are
 * routed only to non-representative managers scoped to the Main Warehouse.
 */
class DsrNotifier
{
    public static function stockMovementRecorded(DsrProfile $dsr, string $movementType, ?string $issueReference, int $lineCount): void
    {
        $dsr->loadMissing('user');
        $repUser = $dsr->user;
        if ($repUser === null) {
            return;
        }

        $repLabel = strtoupper($dsr->representative_type ?? 'dsr').' '.$dsr->dsr_no;
        $label = match ($movementType) {
            'issue' => 'Stock issued',
            'return' => 'Stock returned to warehouse',
            'damage' => 'Damaged stock recorded',
            'adjustment_in', 'adjustment_out' => 'Hand stock adjusted',
            default => 'Hand stock updated',
        };
        $refText = $issueReference !== null ? " ({$issueReference})" : '';
        $type = in_array($movementType, ['damage', 'adjustment_out'], true) ? 'warning' : 'info';

        NotificationService::notify(
            $repUser,
            "{$label}{$refText}.",
            "{$lineCount} product line(s) updated on {$repLabel}'s hand-stock ledger.",
            route('dsrs.stock', $dsr),
            $type
        );
    }

    public static function saleRecorded(DsrProfile $dsr, SalesInvoice $invoice, Customer $customer): void
    {
        $dsr->loadMissing('user');
        if ($dsr->user !== null) {
            NotificationService::notify(
                $dsr->user,
                "Field sale '{$invoice->invoice_no}' posted.",
                sprintf(
                    '%s · Total: %s · Paid: %s.',
                    $customer->name,
                    Money::format($invoice->grand_total),
                    Money::format($invoice->paid_amount)
                ),
                route('dsrs.ledger', $dsr),
                'success'
            );
        }

        NotificationService::notifyMany(
            self::nonRepresentativeManagers('dsr.manage', $dsr->user_id),
            "Field sale posted by {$dsr->dsr_no}: {$invoice->invoice_no}",
            sprintf(
                '%s posted %s to %s · Total: %s · Paid: %s · Due: %s.',
                $dsr->user?->name ?? $dsr->dsr_no,
                $invoice->invoice_no,
                $customer->name,
                Money::format($invoice->grand_total),
                Money::format($invoice->paid_amount),
                Money::format($invoice->due_amount)
            ),
            route('dsrs.ledger', ['dsr' => $dsr, 'customer_id' => $customer->id]),
            'info',
            self::warehouseLocationId()
        );
    }

    public static function collectionRecorded(DsrProfile $dsr, CustomerCollection $collection): void
    {
        $dsr->loadMissing('user');
        $collection->loadMissing(['customer', 'allocations.salesInvoice']);
        $amountStr = Money::format($collection->amount);
        $customerName = $collection->customer?->name ?? 'Retailer';
        $invoiceLabels = $collection->allocations
            ->map(function ($allocation): ?string {
                $invoice = $allocation->salesInvoice;
                if ($invoice === null) {
                    return null;
                }

                $statusNote = (float) $invoice->due_amount <= 0
                    ? 'Cleared'
                    : 'Due: '.Money::format($invoice->due_amount);

                return "{$invoice->invoice_no} ({$statusNote})";
            })
            ->filter()
            ->implode(', ');
        $invoiceSuffix = $invoiceLabels !== '' ? " · Invoices: {$invoiceLabels}" : '';
        $ledgerUrl = route('dsrs.ledger', ['dsr' => $dsr, 'customer_id' => $collection->customer_id, 'tab' => 'collections']);

        if ($dsr->user !== null) {
            NotificationService::notify(
                $dsr->user,
                "Collection '{$collection->collection_no}' recorded.",
                "{$customerName} · {$amountStr} ({$collection->method->label()}){$invoiceSuffix}.",
                route('dsrs.collections', $dsr),
                'success'
            );
        }

        $recipients = self::nonRepresentativeManagers('dsr-settlements.manage', $dsr->user_id)
            ->merge(self::nonRepresentativeManagers('customer-collections.manage', $dsr->user_id));

        NotificationService::notifyMany(
            $recipients,
            "Due collected by {$dsr->dsr_no}: {$collection->collection_no}",
            sprintf(
                '%s collected %s from %s (%s)%s.',
                $dsr->user?->name ?? $dsr->dsr_no,
                $amountStr,
                $customerName,
                $collection->method->label(),
                $invoiceSuffix
            ),
            $ledgerUrl,
            'success',
            self::warehouseLocationId()
        );
    }

    public static function provisionalRetailerCreated(DsrProfile $dsr, Customer $customer): void
    {
        $dsr->loadMissing('user');

        if ($dsr->user !== null) {
            NotificationService::notify(
                $dsr->user,
                "Provisional retailer '{$customer->name}' added.",
                'First transaction requires full payment until office verification is completed.',
                route('dsrs.ledger', ['dsr' => $dsr, 'customer_id' => $customer->id]),
                'info'
            );
        }

        NotificationService::notifyMany(
            self::nonRepresentativeManagers('customers.manage', $dsr->user_id),
            "New provisional retailer '{$customer->name}' awaits verification.",
            sprintf('%s (%s) onboarded %s during field visit.', $dsr->user?->name ?? $dsr->dsr_no, $dsr->dsr_no, $customer->name),
            route('retailers.index', ['type' => 'provisional']),
            'warning',
            self::warehouseLocationId()
        );
    }

    public static function depositSubmitted(DsrProfile $dsr, DsrCashDeposit $deposit): void
    {
        $dsr->loadMissing('user');
        $deposit->loadMissing('account');
        $amountStr = Money::format($deposit->amount);

        if ($dsr->user !== null) {
            NotificationService::notify(
                $dsr->user,
                "Cash deposit '{$deposit->reference_no}' submitted.",
                "{$amountStr} to ".($deposit->account?->name ?? 'office account').' is awaiting approval.',
                route('dsrs.deposits', $dsr),
                'info'
            );
        }

        NotificationService::notifyMany(
            self::nonRepresentativeManagers('dsr-settlements.manage', $dsr->user_id),
            "Cash deposit '{$deposit->reference_no}' awaits approval.",
            sprintf('%s submitted %s to %s.', $dsr->user?->name ?? $dsr->dsr_no, $amountStr, $deposit->account?->name ?? 'office account'),
            route('dsrs.deposits.queue'),
            'warning',
            self::warehouseLocationId()
        );
    }

    public static function depositApproved(DsrCashDeposit $deposit, User $approver): void
    {
        $deposit->loadMissing(['dsr.user', 'account']);
        $dsr = $deposit->dsr;
        if ($dsr === null || $dsr->user === null) {
            return;
        }

        NotificationService::notify(
            $dsr->user,
            "Cash deposit '{$deposit->reference_no}' approved.",
            sprintf(
                '%s to %s was approved by %s.',
                Money::format($deposit->amount),
                $deposit->account?->name ?? 'office account',
                $approver->name
            ),
            route('dsrs.deposits', $dsr),
            'success'
        );
    }

    public static function stockReturnSubmitted(DsrStockReturn $stockReturn): void
    {
        $stockReturn->loadMissing(['representative.user', 'items']);
        $dsr = $stockReturn->representative;
        if ($dsr === null) {
            return;
        }

        $totalUnits = (int) $stockReturn->items->sum('quantity');

        if ($dsr->user !== null) {
            NotificationService::notify(
                $dsr->user,
                "Stock return '{$stockReturn->return_no}' submitted.",
                "{$totalUnits} unit(s) awaiting warehouse confirmation.",
                route('dsrs.stock', $dsr),
                'info'
            );
        }

        NotificationService::notifyMany(
            self::nonRepresentativeManagers('dsr-stock.manage', $stockReturn->requested_by),
            "Stock return '{$stockReturn->return_no}' awaits warehouse confirmation.",
            sprintf('%s requested to return %d unit(s) to Main Warehouse.', $dsr->user?->name ?? $dsr->dsr_no, $totalUnits),
            route('dsrs.stock-returns.index'),
            'warning',
            self::warehouseLocationId()
        );
    }

    public static function stockReturnApproved(DsrStockReturn $stockReturn, User $approver): void
    {
        $stockReturn->loadMissing(['representative.user']);
        $dsr = $stockReturn->representative;
        if ($dsr === null || $dsr->user === null) {
            return;
        }

        NotificationService::notify(
            $dsr->user,
            "Stock return '{$stockReturn->return_no}' approved.",
            "Warehouse ({$approver->name}) confirmed receipt and updated your hand stock.",
            route('dsrs.stock', $dsr),
            'success'
        );
    }

    public static function stockReturnRejected(DsrStockReturn $stockReturn, User $reviewer, string $reason): void
    {
        $stockReturn->loadMissing(['representative.user']);
        $dsr = $stockReturn->representative;
        if ($dsr === null || $dsr->user === null) {
            return;
        }

        NotificationService::notify(
            $dsr->user,
            "Stock return '{$stockReturn->return_no}' rejected.",
            "{$reviewer->name} rejected the return request. Reason: {$reason}",
            route('dsrs.stock', $dsr),
            'error'
        );
    }

    public static function settlementSubmitted(DsrProfile $dsr, DsrSettlement $settlement): void
    {
        $dsr->loadMissing('user');
        $period = $settlement->period_from?->format('d M Y').' - '.$settlement->period_to?->format('d M Y');

        if ($dsr->user !== null) {
            NotificationService::notify(
                $dsr->user,
                'Settlement submitted for review.',
                "Period {$period} is awaiting office review.",
                route('dsrs.settlement', $dsr),
                'info'
            );
        }

        NotificationService::notifyMany(
            self::nonRepresentativeManagers('dsr-settlements.manage', $dsr->user_id),
            "Settlement awaits review: {$dsr->dsr_no}",
            sprintf('%s submitted settlement for %s.', $dsr->user?->name ?? $dsr->dsr_no, $period),
            route('dsrs.settlements.queue'),
            'warning',
            self::warehouseLocationId()
        );
    }

    public static function settlementReviewed(DsrSettlement $settlement, string $decision, User $reviewer, ?string $note = null): void
    {
        $settlement->loadMissing('dsr.user');
        $dsr = $settlement->dsr;
        if ($dsr === null || $dsr->user === null) {
            return;
        }

        $isRejected = $decision === 'rejected';
        $title = $isRejected ? 'Settlement rejected.' : 'Settlement marked under review.';
        $body = $isRejected
            ? "{$reviewer->name} rejected your settlement.".($note ? " Note: {$note}" : '')
            : "{$reviewer->name} is reviewing your settlement.";

        NotificationService::notify(
            $dsr->user,
            $title,
            $body,
            route('dsrs.settlement', $dsr),
            $isRejected ? 'error' : 'warning'
        );
    }

    public static function settlementApproved(DsrSettlement $settlement, User $approver): void
    {
        $settlement->loadMissing('dsr.user');
        $dsr = $settlement->dsr;
        if ($dsr === null || $dsr->user === null) {
            return;
        }

        NotificationService::notify(
            $dsr->user,
            'Settlement approved.',
            "Your settlement was approved by {$approver->name}.",
            route('dsrs.settlement', $dsr),
            'success'
        );
    }

    public static function settlementReopened(DsrSettlement $settlement, User $admin, string $reason): void
    {
        $settlement->loadMissing('dsr.user');
        $dsr = $settlement->dsr;
        if ($dsr === null || $dsr->user === null) {
            return;
        }

        NotificationService::notify(
            $dsr->user,
            'Settlement reopened for correction.',
            "{$admin->name} reopened your settlement. Reason: {$reason}",
            route('dsrs.settlement', $dsr),
            'warning'
        );
    }

    /**
     * @return Collection<int, User>
     */
    private static function nonRepresentativeManagers(string $permission, ?int $excludeUserId = null): Collection
    {
        return User::query()
            ->active()
            ->where(function ($query) use ($permission): void {
                $query->permission($permission)
                    ->orWhereHas('roles', fn ($role) => $role->where('name', 'Super Admin'));
            })
            ->get()
            ->reject(fn (User $user): bool => ($excludeUserId !== null && $user->id === $excludeUserId) || $user->isFieldRepresentative())
            ->values();
    }

    private static function warehouseLocationId(): ?int
    {
        return Location::mainWarehouse()?->id;
    }
}
