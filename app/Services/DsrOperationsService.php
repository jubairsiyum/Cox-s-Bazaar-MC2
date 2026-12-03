<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccountEntryStatus;
use App\Enums\ProductUnitStatus;
use App\Enums\SalesInvoiceStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Account;
use App\Models\AccountTransfer;
use App\Models\DsrCashDeposit;
use App\Models\DsrCashMovement;
use App\Models\DsrProfile;
use App\Models\DsrSettlement;
use App\Models\DsrStockMovement;
use App\Models\DsrStockReturn;
use App\Models\Location;
use App\Models\ProductUnit;
use App\Models\Retailer;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\StockTransfer;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Owns representative-assigned stock movements shared by SR and DSR profiles.
 * An issue is never a sale or a retailer receivable.
 */
class DsrOperationsService
{
    /**
     * Return the current positive hand-stock balance for one representative.
     *
     * The balance is intentionally calculated from the movement ledger on every
     * request so accepted transfers, sales, returns, and adjustments are all
     * reflected without a cached or separately maintained quantity.
     *
     * @return Collection<int, DsrStockMovement>
     */
    public function currentStock(DsrProfile $profile): Collection
    {
        return DsrStockMovement::query()
            ->where('dsr_profile_id', $profile->id)
            ->with('unit.product')
            ->selectRaw('unit_id, SUM(quantity) as quantity, SUM(quantity * unit_value) as value')
            ->groupBy('unit_id')
            ->havingRaw('SUM(quantity) > 0')
            ->get();
    }

    /**
     * Return the latest representative stock movements.
     *
     * @return Collection<int, DsrStockMovement>
     */
    public function recentStockMovements(DsrProfile $profile, int $limit = 30): Collection
    {
        return DsrStockMovement::query()
            ->where('dsr_profile_id', $profile->id)
            ->with(['unit.product', 'location', 'reference'])
            ->latest('movement_date')
            ->limit($limit)
            ->get();
    }

    /**
     * Post the actual quantities accepted by an SR/DSR for a dispatched
     * transfer. The source was already deducted at dispatch; any shortage is
     * returned to that source before the representative ledger is credited.
     *
     * @param  array<int|string, int|string>  $receivedQuantities
     */
    public function receiveTransfer(StockTransfer $transfer, array $receivedQuantities, int $approverId): void
    {
        $profile = DsrProfile::query()->whereKey($transfer->to_dsr_profile_id)->lockForUpdate()->firstOrFail();
        abort_unless($this->canOperate($profile), 422, 'The representative is inactive; stock cannot be received.');

        $items = $transfer->items()->with(['unit.product', 'productUnits'])->lockForUpdate()->get();

        foreach ($items as $item) {
            $received = max(0, (int) ($receivedQuantities[$item->id] ?? 0));
            $dispatched = $item->dispatchedQty() > 0 ? $item->dispatchedQty() : (int) $item->quantity;

            if ($received > $dispatched) {
                throw ValidationException::withMessages([
                    "received_quantities.{$item->id}" => 'Received quantity cannot exceed the dispatched quantity.',
                ]);
            }

            $difference = $dispatched - $received;
            if ($difference > 0) {
                StockService::transferIn(
                    $item->unit,
                    $difference,
                    $transfer,
                    "Short receipt returned to {$transfer->fromLocation?->name}.",
                    $transfer->from_location_id,
                );
            }

            if ($received > 0) {
                $item->unit->loadMissing('product');
                DsrStockMovement::create([
                    'dsr_profile_id' => $profile->id,
                    'unit_id' => $item->unit_id,
                    'location_id' => $transfer->from_location_id,
                    'type' => 'issue',
                    'quantity' => $received,
                    'unit_value' => MoneyMath::clean((string) ($item->unit->product?->purchase_price ?? '0.00')),
                    'issue_reference' => $transfer->reference_no,
                    'reference_type' => $transfer->getMorphClass(),
                    'reference_id' => $transfer->id,
                    'movement_date' => now(),
                    'note' => "Received by {$profile->representative_type} {$profile->dsr_no} from stock transfer {$transfer->reference_no}.",
                    'created_by' => $approverId,
                ]);

                abort_unless($this->isBrandAllowed($profile, $item->unit), 422, 'The representative is not assigned to this product brand.');
            }

            $productUnits = $item->productUnits->values();
            $productUnits->each(function (ProductUnit $productUnit, int $index) use ($received, $transfer): void {
                $productUnit->update([
                    'status' => $index < $received ? ProductUnitStatus::InStock->value : ProductUnitStatus::InStock->value,
                    'location_id' => $index < $received ? null : $transfer->from_location_id,
                ]);
            });

            $item->update(['received_quantity' => $received]);
        }
    }

