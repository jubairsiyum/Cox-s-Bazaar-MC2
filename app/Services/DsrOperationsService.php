<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccountEntryStatus;
use App\Enums\AccountType;
use App\Enums\ProductUnitStatus;
use App\Enums\SalesInvoiceStatus;
use App\Enums\StockTransferStatus;
use App\Exceptions\InsufficientStockException;
use App\Helpers\Money;
use App\Models\Account;
use App\Models\AccountTransfer;
use App\Models\DsrCashDeposit;
use App\Models\DsrCashMovement;
use App\Models\DsrDueMovement;
use App\Models\DsrProfile;
use App\Models\DsrSettlement;
use App\Models\DsrStockMovement;
use App\Models\DsrStockReturn;
use App\Models\DsrStockReturnItem;
use App\Models\Location;
use App\Models\ProductUnit;
use App\Models\Retailer;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection as SupportCollection;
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
        $stock = DsrStockMovement::query()
            ->where('dsr_profile_id', $profile->id)
            ->with('unit.product')
            ->selectRaw('unit_id, SUM(quantity) as quantity, SUM(quantity * unit_value) as value')
            ->groupBy('unit_id')
            ->havingRaw('SUM(quantity) > 0')
            ->get();

        if ($stock->isEmpty()) {
            return $stock;
        }

        $productIds = $stock->map(fn (DsrStockMovement $row): ?int => $row->unit?->product_id)
            ->filter()
            ->unique()
            ->values();

        $heldUnitsByProduct = $productIds->isEmpty()
            ? collect()
            : ProductUnit::query()
                ->whereNull('location_id')
                ->where('status', ProductUnitStatus::InStock->value)
                ->whereIn('product_id', $productIds)
                ->whereHas('transferItems.transfer', function ($query) use ($profile): void {
                    $query->where('to_dsr_profile_id', $profile->id)
                        ->where('status', StockTransferStatus::Received);
                })
                ->orderByDesc('id')
                ->get()
                ->groupBy('product_id');

        $stock->each(function (DsrStockMovement $row) use ($heldUnitsByProduct): void {
            $productId = $row->unit?->product_id;
            $imeis = $productId === null
                ? collect()
                : $heldUnitsByProduct->get($productId, collect())
                    ->take((int) $row->quantity)
                    ->values();
            $row->setAttribute('held_imeis', $imeis);
        });

        return $stock;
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
            ->with([
                'unit.product',
                'location',
                'reference' => function (MorphTo $morphTo): void {
                    $morphTo->morphWith([
                        StockTransfer::class => ['fromLocation', 'toDsrProfile.user', 'items.productUnits'],
                        SalesInvoice::class => ['customer'],
                        DsrStockReturn::class => ['location'],
                        SalesReturn::class => ['customer'],
                    ]);
                },
            ])
            ->latest('movement_date')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Build a dynamic timeline of stock movements for Hand Stock & My Workspace,
     * including open incoming transfers, pending return requests, and posted
     * ledger movements with explicit source -> destination tracking and live statuses.
     *
     * @return SupportCollection<int, array<string, mixed>>
     */
    public function presentStockMovementTimeline(DsrProfile $profile, ?User $viewer = null, int $limit = 30): SupportCollection
    {
        $repHolder = $this->representativeHolderLabel($profile);

        $openTransfers = StockTransfer::query()
            ->where('to_dsr_profile_id', $profile->id)
            ->whereIn('status', [StockTransferStatus::Draft, StockTransferStatus::InTransit])
            ->with(['fromLocation', 'toDsrProfile.user', 'items.unit.product', 'items.productUnits'])
            ->latest('transfer_date')
            ->limit($limit)
            ->get()
            ->flatMap(fn (StockTransfer $transfer): SupportCollection => $transfer->items->map(
                fn (StockTransferItem $item): array => $this->formatOpenTransferItemEntry($profile, $transfer, $item, $repHolder, $viewer)
            ));

        $pendingReturns = $profile->stockReturns()
            ->where('status', 'pending')
            ->with(['location', 'items.unit.product'])
            ->latest('requested_at')
            ->limit($limit)
            ->get()
            ->flatMap(fn (DsrStockReturn $stockReturn): SupportCollection => $stockReturn->items->map(
                fn (DsrStockReturnItem $item): array => $this->formatPendingReturnItemEntry($profile, $stockReturn, $item, $repHolder)
            ));

        $ledgerRows = $this->recentStockMovements($profile, $limit)->map(
            fn (DsrStockMovement $movement): array => $this->formatMovementEntry($profile, $movement, $repHolder, $viewer)
        );

        return $openTransfers
            ->concat($pendingReturns)
            ->concat($ledgerRows)
            ->sortByDesc('sort_at')
            ->take($limit)
            ->values();
    }

    /**
     * Resolve one scoped single-product movement entry for printing with IMEIs.
     *
     * @return array<string, mixed>
     */
    public function findPrintableStockMovement(DsrProfile $profile, string $kind, int $entryId, ?User $viewer = null): array
    {
        $repHolder = $this->representativeHolderLabel($profile);

        if ($kind === 'transfer_item') {
            $item = StockTransferItem::query()
                ->whereKey($entryId)
                ->whereHas('transfer', fn ($query) => $query->where('to_dsr_profile_id', $profile->id))
                ->with(['transfer.fromLocation', 'transfer.toDsrProfile.user', 'unit.product', 'productUnits'])
                ->firstOrFail();

            return $this->formatOpenTransferItemEntry($profile, $item->transfer, $item, $repHolder, $viewer);
        }

        if ($kind === 'return_item') {
            $item = DsrStockReturnItem::query()
                ->whereKey($entryId)
                ->whereHas('stockReturn', fn ($query) => $query->where('dsr_profile_id', $profile->id))
                ->with(['stockReturn.location', 'unit.product'])
                ->firstOrFail();

            return $this->formatPendingReturnItemEntry($profile, $item->stockReturn, $item, $repHolder);
        }

        $movement = DsrStockMovement::query()
            ->where('dsr_profile_id', $profile->id)
            ->whereKey($entryId)
            ->with([
                'unit.product',
                'location',
                'reference' => function (MorphTo $morphTo): void {
                    $morphTo->morphWith([
                        StockTransfer::class => ['fromLocation', 'toDsrProfile.user', 'items.productUnits'],
                        SalesInvoice::class => ['customer'],
                        DsrStockReturn::class => ['location'],
                        SalesReturn::class => ['customer'],
                    ]);
                },
            ])
            ->firstOrFail();

        return $this->formatMovementEntry($profile, $movement, $repHolder, $viewer);
    }

    private function representativeHolderLabel(DsrProfile $profile): string
    {
        $profile->loadMissing('user');
        $repType = strtoupper($profile->representative_type ?? 'dsr');

        return "{$repType} {$profile->dsr_no}".($profile->user?->name ? " ({$profile->user->name})" : '');
    }

    /**
     * @return array<string, mixed>
     */
    private function formatOpenTransferItemEntry(
        DsrProfile $profile,
        StockTransfer $transfer,
        StockTransferItem $item,
        string $repHolder,
        ?User $viewer,
    ): array {
        $displayStatus = $transfer->displayStatusFor($viewer);
        $qty = $item->dispatchedQty() > 0 ? $item->dispatchedQty() : (int) $item->quantity;

        return [
            'sort_at' => $transfer->transfer_date?->getTimestamp() ?? 0,
            'date' => $transfer->transfer_date,
            'product_name' => $item->unit?->displayName() ?? $item->unit?->product?->displayName() ?? 'Product',
            'unit_label' => $item->unit?->unit ?? 'Pcs',
            'unit_value' => round((float) $item->unit_price, 2),
            'movement_label' => 'Incoming Transfer',
            'movement_tone' => 'warning',
            'from_location' => $transfer->fromLocation?->name ?? 'Main Warehouse',
            'to_location' => $repHolder,
            'quantity' => $qty,
            'value' => round($qty * (float) $item->unit_price, 2),
            'status_value' => $displayStatus['value'],
            'status_label' => $displayStatus['label'],
            'reference' => $transfer->reference_no,
            'reference_url' => route('stock-transfers.show', $transfer),
            'print_url' => route('dsrs.stock-movements.print', ['dsr' => $profile, 'kind' => 'transfer_item', 'entry' => $item->id]),
            'imeis' => $this->extractProductUnitImeis($item->productUnits),
            'note' => $transfer->additional_notes ?: 'Awaiting representative confirmation',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatPendingReturnItemEntry(
        DsrProfile $profile,
        DsrStockReturn $stockReturn,
        DsrStockReturnItem $item,
        string $repHolder,
    ): array {
        $unitPrice = (float) ($item->unit?->product?->purchase_price ?? 0);

        return [
            'sort_at' => $stockReturn->requested_at?->getTimestamp() ?? 0,
            'date' => $stockReturn->requested_at,
            'product_name' => $item->unit?->displayName() ?? $item->unit?->product?->displayName() ?? 'Product',
            'unit_label' => $item->unit?->unit ?? 'Pcs',
            'unit_value' => round($unitPrice, 2),
            'movement_label' => 'Return Request',
            'movement_tone' => 'warning',
            'from_location' => $repHolder,
            'to_location' => $stockReturn->location?->name ?? 'Main Warehouse',
            'quantity' => -abs((int) $item->quantity),
            'value' => round(abs((int) $item->quantity) * $unitPrice, 2),
            'status_value' => 'pending',
            'status_label' => 'Pending Warehouse',
            'reference' => $stockReturn->return_no,
            'reference_url' => null,
            'print_url' => route('dsrs.stock-movements.print', ['dsr' => $profile, 'kind' => 'return_item', 'entry' => $item->id]),
            'imeis' => [],
            'note' => $stockReturn->note ?: 'Awaiting warehouse confirmation',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatMovementEntry(
        DsrProfile $profile,
        DsrStockMovement $movement,
        string $repHolder,
        ?User $viewer,
    ): array {
        $isViewerRep = $viewer !== null && (int) $viewer->id === (int) $profile->user_id;
        $reference = $movement->reference;
        $fromLocation = $movement->location?->name ?? 'Main Warehouse';
        $toLocation = $repHolder;
        $statusValue = 'received';
        $statusLabel = 'Received';
        $referenceText = $movement->issue_reference ?? $movement->note ?? '—';
        $referenceUrl = null;
        $movementLabel = ucfirst(str_replace('_', ' ', $movement->type));
        $movementTone = 'neutral';
        $imeis = [];

        if ($movement->type === 'issue') {
            $movementTone = 'brand';
            if ($reference instanceof StockTransfer) {
                $fromLocation = $reference->fromLocation?->name ?? $fromLocation;
                $displayStatus = $reference->displayStatusFor($viewer);
                $statusValue = $displayStatus['value'];
                $statusLabel = $displayStatus['label'];
                $referenceText = $reference->reference_no;
                $referenceUrl = route('stock-transfers.show', $reference);
                $imeis = $this->extractProductUnitImeis(
                    $reference->items->where('unit_id', $movement->unit_id)->flatMap->productUnits
                );
            } else {
                $statusValue = $isViewerRep ? 'received' : 'delivered';
                $statusLabel = $isViewerRep ? 'Received' : 'Delivered';
                $referenceText = $movement->issue_reference ?? $referenceText;
            }
        } elseif ($movement->type === 'sale') {
            $movementLabel = 'Field Sale';
            $movementTone = 'success';
            $fromLocation = $repHolder;
            $toLocation = $reference instanceof SalesInvoice ? ($reference->customer?->name ?? 'Retailer') : 'Retailer';
            $statusValue = 'delivered';
            $statusLabel = 'Delivered';
            $referenceText = $reference instanceof SalesInvoice ? $reference->invoice_no : $referenceText;
        } elseif ($movement->type === 'return') {
            $movementLabel = 'Stock Return';
            $movementTone = 'neutral';
            $fromLocation = $repHolder;
            $toLocation = $reference instanceof DsrStockReturn
                ? ($reference->location?->name ?? $movement->location?->name ?? 'Main Warehouse')
                : ($movement->location?->name ?? 'Main Warehouse');
            if ($reference instanceof DsrStockReturn) {
                $statusValue = $reference->status === 'approved' ? 'returned' : $reference->status;
                $statusLabel = $reference->status === 'approved' ? 'Returned' : ucfirst($reference->status);
                $referenceText = $reference->return_no;
            } else {
                $statusValue = 'returned';
                $statusLabel = 'Returned';
            }
        } elseif ($movement->type === 'sale_return') {
            $movementLabel = 'Customer Return';
            $movementTone = 'info';
            $customerName = match (true) {
                $reference instanceof SalesReturn => $reference->customer?->name,
                $reference instanceof SalesInvoice => $reference->customer?->name,
                default => null,
            };
            $fromLocation = $customerName ?? 'Retailer';
            $toLocation = $repHolder;
            $statusValue = 'restored';
            $statusLabel = 'Restored';
            $referenceText = match (true) {
                $reference instanceof SalesReturn => $reference->return_no,
                $reference instanceof SalesInvoice => $reference->invoice_no,
                default => $referenceText,
            };
        } elseif ($movement->type === 'damaged') {
            $movementLabel = 'Damaged';
            $movementTone = 'danger';
            $fromLocation = $repHolder;
            $toLocation = 'Damaged / Write-off';
            $statusValue = 'damaged';
            $statusLabel = 'Damaged';
        } elseif ($movement->type === 'adjustment') {
            $movementLabel = 'Adjustment';
            $movementTone = 'warning';
            if ($movement->quantity > 0) {
                $fromLocation = $movement->location?->name ?? 'Main Warehouse';
                $toLocation = $repHolder;
            } else {
                $fromLocation = $repHolder;
                $toLocation = $movement->location?->name ?? 'Main Warehouse';
            }
            $statusValue = 'adjusted';
            $statusLabel = 'Adjusted';
        }

        return [
            'sort_at' => $movement->movement_date?->getTimestamp() ?? 0,
            'date' => $movement->movement_date,
            'product_name' => $movement->unit?->displayName() ?? $movement->unit?->product?->displayName() ?? 'Product',
            'unit_label' => $movement->unit?->unit ?? 'Pcs',
            'unit_value' => round((float) $movement->unit_value, 2),
            'movement_label' => $movementLabel,
            'movement_tone' => $movementTone,
            'from_location' => $fromLocation,
            'to_location' => $toLocation,
            'quantity' => (int) $movement->quantity,
            'value' => round(abs((float) $movement->quantity * (float) $movement->unit_value), 2),
            'status_value' => $statusValue,
            'status_label' => $statusLabel,
            'reference' => $referenceText,
            'reference_url' => $referenceUrl,
            'print_url' => route('dsrs.stock-movements.print', ['dsr' => $profile, 'kind' => 'movement', 'entry' => $movement->id]),
            'imeis' => $imeis,
            'note' => $movement->note,
        ];
    }

    /**
     * @param  iterable<int, ProductUnit>  $productUnits
     * @return array<int, array{imei_1: ?string, imei_2: ?string}>
     */
    private function extractProductUnitImeis(iterable $productUnits): array
    {
        $rows = [];

        foreach ($productUnits as $unit) {
            if ($unit->imei_1 || $unit->imei_2) {
                $rows[] = [
                    'imei_1' => $unit->imei_1,
                    'imei_2' => $unit->imei_2,
                ];
            }
        }

        return $rows;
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
            $dispatched = $item->dispatchedQty() > 0 ? $item->dispatchedQty() : (int) $item->quantity;
            $received = array_key_exists($item->id, $receivedQuantities)
                ? max(0, (int) $receivedQuantities[$item->id])
                : $dispatched;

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
     * Validates whether a customer is an active retailer accessible to the representative.
     * Route assignments are guidance only and do not restrict field sales or collections.
     *
     * @param  DsrProfile  $profile  The representative profile
     * @param  int  $customerId  The customer ID to validate
     * @return bool True if the active retailer exists
     */
    public function retailerIsAssigned(DsrProfile $profile, int $customerId): bool
    {
        return Retailer::query()
            ->where('customer_id', $customerId)
            ->where('status', 'active')
            ->whereHas('customer', fn ($query) => $query->active())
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

    /**
     * Outstanding due the representative still owes the office.
     *
     * Due records money the representative physically keeps: either cash that
     * was not remitted or a shortage they are liable for. Positive movements
     * create due, settlements reduce it; the balance never goes below zero.
     */
    public function dueBalance(DsrProfile $profile): string
    {
        $sum = DsrDueMovement::query()->where('dsr_profile_id', $profile->id)->sum('amount');

        return MoneyMath::max('0.00', (string) $sum);
    }

    /**
     * Total money the representative is answerable for: cash in hand plus due.
     */
    public function cashAccountability(DsrProfile $profile): string
    {
        return MoneyMath::add($this->cashHeld($profile), $this->dueBalance($profile));
    }

    /**
     * Amount the representative may still submit as a new deposit.
     *
     * Pending submissions are reserved so several pending deposits cannot add
     * up to more than the representative actually holds.
     */
    public function availableCash(DsrProfile $profile): string
    {
        [$pendingCash, $pendingDue] = $this->pendingDepositReservations($profile);

        return MoneyMath::max('0.00', MoneyMath::sub(
            $this->cashAccountability($profile),
            MoneyMath::add($pendingCash, $pendingDue),
        ));
    }

    /**
     * Amounts already reserved by pending deposits, split into cash and due.
     *
     * Rows created before cash/due portions existed carry zero portions, so
     * their whole amount is treated as a cash reservation.
     *
     * @return array{0: string, 1: string}
     */
    private function pendingDepositReservations(DsrProfile $profile): array
    {
        $cash = '0.00';
        $due = '0.00';

        $pending = DsrCashDeposit::query()
            ->where('dsr_profile_id', $profile->id)
            ->where('status', 'pending')
            ->get(['amount', 'cash_portion', 'due_portion']);

        foreach ($pending as $deposit) {
            $cashPortion = MoneyMath::clean((string) $deposit->cash_portion);
            $duePortion = MoneyMath::clean((string) $deposit->due_portion);

            if (MoneyMath::lte($cashPortion, '0.00') && MoneyMath::lte($duePortion, '0.00')) {
                $cashPortion = MoneyMath::clean((string) $deposit->amount);
            }

            $cash = MoneyMath::add($cash, $cashPortion);
            $due = MoneyMath::add($due, $duePortion);
        }

        return [$cash, $due];
    }

    /**
     * Submit a cash deposit, splitting it between cash on hand and due.
     *
     * Any cash left over after the submitted amount is immediately carried
     * forward into the representative's due balance; the custody account is
     * untouched because the representative still physically holds that cash.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException When the amount exceeds the available balance.
     */
    public function recordDeposit(DsrProfile $dsr, array $data, int $userId): DsrCashDeposit
    {
        return DB::transaction(function () use ($dsr, $data, $userId): DsrCashDeposit {
            $profile = DsrProfile::query()->whereKey($dsr->id)->lockForUpdate()->firstOrFail();
            [$pendingCash, $pendingDue] = $this->pendingDepositReservations($profile);

            $unallocatedCash = MoneyMath::max('0.00', MoneyMath::sub($this->cashHeld($profile), $pendingCash));
            $unallocatedDue = MoneyMath::max('0.00', MoneyMath::sub($this->dueBalance($profile), $pendingDue));
            $available = MoneyMath::add($unallocatedCash, $unallocatedDue);

            $amount = MoneyMath::clean((string) ($data['amount'] ?? '0.00'));
            if (MoneyMath::lte($amount, '0.00') || MoneyMath::gt($amount, $available)) {
                throw ValidationException::withMessages([
                    'amount' => "The deposit cannot exceed the representative's available cash in hand (৳".Money::format($available, false).').',
                ]);
            }

            $fromDue = MoneyMath::min($amount, $unallocatedDue);
            $fromCash = MoneyMath::sub($amount, $fromDue);
            $remainingCash = MoneyMath::max('0.00', MoneyMath::sub($unallocatedCash, $fromCash));

            $deposit = DsrCashDeposit::create([
                ...$data,
                'dsr_profile_id' => $profile->id,
                'cash_portion' => $fromCash,
                'due_portion' => $fromDue,
                'status' => 'pending',
                'created_by' => $userId,
            ]);

            if (MoneyMath::gt($remainingCash, '0.00')) {
                $movementDate = $deposit->deposit_date ?? now();

                DsrCashMovement::create([
                    'dsr_profile_id' => $profile->id,
                    'dsr_cash_deposit_id' => $deposit->id,
                    'type' => 'due_carry_forward',
                    'amount' => '-'.$remainingCash,
                    'movement_date' => $movementDate,
                    'created_by' => $userId,
                    'note' => "Undeposited cash carried forward to due on deposit {$deposit->reference_no}.",
                ]);

                DsrDueMovement::create([
                    'dsr_profile_id' => $profile->id,
                    'dsr_cash_deposit_id' => $deposit->id,
                    'type' => 'carry_forward',
                    'amount' => $remainingCash,
                    'movement_date' => $movementDate,
                    'created_by' => $userId,
                    'note' => "Cash retained by {$profile->representative_type} {$profile->dsr_no} after deposit {$deposit->reference_no}; now outstanding due.",
                ]);
            }

            return $deposit;
        });
    }

    /**
     * Approves a pending DSR cash deposit and transfers custody to office account.
     *
     * Business rules enforced:
     * - Validates the deposit against the custody account and the split portions
     *   (cash on hand vs outstanding due); legacy rows without portions are
     *   derived from the current cash balance for backward compatibility
     * - Creates AccountTransfer from custody account to target office account (NOT revenue)
     * - Creates one negative DsrCashMovement for the cash portion (never zero)
     * - Creates one negative DsrDueMovement for the due portion (never zero)
     * - Deposit is a custody transfer, NOT an income/revenue transaction
     * - Only processes deposits with 'pending' status (idempotent)
     *
     * @param  DsrCashDeposit  $deposit  The pending deposit to approve
     * @param  int  $userId  The user ID approving the deposit
     *
     * @throws ValidationException When the deposit no longer matches the ledger.
     */
    public function approveDeposit(DsrCashDeposit $deposit, int $userId): void
    {
        DB::transaction(function () use ($deposit, $userId): void {
            $locked = DsrCashDeposit::query()->lockForUpdate()->findOrFail($deposit->id);
            if ($locked->status !== 'pending') {
                return;
            }

            $profile = DsrProfile::query()->whereKey($locked->dsr_profile_id)->lockForUpdate()->firstOrFail();
            $cashHeld = $this->cashHeld($profile);
            $dueBalance = $this->dueBalance($profile);
            $amount = MoneyMath::clean((string) $locked->amount);

            $cashPortion = MoneyMath::clean((string) $locked->cash_portion);
            $duePortion = MoneyMath::clean((string) $locked->due_portion);

            // Pending rows created before cash/due portions existed carry zero
            // portions; derive them from the current ledger so they still approve.
            if (MoneyMath::lte($cashPortion, '0.00') && MoneyMath::lte($duePortion, '0.00') && MoneyMath::gt($amount, '0.00')) {
                $cashPortion = MoneyMath::min($amount, $cashHeld);
                $duePortion = MoneyMath::sub($amount, $cashPortion);
            }

            $custodyAccount = Account::query()
                ->where('name', "Representative Cash Custody — {$profile->dsr_no}")
                ->lockForUpdate()
                ->first();

            if ($custodyAccount === null) {
                $accountability = MoneyMath::add($cashHeld, $dueBalance);

                if (MoneyMath::gt($amount, $accountability)) {
                    throw ValidationException::withMessages([
                        'amount' => 'The deposit exceeds the representative cash accountability (৳'.Money::format($accountability, false).').',
                    ]);
                }

                // Recreate the missing custody memo account with the balance the
                // representative physically holds so the transfer cannot overdraw it.
                $custodyAccount = Account::query()->firstOrCreate(
                    ['name' => "Representative Cash Custody — {$profile->dsr_no}"],
                    [
                        'type' => AccountType::Cash,
                        'opening_balance' => 0,
                        'current_balance' => $accountability,
                        'status' => 'active',
                        'location_id' => $profile->user?->branch_id,
                        'created_by' => $locked->created_by,
                    ],
                );
            } elseif (MoneyMath::gt($amount, MoneyMath::clean((string) $custodyAccount->current_balance))) {
                throw ValidationException::withMessages([
                    'amount' => 'The deposit exceeds the representative cash currently held in custody.',
                ]);
            }

            if (MoneyMath::gt($cashPortion, $cashHeld)) {
                throw ValidationException::withMessages([
                    'amount' => 'The cash portion of this deposit exceeds the representative cash currently held.',
                ]);
            }

            if (MoneyMath::gt($duePortion, $dueBalance)) {
                throw ValidationException::withMessages([
                    'amount' => 'The due portion of this deposit exceeds the representative outstanding due.',
                ]);
            }

            // A representative remittance transfers custody into the office;
            // it is not revenue and creates no income transaction.
            $transfer = AccountTransfer::create([
                'from_account_id' => $custodyAccount->id,
                'to_account_id' => $locked->account_id,
                'amount' => $amount,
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

            if (MoneyMath::gt($cashPortion, '0.00')) {
                DsrCashMovement::create([
                    'dsr_profile_id' => $locked->dsr_profile_id,
                    'dsr_cash_deposit_id' => $locked->id,
                    'type' => 'deposit',
                    'amount' => '-'.$cashPortion,
                    'movement_date' => $locked->deposit_date,
                    'created_by' => $userId,
                    'note' => $locked->note,
                ]);
            }

            if (MoneyMath::gt($duePortion, '0.00')) {
                DsrDueMovement::create([
                    'dsr_profile_id' => $locked->dsr_profile_id,
                    'dsr_cash_deposit_id' => $locked->id,
                    'type' => 'deposit_settlement',
                    'amount' => '-'.$duePortion,
                    'movement_date' => $locked->deposit_date,
                    'created_by' => $userId,
                    'note' => "Outstanding due settled by approved deposit {$locked->reference_no}.",
                ]);
            }

            $locked->update([
                'cash_portion' => $cashPortion,
                'due_portion' => $duePortion,
                'account_transfer_id' => $transfer->id,
                'status' => 'approved',
                'approved_by' => $userId,
                'approved_at' => now(),
            ]);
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
