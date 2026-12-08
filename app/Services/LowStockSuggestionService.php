<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\StockTransferStatus;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductRequest;
use App\Models\Setting;
use App\Models\StockTransfer;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Surfaces low-stock products and per-source availability for branch product
 * and stock requests using batched queries (no N+1).
 */
class LowStockSuggestionService
{
    /**
     * Low-stock products relevant to the acting user, ordered lowest stock first.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function forUser(User $user, int $limit = 6): Collection
    {
        $threshold = (int) Setting::get('low_stock_threshold', 5);
        $branchId = BranchScope::locationId($user);

        if ($branchId !== null) {
            $quantitiesByUnit = StockService::quantitiesByUnitAt($branchId);
            $lowByUnit = array_filter($quantitiesByUnit, fn (int $qty): bool => $qty <= $threshold);

            if ($lowByUnit === []) {
                return collect();
            }

            asort($lowByUnit);

            $units = Unit::query()
                ->with(['product.brand', 'product.category'])
                ->whereIn('id', array_keys($lowByUnit))
                ->whereHas('product', fn ($query) => $query->where('status', 'active'))
                ->get()
                ->sortBy(fn (Unit $unit): int => $lowByUnit[$unit->id] ?? 0)
                ->take($limit)
                ->values();

            return self::presentSuggestions($units, $branchId, $quantitiesByUnit);
        }

        if (! BranchScope::isUnrestricted($user)) {
            return collect();
        }

        $units = Unit::query()
            ->with(['product.brand', 'product.category'])
            ->whereHas('product', fn ($query) => $query->where('status', 'active'))
            ->where('quantity', '<=', $threshold)
            ->orderBy('quantity')
            ->limit($limit)
            ->get();

        return self::presentSuggestions($units, null);
    }

    /**
     * Present unit rows with branch stock and per-source availability for the
     * stock request form and its search endpoint.
     *
     * @param  iterable<int, Unit>  $units
     * @param  array<int, int>|null  $quantitiesByUnit
     * @return Collection<int, array<string, mixed>>
     */
    public static function presentUnitsForRequest(iterable $units, ?int $branchId, ?array $quantitiesByUnit = null): Collection
    {
        $unitList = collect($units)->filter(fn ($unit): bool => $unit instanceof Unit && $unit->product !== null)->values();

        if ($unitList->isEmpty()) {
            return collect();
        }

        $branchQuantities = $quantitiesByUnit ?? ($branchId !== null ? StockService::quantitiesByUnitAt($branchId) : []);
        $availabilityByUnit = StockService::availabilityAcross($unitList)->groupBy('unit_id');
        $mainWarehouseId = Location::mainWarehouse()?->id;

        return $unitList->map(function (Unit $unit) use ($branchId, $branchQuantities, $availabilityByUnit, $mainWarehouseId): array {
            $sources = self::sourcesForUnit($availabilityByUnit->get($unit->id, collect()), $branchId, $mainWarehouseId);

            $availabilityMap = [];
            foreach ($sources as $source) {
                $availabilityMap[(int) $source['location_id']] = (int) $source['quantity'];
            }

            $product = $unit->product;

            return [
                'unit_id' => (int) $unit->id,
                'product_id' => (int) $product->id,
                'product_code' => (string) $product->product_id,
                'product_name' => $unit->displayName(),
                'brand_name' => $product->brand?->name,
                'category_name' => $product->category?->name,
                'model' => $product->model,
                'photo_url' => $product->photo_url,
                'unit' => (string) $unit->unit,
                'branch_stock' => $branchId !== null ? (int) ($branchQuantities[$unit->id] ?? 0) : (int) $unit->quantity,
                'availability' => $availabilityMap,
                'sources' => $sources->all(),
                'best_source' => $sources->first(),
            ];
        });
    }

    /**
     * Pick the most helpful default source location for a pre-selected request item.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  Collection<int, Location>  $sources
     */
    public static function bestSourceIdForItems(array $items, Collection $sources): ?int
    {
        if ($items === [] || $sources->isEmpty()) {
            return null;
        }

        $allowedIds = $sources->pluck('id')->map(fn ($id): int => (int) $id)->flip()->all();
        $firstSources = collect($items[0]['sources'] ?? [])
            ->filter(fn (array $source): bool => isset($allowedIds[(int) $source['location_id']]) && (int) $source['quantity'] > 0)
            ->values();

        if ($firstSources->isEmpty()) {
            return null;
        }

        return (int) $firstSources->first()['location_id'];
    }