    public function issue(DsrProfile $dsr, Unit $unit, int $quantity, ?int $locationId = null, ?Model $reference = null, ?string $issueReference = null): DsrStockMovement
    {
        if ($quantity < 1) {
            throw new InvalidArgumentException('Issue quantity must be at least 1.');
        }

        return DB::transaction(function () use ($dsr, $unit, $quantity, $locationId, $reference, $issueReference): DsrStockMovement {
            $mainWarehouse = Location::mainWarehouse();
            $warehouse = $mainWarehouse?->id;
            if ($warehouse === null || ($locationId !== null && $locationId !== $warehouse)) {
                throw new InvalidArgumentException('A main warehouse is required for DSR issues.');
            }
            $unit->loadMissing('product');
            abort_unless($this->isBrandAllowed($dsr, $unit), 422, 'The representative is not assigned to this product brand.');
            $costValue = MoneyMath::clean((string) ($unit->product?->purchase_price ?? '0.00'));
            $issueReference ??= NumberingService::next('dsr_issue_prefix', 'DSI');

            $movement = DsrStockMovement::create([
                'dsr_profile_id' => $dsr->id,
                'unit_id' => $unit->id,
                'location_id' => $warehouse,
                'type' => 'issue',
                'quantity' => $quantity,
                'unit_value' => $costValue,
                'issue_reference' => $issueReference,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'movement_date' => now(),
                'note' => "Issued from {$mainWarehouse->name} to {$dsr->representative_type} {$dsr->dsr_no}.",
                'created_by' => Auth::id(),
            ]);

            try {
                StockService::sell($unit, $quantity, $reference ?? $movement, "Issue {$issueReference} from {$mainWarehouse->name} to {$dsr->representative_type} {$dsr->dsr_no}.", $warehouse);
            } catch (\Throwable $exception) {
                $movement->delete();
                throw $exception;
            }

            return $movement;
        });
    }

    public function returnToWarehouse(DsrProfile $dsr, Unit $unit, int $quantity, ?int $locationId = null, ?string $note = null, ?Model $reference = null): DsrStockMovement
    {
        return DB::transaction(function () use ($dsr, $unit, $quantity, $locationId, $note, $reference): DsrStockMovement {
            $lockedUnit = Unit::query()->whereKey($unit->id)->lockForUpdate()->firstOrFail();
            $available = $this->quantity((int) $dsr->id, (int) $lockedUnit->id);
            if ($quantity < 1 || $available < $quantity) {
                throw InsufficientStockException::for('Representative assigned stock', $available, $quantity);
            }

            $warehouseId = Location::mainWarehouse()?->id;
            if ($warehouseId === null || ($locationId !== null && $locationId !== $warehouseId)) {
                throw new InvalidArgumentException('Returned stock must be received by the main warehouse.');
            }

            $movement = DsrStockMovement::create([
                'dsr_profile_id' => $dsr->id,
                'unit_id' => $lockedUnit->id,
                'location_id' => $warehouseId,
                'type' => 'return',
                'quantity' => -$quantity,
                'unit_value' => '0.00',
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'note' => $note ?? "Returned to main warehouse by {$dsr->dsr_no}.",
                'movement_date' => now(),
                'created_by' => Auth::id(),
            ]);

            try {
                StockService::restock($lockedUnit, $quantity, $reference ?? $movement, $note ?? "Returned by {$dsr->representative_type} {$dsr->dsr_no}.", $warehouseId);
            } catch (\Throwable $exception) {
                $movement->delete();
                throw $exception;
            }

            return $movement;
        });
    }

