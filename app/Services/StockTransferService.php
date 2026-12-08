<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ProductUnitStatus;
use App\Enums\StockTransferStatus;
use App\Models\Location;
use App\Models\ProductUnit;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Keeps the stock ledger in sync with a stock transfer's lifecycle.
 *
 * Goods leave the source location once the transfer is dispatched
 * (in-transit or received) and arrive back into counted stock once it is
 * received. Movements are only posted when those flags flip between two
 * statuses, so re-saving a transfer never double-counts stock.
 *
 * Lines that carry exact IMEI units also move those units with the goods:
 * they leave the source as in transit and land at the destination in stock.
 */
class StockTransferService
{
    /**
     * Post the stock movements implied by moving a transfer from one status to another.
     */
    public static function applyStatusChange(StockTransfer $transfer, ?StockTransferStatus $from, StockTransferStatus $to): void
    {
        $leftBefore = $from?->hasLeftSource() ?? false;
        $arrivedBefore = $from?->hasArrived() ?? false;
        $leftNow = $to->hasLeftSource();
        $arrivedNow = $to->hasArrived();

        if ($leftBefore === $leftNow && $arrivedBefore === $arrivedNow) {
            return;
        }

        $transfer->load('items.productUnits');

        self::moveProductUnits($transfer, $leftBefore, $leftNow, $arrivedBefore, $arrivedNow);

        foreach ($transfer->items->groupBy('unit_id') as $items) {
            /** @var Unit $unit */
            $unit = Unit::query()->findOrFail($items->first()->unit_id);
            $quantity = (int) $items->sum('quantity');

            if ($quantity < 1) {
                continue;
            }

            if ($leftNow && ! $leftBefore) {
                StockService::transferOut($unit, $quantity, $transfer, self::note($transfer, 'dispatched'), $transfer->from_location_id !== null ? (int) $transfer->from_location_id : null);
            }

            if ($arrivedNow && ! $arrivedBefore) {
                StockService::transferIn($unit, $quantity, $transfer, self::note($transfer, 'received'), $transfer->to_location_id !== null ? (int) $transfer->to_location_id : null);
            }

            if ($leftBefore && ! $leftNow) {
                StockService::transferIn($unit, $quantity, $transfer, self::note($transfer, 'returned'), $transfer->from_location_id !== null ? (int) $transfer->from_location_id : null);
            }

            if ($arrivedBefore && ! $arrivedNow) {
                StockService::transferOut($unit, $quantity, $transfer, self::note($transfer, 'receipt reversed'), $transfer->to_location_id !== null ? (int) $transfer->to_location_id : null);
            }
        }
    }