    /**
     * Build Super Admin verification data for a new product request: summary
     * metrics at the requesting branch, similar catalog products with their
     * stock levels, and relevant stock currently held by that branch.
     *
     * @return array<string, mixed>
     */
    public static function branchVerificationFor(ProductRequest $productRequest): array
    {
        $threshold = (int) Setting::get('low_stock_threshold', 5);
        $branchId = $productRequest->location_id !== null ? (int) $productRequest->location_id : null;
        $warehouseId = Location::mainWarehouse()?->id;
        $quantitiesByUnit = $branchId !== null ? StockService::quantitiesByUnitAt($branchId) : [];
        $warehouseQuantities = $warehouseId !== null ? StockService::availableQuantitiesByUnitAt($warehouseId) : [];

        $positiveQuantities = array_filter($quantitiesByUnit, fn (int $qty): bool => $qty > 0);
        $lowStockCount = count(array_filter($quantitiesByUnit, fn (int $qty): bool => $qty <= $threshold));

        $branchItems = collect();
        if ($quantitiesByUnit !== []) {
            $branchItems = Unit::query()
                ->with(['product.brand', 'product.category'])
                ->whereIn('id', array_keys($quantitiesByUnit))
                ->whereHas('product', fn ($query) => $query->where('status', 'active'))
                ->get()
                ->sortBy([
                    fn (Unit $a, Unit $b): int => self::relevanceRank($a, $productRequest) <=> self::relevanceRank($b, $productRequest),
                    fn (Unit $a, Unit $b): int => ($quantitiesByUnit[$a->id] ?? 0) <=> ($quantitiesByUnit[$b->id] ?? 0),
                ])
                ->take(12)
                ->map(fn (Unit $unit): array => [
                    'unit_id' => (int) $unit->id,
                    'product_id' => (int) $unit->product_id,
                    'product_code' => (string) $unit->product->product_id,
                    'product_name' => $unit->displayName(),
                    'brand_name' => $unit->product->brand?->name,
                    'category_name' => $unit->product->category?->name,
                    'unit' => (string) $unit->unit,
                    'branch_stock' => (int) ($quantitiesByUnit[$unit->id] ?? 0),
                    'warehouse_stock' => $warehouseId !== null ? (int) ($warehouseQuantities[$unit->id] ?? 0) : (int) $unit->quantity,
                    'global_stock' => (int) $unit->quantity,
                    'is_same_brand' => $productRequest->brand_id !== null && (int) $unit->product->brand_id === (int) $productRequest->brand_id,
                    'is_same_category' => $productRequest->category_id !== null && (int) $unit->product->category_id === (int) $productRequest->category_id,
                ])
                ->values();
        }

        $matchingCatalog = self::matchingCatalogStock($productRequest, $quantitiesByUnit, $warehouseQuantities, $warehouseId);

        $createdProductStock = null;
        if ($productRequest->createdProduct?->stockRow !== null) {
            $createdUnit = $productRequest->createdProduct->stockRow;

            $createdProductStock = [
                'unit_id' => (int) $createdUnit->id,
                'branch_stock' => $branchId !== null ? StockService::availableForLocation($createdUnit, $branchId) : 0,
                'warehouse_stock' => $warehouseId !== null ? (int) ($warehouseQuantities[$createdUnit->id] ?? 0) : (int) $createdUnit->quantity,
                'global_stock' => (int) $createdUnit->quantity,
                'unit' => (string) $createdUnit->unit,
            ];
        }

        return [
            'threshold' => $threshold,
            'warehouse_id' => $warehouseId,
            'skus_in_stock' => count($positiveQuantities),
            'total_units' => (int) array_sum($positiveQuantities),
            'low_stock_count' => $lowStockCount,
            'branch_items' => $branchItems,
            'matching_catalog' => $matchingCatalog,
            'created_product_stock' => $createdProductStock,
        ];
    }