    public function approveStockReturn(DsrStockReturn $stockReturn, int $approverId): void
    {
        DB::transaction(function () use ($stockReturn, $approverId): void {
            $locked = DsrStockReturn::query()->with('items')->whereKey($stockReturn->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                return;
            }

            $profile = DsrProfile::query()->whereKey($locked->dsr_profile_id)->lockForUpdate()->firstOrFail();
            abort_unless($this->canOperate($profile), 422, 'The representative is inactive; stock return cannot be approved against their account.');
            $warehouseId = Location::mainWarehouse()?->id;
            abort_if($warehouseId === null || (int) $locked->location_id !== (int) $warehouseId, 422, 'The return destination must be the Main Warehouse.');

            foreach ($locked->items->sortBy('unit_id') as $item) {
                $unit = Unit::query()->whereKey($item->unit_id)->lockForUpdate()->firstOrFail();
                $this->returnToWarehouse(
                    $profile,
                    $unit,
                    (int) $item->quantity,
                    $warehouseId,
                    "Approved return {$locked->return_no} by warehouse user {$approverId}.",
                    $locked,
                );
                $item->update(['approved_quantity' => $item->quantity]);
            }

            $locked->update(['status' => 'approved', 'approved_by' => $approverId, 'approved_at' => now()]);
        });
    }

    public function recordDamage(DsrProfile $dsr, Unit $unit, int $quantity, ?string $note = null): DsrStockMovement
    {
        if (blank($note)) {
            throw new InvalidArgumentException('A reason is required to record damaged stock.');
        }

        return DB::transaction(function () use ($dsr, $unit, $quantity, $note): DsrStockMovement {
            Unit::query()->whereKey($unit->id)->lockForUpdate()->firstOrFail();
            $available = $this->quantity((int) $dsr->id, (int) $unit->id);
            if ($quantity < 1 || $available < $quantity) {
                throw InsufficientStockException::for('Representative assigned stock', $available, $quantity);
            }

            return DsrStockMovement::create([
                'dsr_profile_id' => $dsr->id,
                'unit_id' => $unit->id,
                'type' => 'damaged',
                'quantity' => -$quantity,
                'unit_value' => '0.00',
                'movement_date' => now(),
                'note' => $note,
                'created_by' => Auth::id(),
            ]);
        });
    }

    public function adjustAssignedStock(DsrProfile $dsr, Unit $unit, int $signedQuantity, int $locationId, int $approvedBy, string $reason): DsrStockMovement
    {
        if ($signedQuantity === 0 || blank($reason)) {
            throw new InvalidArgumentException('A non-zero stock adjustment and reason are required.');
        }

        return DB::transaction(function () use ($dsr, $unit, $signedQuantity, $locationId, $approvedBy, $reason): DsrStockMovement {
            Unit::query()->whereKey($unit->id)->lockForUpdate()->firstOrFail();
            $unit->loadMissing('product');
            if ($signedQuantity > 0) {
                abort_unless($this->isBrandAllowed($dsr, $unit), 422, 'The representative is not assigned to this product brand.');
            }
            $current = $this->quantity((int) $dsr->id, (int) $unit->id);
            if ($signedQuantity < 0 && $current < abs($signedQuantity)) {
                throw InsufficientStockException::for('Representative assigned stock', $current, abs($signedQuantity));
            }

            $mainWarehouseId = Location::mainWarehouse()?->id;
            if ($mainWarehouseId === null || $locationId !== $mainWarehouseId) {
                throw new InvalidArgumentException('Assigned stock adjustments must be reconciled against the Main Warehouse.');
            }

            $movement = DsrStockMovement::create([
                'dsr_profile_id' => $dsr->id,
                'unit_id' => $unit->id,
                'location_id' => $locationId,
                'type' => 'adjustment',
                'quantity' => $signedQuantity,
                'unit_value' => '0.00',
                'movement_date' => now(),
                'note' => "Approved adjustment by user {$approvedBy}: {$reason}",
                'created_by' => $approvedBy,
            ]);

            if ($signedQuantity > 0) {
                StockService::sell($unit, $signedQuantity, $movement, "Approved issue adjustment for {$dsr->dsr_no}: {$reason}", $locationId);
            } else {
                StockService::restock($unit, abs($signedQuantity), $movement, "Approved return adjustment for {$dsr->dsr_no}: {$reason}", $locationId);
            }

            return $movement;
        });
    }