    /**
     * Guard: every line must be covered by the stock available at the source
     * location, and every selected IMEI unit must still be available there.
     * Runs under the row locks, so two transfers cannot both take the same
     * stock. Errors are keyed to the offending line.
     *
     * @param  array<int|string, array<string, mixed>>  $items
     *
     * @throws ValidationException
     */
    public static function assertAvailableAtSource(int $fromLocationId, array $items, ?int $stockTransferId = null): void
    {
        $unitIds = collect($items)->map(fn (array $item): int => (int) $item['unit_id'])->unique()->sort()->values()->all();

        Unit::query()->whereIn('id', $unitIds)->orderBy('id')->lockForUpdate()->get();

        $locationName = Location::query()->whereKey($fromLocationId)->value('name') ?? 'the source location';
        $errors = [];

        foreach ($items as $index => $item) {
            $available = StockService::availableForLocation((int) $item['unit_id'], $fromLocationId);

            if ((int) $item['quantity'] > $available) {
                $errors["items.{$index}.quantity"] = self::availabilityMessage($available, $locationName);
            }
        }

        $errors = array_merge($errors, self::productUnitErrors($fromLocationId, $items, $stockTransferId));

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Guard for the exact IMEI units selected on a transfer or request: each
     * must exist, be in stock at the source location and not be linked to
     * another open transfer (the transfer itself, when given, is ignored).
     *
     * @param  array<int|string, array<string, mixed>>  $items
     *
     * @throws ValidationException
     */
    public static function assertProductUnitsAvailableAtSource(int $fromLocationId, array $items, ?int $stockTransferId = null): void
    {
        $errors = self::productUnitErrors($fromLocationId, $items, $stockTransferId);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Expand IMEI selections into stock lines: one line per product, whose
     * unit_id is the product's stock row and whose quantity is the number of
     * selected units. Legacy quantity lines pass through unchanged. Keys are
     * kept so errors still point at the submitted line.
     *
     * @param  array<int|string, array<string, mixed>>  $items
     * @return array<int|string, array<string, mixed>>
     *
     * @throws ValidationException
     */
    public static function normalizeItems(array $items): array
    {
        $productUnitIds = collect($items)
            ->flatMap(fn (array $item): array => array_map('intval', $item['product_unit_ids'] ?? []))
            ->unique()
            ->values()
            ->all();

        $units = ProductUnit::query()->with('product.stockRow')->whereKey($productUnitIds)->get()->keyBy('id');

        $normalized = [];
        $imeiLines = [];
        $lineProducts = [];
        $errors = [];

        foreach ($items as $index => $item) {
            $selectedIds = array_map('intval', $item['product_unit_ids'] ?? []);

            if ($selectedIds === []) {
                $normalized[$index] = $item;

                continue;
            }

            foreach ($selectedIds as $productUnitId) {
                $stockRowId = $units->get($productUnitId)?->product?->stockRow?->id;

                if ($stockRowId === null || (isset($lineProducts[$index]) && $lineProducts[$index] !== $stockRowId)) {
                    $errors["items.{$index}.product_unit_ids"] = 'Each line may only hold units of one product, and each unit must belong to a product with a stock row.';

                    continue 2;
                }

                $lineProducts[$index] = $stockRowId;
                $imeiLines[$stockRowId] ??= [
                    'index' => $index,
                    'unit_id' => $stockRowId,
                    'unit_price' => $item['unit_price'] ?? null,
                    'product_unit_ids' => [],
                ];
                $imeiLines[$stockRowId]['product_unit_ids'][] = $productUnitId;
            }
        }

        foreach ($imeiLines as $line) {
            $normalized[$line['index']] = [
                'unit_id' => $line['unit_id'],
                'quantity' => count($line['product_unit_ids']),
                'unit_price' => $line['unit_price'],
                'product_unit_ids' => $line['product_unit_ids'],
            ];
        }

        foreach ($normalized as $index => $item) {
            if (($item['product_unit_ids'] ?? null) === null && isset($imeiLines[(int) ($item['unit_id'] ?? 0)])) {
                $errors["items.{$index}.unit_id"] = 'A product cannot be added both as IMEI units and as a quantity line.';
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        ksort($normalized);

        return $normalized;
    }

    /**
     * Whether a unit is in stock at a location. Units with no location form
     * the central pool, which only the Main Warehouse can draw from.
     */
    public static function isInStockAt(ProductUnit $unit, int $locationId): bool
    {
        if ($unit->status !== ProductUnitStatus::InStock) {
            return false;
        }

        if ($unit->location_id === null) {
            return StockService::holdsCentralPool($locationId);
        }

        return (int) $unit->location_id === $locationId;
    }

    /**
     * Constrain a product unit query to units not linked to an open transfer
     * (Draft, In Transit or Requested), ignoring the given transfer.
     */
    public static function whereNotInOpenTransfer(Builder $query, ?int $exceptStockTransferId = null): Builder
    {
        return $query->whereDoesntHave('transferItems', fn (Builder $item) => $item->whereHas('transfer', fn (Builder $transfer) => $transfer
            ->whereIn('status', self::openStatusValues())
            ->when($exceptStockTransferId !== null, fn (Builder $open) => $open->whereKeyNot($exceptStockTransferId))));
    }

    /**
     * Give a parent request line's units to the child shipment line that
     * carries them, so they move with the child rather than the parent.
     */
    public static function handOverProductUnits(StockTransferItem $parentItem, StockTransferItem $childItem, int $count): void
    {
        if ($count < 1) {
            return;
        }

        $ids = $parentItem->productUnits()
            ->orderBy('product_units.id')
            ->limit($count)
            ->pluck('product_units.id')
            ->all();

        if ($ids === []) {
            return;
        }

        $parentItem->productUnits()->detach($ids);
        $childItem->productUnits()->attach($ids);
    }

    /**
     * Put a cancelled child shipment's units back on the parent request line,
     * so they can be dispatched again. The child keeps its history.
     */
    public static function returnProductUnits(StockTransferItem $childItem, StockTransferItem $parentItem): void
    {
        $ids = $childItem->productUnits()->pluck('product_units.id')->all();

        if ($ids !== []) {
            $parentItem->productUnits()->syncWithoutDetaching($ids);
        }
    }

    /**
     * Move the linked IMEI units of every line along with the goods: out of
     * the source when dispatched, into stock at the destination when received,
     * and back to the source when a dispatch is returned.
     */
    private static function moveProductUnits(StockTransfer $transfer, bool $leftBefore, bool $leftNow, bool $arrivedBefore, bool $arrivedNow): void
    {
        $productUnitIds = $transfer->items
            ->flatMap(fn (StockTransferItem $item) => $item->productUnits->pluck('id'))
            ->all();

        if ($productUnitIds === []) {
            return;
        }

        $fromLocationId = $transfer->from_location_id !== null ? (int) $transfer->from_location_id : null;
        $toLocationId = $transfer->to_location_id !== null ? (int) $transfer->to_location_id : null;

        if ($leftNow && ! $leftBefore) {
            ProductUnit::query()->whereKey($productUnitIds)->update([
                'status' => ProductUnitStatus::InTransit->value,
                'location_id' => null,
            ]);
        }

        if ($arrivedNow && ! $arrivedBefore) {
            ProductUnit::query()->whereKey($productUnitIds)->update([
                'status' => ProductUnitStatus::InStock->value,
                'location_id' => $toLocationId,
            ]);
        }

        if ($leftBefore && ! $leftNow) {
            ProductUnit::query()->whereKey($productUnitIds)->update([
                'status' => ProductUnitStatus::InStock->value,
                'location_id' => $fromLocationId,
            ]);
        }

        if ($arrivedBefore && ! $arrivedNow) {
            ProductUnit::query()->whereKey($productUnitIds)->update([
                'status' => ProductUnitStatus::InTransit->value,
                'location_id' => null,
            ]);
        }
    }

    /**
     * The error per submitted line for IMEI units that cannot be transferred
     * from the source location, keyed to items.{index}.product_unit_ids.
     *
     * @param  array<int|string, array<string, mixed>>  $items
     * @return array<string, string>
     */
    private static function productUnitErrors(int $fromLocationId, array $items, ?int $stockTransferId): array
    {
        $selections = collect($items)
            ->flatMap(fn (array $item, int|string $index): array => array_map(
                fn ($id): array => ['index' => $index, 'id' => (int) $id],
                $item['product_unit_ids'] ?? []
            ))
            ->values();

        if ($selections->isEmpty()) {
            return [];
        }

        $unitIds = $selections->pluck('id')->unique()->sort()->values()->all();
        $units = ProductUnit::query()->whereKey($unitIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $free = self::whereNotInOpenTransfer(ProductUnit::query()->whereKey($unitIds), $stockTransferId)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $locationName = Location::query()->whereKey($fromLocationId)->value('name') ?? 'the source location';
        $errors = [];

        foreach ($selections as $selection) {
            $key = "items.{$selection['index']}.product_unit_ids";
            $unit = $units->get($selection['id']);

            if ($unit === null) {
                $errors[$key] ??= 'One of the selected IMEI units no longer exists. Search and select it again.';

                continue;
            }

            $label = $unit->imeis()[0] ?? "unit #{$unit->id}";

            if (! self::isInStockAt($unit, $fromLocationId)) {
                $errors[$key] ??= "IMEI {$label} is not in stock at {$locationName}.";

                continue;
            }

            if (! in_array((int) $unit->id, $free, true)) {
                $errors[$key] ??= "IMEI {$label} is already in another open transfer.";
            }
        }

        return $errors;
    }

    /**
     * Status values of transfers that still hold their units.
     *
     * @return array<int, string>
     */
    private static function openStatusValues(): array
    {
        return array_map(
            fn (StockTransferStatus $status): string => $status->value,
            [StockTransferStatus::Draft, StockTransferStatus::InTransit, StockTransferStatus::Requested]
        );
    }

    /**
     * The line error shown when a requested quantity exceeds the stock at the source.
     */
    public static function availabilityMessage(int $available, string $locationName): string
    {
        return $available > 0
            ? "Only {$available} available at {$locationName}."
            : "No stock available at {$locationName}.";
    }

    /**
     * Human-readable ledger note for a transfer movement.
     */
    private static function note(StockTransfer $transfer, string $event): string
    {
        return "Stock transfer {$transfer->reference_no} {$event}.";
    }
}