    /**
     * Find active catalog products resembling the requested item so the Super
     * Admin can verify existing branch and total stock before approving.
     *
     * @param  array<int, int>  $quantitiesByUnit
     * @param  array<int, int>  $warehouseQuantities
     * @return Collection<int, array<string, mixed>>
     */
    private static function matchingCatalogStock(ProductRequest $productRequest, array $quantitiesByUnit, array $warehouseQuantities, ?int $warehouseId): Collection
    {
        $terms = collect([
            trim((string) $productRequest->name),
            trim((string) ($productRequest->model ?? '')),
        ])
            ->filter(fn (string $term): bool => mb_strlen($term) >= 2)
            ->values();

        if ($terms->isEmpty()) {
            return collect();
        }

        $products = Product::query()
            ->with(['brand', 'category', 'stockRow'])
            ->active()
            ->when($productRequest->created_product_id !== null, fn ($query) => $query->where('id', '!=', $productRequest->created_product_id))
            ->where(function ($query) use ($terms): void {
                foreach ($terms as $term) {
                    $query->orWhere('name', 'like', "%{$term}%")
                        ->orWhere('model', 'like', "%{$term}%");
                }
            })
            ->orderBy('name')
            ->limit(5)
            ->get();

        return $products->map(function (Product $product) use ($quantitiesByUnit, $warehouseQuantities, $warehouseId): array {
            $unit = $product->stockRow;

            return [
                'unit_id' => $unit?->id,
                'product_id' => (int) $product->id,
                'product_code' => (string) $product->product_id,
                'display_name' => $product->displayName(),
                'brand_name' => $product->brand?->name,
                'unit' => $unit?->unit ?? 'Pcs',
                'branch_stock' => $unit !== null ? (int) ($quantitiesByUnit[$unit->id] ?? 0) : 0,
                'warehouse_stock' => $unit !== null
                    ? ($warehouseId !== null ? (int) ($warehouseQuantities[$unit->id] ?? 0) : (int) $unit->quantity)
                    : 0,
                'global_stock' => $unit !== null ? (int) $unit->quantity : 0,
            ];
        })->values();
    }

    private static function relevanceRank(Unit $unit, ProductRequest $productRequest): int
    {
        $sameBrand = $productRequest->brand_id !== null && (int) $unit->product?->brand_id === (int) $productRequest->brand_id;
        $sameCategory = $productRequest->category_id !== null && (int) $unit->product?->category_id === (int) $productRequest->category_id;

        return match (true) {
            $sameBrand && $sameCategory => 0,
            $sameBrand || $sameCategory => 1,
            default => 2,
        };
    }

    /**
     * @param  Collection<int, Unit>  $units
     * @param  array<int, int>  $quantitiesByUnit
     * @return Collection<int, array<string, mixed>>
     */
    private static function presentSuggestions(Collection $units, ?int $branchId, array $quantitiesByUnit = []): Collection
    {
        if ($units->isEmpty()) {
            return collect();
        }

        $pendingRequestedUnitIds = $branchId === null
            ? []
            : StockTransfer::query()
                ->where('is_request', true)
                ->where('status', StockTransferStatus::Requested)
                ->where('to_location_id', $branchId)
                ->join('stock_transfer_items', 'stock_transfer_items.stock_transfer_id', '=', 'stock_transfers.id')
                ->whereIn('stock_transfer_items.unit_id', $units->pluck('id'))
                ->pluck('stock_transfer_items.unit_id')
                ->flip()
                ->all();

        return self::presentUnitsForRequest($units, $branchId, $quantitiesByUnit)
            ->map(function (array $item) use ($pendingRequestedUnitIds): array {
                $currentStock = (int) $item['branch_stock'];

                return [
                    ...$item,
                    'current_stock' => $currentStock,
                    'is_out_of_stock' => $currentStock <= 0,
                    'has_pending_request' => isset($pendingRequestedUnitIds[$item['unit_id']]),
                ];
            })
            ->values();
    }

    /**
     * Filter and order available source branches for a unit (Main Warehouse first,
     * then highest available stock).
     *
     * @param  Collection<int, array{unit_id: int, location_id: int, location_name: string, quantity: int}>  $rows
     * @return Collection<int, array{location_id: int, location_name: string, quantity: int}>
     */
    private static function sourcesForUnit(Collection $rows, ?int $excludeLocationId, ?int $mainWarehouseId): Collection
    {
        return $rows
            ->reject(fn (array $row): bool => $excludeLocationId !== null && (int) $row['location_id'] === $excludeLocationId)
            ->sortBy([
                fn (array $a, array $b): int => ($a['location_id'] === $mainWarehouseId ? 0 : 1) <=> ($b['location_id'] === $mainWarehouseId ? 0 : 1),
                fn (array $a, array $b): int => $b['quantity'] <=> $a['quantity'],
            ])
            ->map(fn (array $row): array => [
                'location_id' => (int) $row['location_id'],
                'location_name' => (string) $row['location_name'],
                'quantity' => (int) $row['quantity'],
            ])
            ->values();
    }
}