    /**
     * Consumes representative hand stock for a posted field sale.
     *
     * Business rules enforced:
     * - Locks each unit row to prevent race conditions on stock reads
     * - Validates sufficient stock available before consumption
     * - Enforces brand restrictions when brand assignments exist
     * - Creates negative stock movement records for each line item
     * - Throws InsufficientStockException if stock unavailable
     *
     * @throws InsufficientStockException When representative lacks sufficient stock
     */
    public function consumeForSale(SalesInvoice $invoice): void
    {
        if ($invoice->dsr_profile_id === null) {
            return;
        }

        $invoice->loadMissing('items.unit.product');
        $profile = DsrProfile::query()->with('brandAssignments.brand')->findOrFail($invoice->dsr_profile_id);
        $assignedBrandIds = $profile->brandAssignments->where('active', true)->filter(fn ($assignment) => $assignment->brand !== null)->pluck('brand_id');
        foreach ($invoice->items->sortBy('unit_id') as $item) {
            // Lock the catalog row as the serialization point for this SKU.
            // Every DSR issue/sale for a unit then observes the latest ledger sum.
            Unit::query()->whereKey($item->unit_id)->lockForUpdate()->firstOrFail();
            $available = $this->quantity($invoice->dsr_profile_id, (int) $item->unit_id);
            if ($available < (int) $item->quantity) {
                $stockName = $invoice->dsr?->isDsr() ? 'DSR hand stock' : 'SR assigned stock';
                throw InsufficientStockException::for($stockName, $available, (int) $item->quantity);
            }

            // Enforce brand assignment restriction when configured
            if ($assignedBrandIds->isNotEmpty()) {
                $brandId = $item->unit?->product?->brand_id;
                abort_unless($brandId !== null && $assignedBrandIds->contains((int) $brandId), 403, 'This representative is not assigned to the selected product brand.');
            }

            DsrStockMovement::create([
                'dsr_profile_id' => $invoice->dsr_profile_id,
                'unit_id' => $item->unit_id,
                'type' => 'sale',
                'quantity' => -(int) $item->quantity,
                'unit_value' => MoneyMath::clean((string) ($item->unit?->product?->purchase_price ?? '0.00')),
                'reference_type' => $invoice->getMorphClass(),
                'reference_id' => $invoice->id,
                'movement_date' => $invoice->invoice_date ?? now(),
                'created_by' => Auth::id(),
            ]);
        }
    }

    public function reverseSale(SalesInvoice $invoice): void
    {
        if ($invoice->dsr_profile_id === null) {
            return;
        }

        DsrStockMovement::query()
            ->where('dsr_profile_id', $invoice->dsr_profile_id)
            ->where('reference_type', $invoice->getMorphClass())
            ->where('reference_id', $invoice->id)
            ->where('type', 'sale')
            ->get()
            ->each(function (DsrStockMovement $movement) use ($invoice): void {
                DsrStockMovement::create([
                    'dsr_profile_id' => $movement->dsr_profile_id,
                    'unit_id' => $movement->unit_id,
                    'type' => 'sale_return',
                    'quantity' => abs((int) $movement->quantity),
                    'unit_value' => $movement->unit_value,
                    'reference_type' => $invoice->getMorphClass(),
                    'reference_id' => $invoice->id,
                    'movement_date' => now(),
                    'note' => "Reversal of voided invoice {$invoice->invoice_no}.",
                    'created_by' => Auth::id(),
                ]);
            });
    }

    public function receiveCustomerReturn(SalesReturn $return): void
    {
        $return->loadMissing(['items.unit', 'salesInvoice']);
        $profileId = $return->salesInvoice?->dsr_profile_id;
        if ($profileId === null) {
            return;
        }

        foreach ($return->items->where('restock', true)->sortBy('unit_id') as $item) {
            Unit::query()->whereKey($item->unit_id)->lockForUpdate()->firstOrFail();
            DsrStockMovement::create([
                'dsr_profile_id' => $profileId,
                'unit_id' => $item->unit_id,
                'type' => 'sale_return',
                'quantity' => (int) $item->quantity,
                'unit_value' => $item->unit_price,
                'reference_type' => $return->getMorphClass(),
                'reference_id' => $return->id,
                'movement_date' => $return->return_date ?? now(),
                'note' => "Approved retailer return {$return->return_no} restored to representative stock.",
                'created_by' => Auth::id(),
            ]);
        }
    }

    public function quantity(int $dsrId, int $unitId): int
    {
        return (int) DsrStockMovement::query()
            ->where('dsr_profile_id', $dsrId)
            ->where('unit_id', $unitId)
            ->sum('quantity');
    }

    public function remainingValue(int $dsrId): float
    {
        return round((float) DsrStockMovement::query()
            ->where('dsr_profile_id', $dsrId)
            ->selectRaw('COALESCE(SUM(quantity * unit_value), 0) as value')
            ->value('value'), 2);
    }

    /**
     * Validates whether the DSR/SR can operate based on status.
     *
     * @return bool True if representative and their user account are both active
     */
    public function canOperate(DsrProfile $dsr): bool
    {
        return $dsr->status === 'active'
            && $dsr->user?->isActive();
    }

    /**
     * Validates whether the representative can handle cash custody operations.
     *
     * @return bool True if representative is active and is DSR or SR type
     */
    public function canHandleCash(DsrProfile $dsr): bool
    {
        return $this->canOperate($dsr) && ($dsr->isDsr() || $dsr->isSr());
    }

    /**
     * Validates whether the representative can record customer collections.
     *
     * @return bool True if representative is active and is DSR or SR type
     */
    public function canCollect(DsrProfile $profile): bool
    {
        return $this->canOperate($profile) && in_array($profile->representative_type, ['dsr', 'sr'], true);
    }

    /**
     * Validates whether a retailer is assigned to the representative.
     *
     * Business rules:
     * - SR users: can work with ANY active retailer (no assignment restriction)
     * - DSR users: only retailers with active assignment records in dsr_retailers table
     * - Inactive retailers or customers are excluded regardless of assignment
     *
     * @param  DsrProfile  $profile  The representative profile
     * @param  int  $customerId  The customer ID to validate
     * @return bool True if the retailer is accessible by this representative
     */
    public function retailerIsAssigned(DsrProfile $profile, int $customerId): bool
    {
        $retailerQuery = Retailer::query()
            ->where('customer_id', $customerId)
            ->where('status', 'active')
            ->whereHas('customer', fn ($query) => $query->active());

        // SR can work with any active retailer
        if ($profile->isSr()) {
            return $retailerQuery->exists();
        }

        // DSR requires explicit assignment
        return $retailerQuery
            ->whereHas('assignments', fn ($query) => $query->where('dsr_profile_id', $profile->id)->where('active', true))
            ->exists();
    }

    /**
     * Validates whether the representative is allowed to handle the product brand.
     *
     * Business rules:
     * - If NO brand assignments exist for the profile, ALL brands are allowed
     * - If brand assignments exist, only products matching assigned brands are allowed
     * - Used to enforce brand-based territory or product line restrictions
     *
     * @param  DsrProfile  $profile  The representative profile
     * @param  Unit  $unit  The product unit to validate
     * @return bool True if the brand is allowed
     */
    public function isBrandAllowed(DsrProfile $profile, Unit|int $unitId): bool
    {
        $unit = $unitId instanceof Unit ? $unitId : Unit::query()->with('product')->findOrFail($unitId);
        $assignedBrandIds = $profile->brandAssignments()->where('active', true)->whereHas('brand')->pluck('brand_id');
        if ($assignedBrandIds->isEmpty()) {
            return true;
        }

        return $unit->product?->brand_id !== null && $assignedBrandIds->contains((int) $unit->product->brand_id);
    }

    /**
     * Calculate current cash held by a DSR/SR from DsrCashMovement ledger.
     *
     * This is the authoritative source for cash custody balance.
     * Positive movements: collections, advances
     * Negative movements: deposits, reimbursements
     *
     * @param  DsrProfile  $profile  The DSR/SR profile
     * @return string The cash held amount as a string for MoneyMath operations
     */
    public function cashHeld(DsrProfile $profile): string
    {
        $sum = DsrCashMovement::query()->where('dsr_profile_id', $profile->id)->sum('amount');

        return MoneyMath::max('0.00', (string) $sum);
    }

    public function recordDeposit(DsrProfile $dsr, array $data, int $userId): DsrCashDeposit
    {
        return DB::transaction(function () use ($dsr, $data, $userId): DsrCashDeposit {
            return DsrCashDeposit::create([
                ...$data,
                'dsr_profile_id' => $dsr->id,
                'status' => 'pending',
                'created_by' => $userId,
            ]);
        });
    }

    /**
     * Approves a pending DSR cash deposit and transfers custody to office account.
     *
     * Business rules enforced:
     * - Validates deposit amount does not exceed current cash custody balance
     * - Creates AccountTransfer from custody account to target office account (NOT revenue)
     * - Creates negative DsrCashMovement to track custody reduction
     * - Deposit is a custody transfer, NOT an income/revenue transaction
     * - Only processes deposits with 'pending' status (idempotent)
     *
     * @param  DsrCashDeposit  $deposit  The pending deposit to approve
     * @param  int  $userId  The user ID approving the deposit
     *
     * @throws HttpResponseException When validation fails
     */
    public function approveDeposit(DsrCashDeposit $deposit, int $userId): void
    {
        DB::transaction(function () use ($deposit, $userId): void {
            $locked = DsrCashDeposit::query()->lockForUpdate()->findOrFail($deposit->id);
            if ($locked->status !== 'pending') {
                return;
            }

            $profile = DsrProfile::query()->whereKey($locked->dsr_profile_id)->lockForUpdate()->firstOrFail();
            $cashHeld = DsrCashMovement::query()->where('dsr_profile_id', $profile->id)->sum('amount');
            abort_if(MoneyMath::comp((string) $locked->amount, (string) $cashHeld) > 0, 422, 'Deposit exceeds the representative cash currently held.');

            // A representative remittance transfers custody into the office;
            // it is not revenue and creates no income transaction.
            $custodyAccount = Account::query()->where('name', "Representative Cash Custody — {$profile->dsr_no}")->lockForUpdate()->firstOrFail();
            $transfer = AccountTransfer::create([
                'from_account_id' => $custodyAccount->id,
                'to_account_id' => $locked->account_id,
                'amount' => $locked->amount,
                'transfer_date' => $locked->deposit_date,
                'method' => 'cash',
                'reference_no' => $locked->reference_no,
                'note' => "Office cash remittance from {$profile->representative_type} {$profile->dsr_no}.",
                'status' => AccountEntryStatus::Completed,
                'created_by' => $locked->created_by,
                'approved_by' => $userId,
                'approved_at' => now(),
            ]);
            app(AccountBalanceService::class)->applyTransfer($transfer);
            $locked->update(['account_transfer_id' => $transfer->id]);
            DsrCashMovement::create([
                'dsr_profile_id' => $locked->dsr_profile_id,
                'dsr_cash_deposit_id' => $locked->id,
                'type' => 'deposit',
                'amount' => '-'.MoneyMath::clean((string) $locked->amount),
                'movement_date' => $locked->deposit_date,
                'created_by' => $userId,
                'note' => $locked->note,
            ]);
            $locked->update(['status' => 'approved', 'approved_by' => $userId, 'approved_at' => now()]);
            AuditService::created($transfer, "Cash custody remittance {$locked->reference_no} transferred from representative account.");
        });
    }

    public function buildSettlement(DsrProfile $dsr, string $from, string $to): DsrSettlement
    {
        $periodStart = $from.' 00:00:00';
        $periodEnd = $to.' 23:59:59';
        $issued = DsrStockMovement::query()->where('dsr_profile_id', $dsr->id)->where('type', 'issue')->whereBetween('movement_date', [$periodStart, $periodEnd])->sum(DB::raw('quantity * unit_value'));
        $sold = SalesInvoice::query()->where('dsr_profile_id', $dsr->id)->where('status', SalesInvoiceStatus::Posted)->whereBetween('invoice_date', [$from.' 00:00:00', $to.' 23:59:59'])->sum('grand_total');
        $collected = $dsr->collections()->whereBetween('collection_date', [$from.' 00:00:00', $to.' 23:59:59'])->sum('amount');
        $deposited = $dsr->cashDeposits()->where('status', 'approved')->whereBetween('deposit_date', [$from.' 00:00:00', $to.' 23:59:59'])->sum('amount');
        $cashHeld = MoneyMath::max('0.00', (string) $dsr->cashMovements()->where('movement_date', '<=', $periodEnd)->sum('amount'));

        $settlement = DsrSettlement::query()
            ->where('dsr_profile_id', $dsr->id)
            ->whereDate('period_from', $from)
            ->whereDate('period_to', $to)
            ->first();

        if ($settlement === null) {
            $settlement = new DsrSettlement([
                'dsr_profile_id' => $dsr->id,
                'period_from' => $from,
                'period_to' => $to,
            ]);
        }
        if ($settlement->exists && in_array($settlement->status, ['approved', 'submitted', 'under_review'], true)) {
            return $settlement;
        }

        $settlement->fill([
            'issued_value' => $issued,
            'sold_value' => $sold,
            'collected_value' => $collected,
            'deposited_value' => $deposited,
            'cash_held_value' => $cashHeld,
            'status' => in_array($settlement->status, ['rejected', 'reopened'], true) ? $settlement->status : 'draft',
        ]);
        $settlement->save();

        $openingMovements = DsrStockMovement::query()
            ->where('dsr_profile_id', $dsr->id)
            ->where('movement_date', '<', $periodStart)
            ->select('unit_id', DB::raw('SUM(quantity) as quantity'))
            ->groupBy('unit_id')
            ->pluck('quantity', 'unit_id');
        $periodMovements = DsrStockMovement::query()
            ->where('dsr_profile_id', $dsr->id)
            ->whereBetween('movement_date', [$periodStart, $periodEnd])
            ->select('unit_id', 'type', DB::raw('SUM(quantity) as quantity'))
            ->groupBy('unit_id', 'type')
            ->get();

        foreach ($openingMovements->keys()->merge($periodMovements->pluck('unit_id'))->unique() as $unitId) {
            $opening = (int) ($openingMovements[$unitId] ?? 0);
            $movements = $periodMovements->where('unit_id', $unitId);
            $received = (int) $movements->where('type', 'issue')->sum('quantity');
            $soldQuantity = abs((int) $movements->where('type', 'sale')->sum('quantity'));
            $returned = abs((int) $movements->where('type', 'return')->sum('quantity'));
            $customerReturned = (int) $movements->where('type', 'sale_return')->sum('quantity');
            $damaged = abs((int) $movements->where('type', 'damaged')->sum('quantity'));
            $adjustments = (int) $movements->where('type', 'adjustment')->sum('quantity');
            $expected = $opening + $received - $soldQuantity - $returned + $customerReturned - $damaged + $adjustments;

            $settlement->items()->updateOrCreate(
                ['unit_id' => $unitId],
                ['opening_quantity' => $opening, 'received_quantity' => $received, 'sold_quantity' => $soldQuantity, 'returned_quantity' => $returned, 'customer_returned_quantity' => $customerReturned, 'damaged_quantity' => $damaged, 'adjusted_quantity' => $adjustments, 'expected_closing_quantity' => max(0, $expected)],
            );
        }

        return $settlement;
    }
}
