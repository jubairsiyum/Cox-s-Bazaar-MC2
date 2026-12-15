<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Location;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Services\BranchScope;
use App\Services\LocationScope;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockController extends Controller
{
    /**
     * Columns that the stock list can be sorted by.
     *
     * @var array<string>
     */
    protected const SORTABLE = ['product_name', 'quantity', 'unit_cost', 'stock_value'];

    /**
     * Stock overview: every product variant with its quantity, valuation and
     * low/out-of-stock alerts (threshold from settings).
     *
     * Strict branch isolation: Super Admin gets the full shared overview
     * (plus the location and branch filters); every other user sees only
     * their own branch's stock — the quantities, valuation and alerts are
     * derived from that branch's movement ledger (StockService), and only
     * stock lines their branch has handled are listed. Restricted users
     * without a branch assignment see nothing.
     */
    public function index(Request $request): View
    {
        $this->authorize('inventory.view');

        $perPage = (int) $request->input('per_page', 25);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 25;
        }

        $threshold = (int) Setting::get('low_stock_threshold', 5);

        $sort = in_array($request->string('sort')->toString(), self::SORTABLE, true)
            ? $request->string('sort')->toString()
            : 'product_name';
        $direction = $request->string('direction')->toString() === 'desc' ? 'desc' : 'asc';

        $user = $request->user();
        abort_unless(! $user->isFieldRepresentative(), 403, 'Field representatives must use their assigned stock workspace.');
        $locationFilter = $this->resolveLocationFilter($request);
        $branchLocationIds = $this->resolveBranchLocationIds($request);

        [$base, $qtyExpr, $branchScoped, $branchId] = $this->buildStockQuery($request, $threshold);

        $summary = (clone $base)
            ->selectRaw("
                COUNT(*) AS skus,
                COALESCE(SUM({$qtyExpr}), 0) AS total_quantity,
                COALESCE(SUM({$qtyExpr} * COALESCE(products.purchase_price, 0)), 0) AS stock_value,
                SUM(CASE WHEN {$qtyExpr} <= 0 THEN 1 ELSE 0 END) AS out_of_stock,
                SUM(CASE WHEN {$qtyExpr} > 0 AND {$qtyExpr} <= ? THEN 1 ELSE 0 END) AS low_stock
            ", [$threshold])
            ->first();

        $stockLevels = (clone $base)
            ->select('units.*', 'products.purchase_price AS unit_cost')
            ->when($branchScoped && $branchId !== null, fn ($q) => $q->selectRaw("{$qtyExpr} AS quantity"))
            ->tap(fn ($q) => match ($sort) {
                'product_name' => $q->orderBy('products.name', $direction),
                'unit_cost' => $q->orderBy('products.purchase_price', $direction),
                'stock_value' => $q->orderByRaw("{$qtyExpr} * COALESCE(products.purchase_price, 0) ".$direction),
                default => $q->orderByRaw("{$qtyExpr} ".$direction),
            })
            ->paginate($perPage)
            ->withQueryString();

        return view('stocks.index', [
            'stockLevels' => $stockLevels,
            'summary' => $summary,
            'threshold' => $threshold,
            'perPage' => $perPage,
            'sort' => $sort,
            'direction' => $direction,
            'brands' => Brand::orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(),
            'locations' => BranchScope::scopeQuery(Location::query()->active(), $user, 'id')->orderBy('name')->get(),
            'locationFilter' => $locationFilter,
            'scopedMovements' => $this->scopedMovements($locationFilter, $branchLocationIds, $base),
        ]);
    }

    /**
     * Printable Stock Overview Sheet: brand-grouped A4 inventory summary
     * displaying Product Name, Variant, Color, Opening Stock, Received,
     * Total Available, Issued / Sold, Closing Stock (Qty After Issue/Sell),
     * and Total Stock Value — reconciled accurately from the StockMovement ledger.
     */
    public function overviewSheet(Request $request): View
    {
        $this->authorize('inventory.view');

        $user = $request->user();
        abort_unless(! $user->isFieldRepresentative(), 403, 'Field representatives must use their assigned stock workspace.');

        $threshold = (int) Setting::get('low_stock_threshold', 5);
        $includeZero = $request->boolean('include_zero', false);
        $reportDate = $request->filled('date')
            ? Carbon::parse($request->string('date')->toString())->toDateString()
            : today()->toDateString();

        $dayStart = $reportDate.' 00:00:00';
        $dayEnd = $reportDate.' 23:59:59';

        $isRestricted = BranchScope::isRestricted($user);
        $effectiveBranchId = $this->resolveOverviewBranchId($request);

        $base = Unit::query()
            ->with(['product.brand', 'product.category'])
            ->join('products', 'products.id', '=', 'units.product_id')
            ->whereNull('products.deleted_at')
            ->when($request->filled('search'), fn ($q) => $q->search($request->string('search')->toString()))
            ->when($request->filled('brand_id'), fn ($q) => $q->where('products.brand_id', $request->integer('brand_id')))
            ->when($request->filled('category_id'), fn ($q) => $q->where('products.category_id', $request->integer('category_id')));

        $qtyExpr = 'units.quantity';
        $scopedToBranch = false;

        if ($isRestricted && $effectiveBranchId === null) {
            $base->whereRaw('1 = 0');
        } elseif ($effectiveBranchId !== null) {
            $scopedToBranch = true;
            $qtyExpr = 'COALESCE(branch_stock.quantity, 0)';

            $base->joinSub(
                StockMovement::query()
                    ->selectRaw('unit_id, COALESCE(SUM(quantity), 0) as quantity')
                    ->where(function (Builder $query) use ($effectiveBranchId): void {
                        $query->where('location_id', $effectiveBranchId)
                            ->when(
                                StockService::holdsCentralPool($effectiveBranchId),
                                fn (Builder $central) => $central->orWhereNull('location_id')
                            );
                    })
                    ->groupBy('unit_id'),
                'branch_stock',
                fn ($join) => $join->on('branch_stock.unit_id', '=', 'units.id')
            );
        }

        $base
            ->when($request->string('stock_status')->toString() === 'out', fn ($q) => $q->whereRaw("{$qtyExpr} <= 0"))
            ->when($request->string('stock_status')->toString() === 'low', fn ($q) => $q->whereRaw("{$qtyExpr} > 0")->whereRaw("{$qtyExpr} <= ?", [$threshold]))
            ->when($request->string('stock_status')->toString() === 'in', fn ($q) => $q->whereRaw("{$qtyExpr} > ?", [$threshold]));

        $items = (clone $base)
            ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->select(
                'units.*',
                'products.purchase_price AS unit_cost',
                'brands.name AS sort_brand_name'
            )
            ->when($scopedToBranch, fn ($q) => $q->selectRaw("{$qtyExpr} AS quantity"))
            ->orderByRaw("COALESCE(brands.name, 'Unbranded') ASC")
            ->orderBy('products.name', 'asc')
            ->orderBy('products.storage', 'asc')
            ->orderBy('products.color', 'asc')
            ->get();

        $unitIds = $items->pluck('id')->all();

        $scopeMovements = static function (Builder $query) use ($effectiveBranchId): void {
            if ($effectiveBranchId === null) {
                return;
            }

            $query->where(function (Builder $q) use ($effectiveBranchId): void {
                $q->where('location_id', $effectiveBranchId)
                    ->when(
                        StockService::holdsCentralPool($effectiveBranchId),
                        fn (Builder $central) => $central->orWhereNull('location_id')
                    );
            });
        };

        $onDateStats = collect();
        $afterDateNet = collect();

        if ($unitIds !== []) {
            $onDateStats = StockMovement::query()
                ->whereIn('unit_id', $unitIds)
                ->whereBetween('created_at', [$dayStart, $dayEnd])
                ->tap($scopeMovements)
                ->groupBy('unit_id')
                ->selectRaw("
                    unit_id,
                    COALESCE(SUM(CASE WHEN quantity > 0 AND type != 'opening' THEN quantity ELSE 0 END), 0) AS received_qty,
                    COALESCE(SUM(CASE WHEN quantity < 0 THEN ABS(quantity) ELSE 0 END), 0) AS issued_qty
                ")
                ->get()
                ->keyBy('unit_id');

            $afterDateNet = StockMovement::query()
                ->whereIn('unit_id', $unitIds)
                ->where('created_at', '>', $dayEnd)
                ->tap($scopeMovements)
                ->groupBy('unit_id')
                ->selectRaw('unit_id, COALESCE(SUM(quantity), 0) AS net_after')
                ->pluck('net_after', 'unit_id');
        }

        $enriched = $items->map(function (Unit $unit) use ($onDateStats, $afterDateNet): array {
            $product = $unit->product;
            $currentQty = (int) $unit->quantity;
            $netAfter = (int) ($afterDateNet->get($unit->id) ?? 0);
            $dayStat = $onDateStats->get($unit->id);

            $received = (int) ($dayStat->received_qty ?? 0);
            $issued = (int) ($dayStat->issued_qty ?? 0);

            // Exact backward reconciliation guaranteeing Opening + Received - Issued = Balance
            $closingQty = max(0, $currentQty - $netAfter);
            $openingQty = max(0, $closingQty - $received + $issued);
            $totalAvailable = $openingQty + $received;

            $unitCost = round((float) ($unit->unit_cost ?? $product?->purchase_price ?? 0), 2);
            $stockValue = round($closingQty * $unitCost, 2);

            return [
                'brand' => $product?->brand?->name ?: 'Unbranded',
                'product_name' => $product?->name ?: ($product?->model ?: $unit->displayName()),
                'sku' => $product?->product_id ?? '',
                'variant' => $product?->storage ?: '—',
                'color' => $product?->color ?: '—',
                'unit' => $unit->unit ?: 'Pcs',
                'opening_qty' => $openingQty,
                'received_qty' => $received,
                'total_qty' => $totalAvailable,
                'issued_qty' => $issued,
                'closing_qty' => $closingQty,
                'unit_cost' => $unitCost,
                'stock_value' => $stockValue,
            ];
        });

        // Default: show products with available closing stock OR movement activity on the selected date
        if (! $includeZero && ! $request->filled('stock_status')) {
            $enriched = $enriched->filter(
                fn (array $row): bool => $row['closing_qty'] > 0 || $row['received_qty'] > 0 || $row['issued_qty'] > 0
            )->values();
        }

        $groupedByBrand = $enriched
            ->groupBy('brand')
            ->map(function (Collection $rows, string $brandName): array {
                return [
                    'brand' => $brandName,
                    'rows' => $rows->values(),
                    'opening_qty' => (int) $rows->sum('opening_qty'),
                    'received_qty' => (int) $rows->sum('received_qty'),
                    'total_qty' => (int) $rows->sum('total_qty'),
                    'issued_qty' => (int) $rows->sum('issued_qty'),
                    'closing_qty' => (int) $rows->sum('closing_qty'),
                    'total_value' => round((float) $rows->sum('stock_value'), 2),
                ];
            })
            ->values();

        $scopeLabel = $effectiveBranchId !== null
            ? (Location::query()->whereKey($effectiveBranchId)->value('name') ?? 'Assigned Branch')
            : ($isRestricted ? 'No Branch Assigned' : 'All Branches');

        $selectedBrandName = $request->filled('brand_id')
            ? Brand::query()->whereKey($request->integer('brand_id'))->value('name')
            : null;

        return view('stocks.overview-sheet', [
            'groupedByBrand' => $groupedByBrand,
            'totalSkus' => $enriched->count(),
            'grandOpeningQty' => (int) $groupedByBrand->sum('opening_qty'),
            'grandReceivedQty' => (int) $groupedByBrand->sum('received_qty'),
            'grandTotalAvailableQty' => (int) $groupedByBrand->sum('total_qty'),
            'grandIssuedQty' => (int) $groupedByBrand->sum('issued_qty'),
            'grandClosingQty' => (int) $groupedByBrand->sum('closing_qty'),
            'grandTotalValue' => round((float) $groupedByBrand->sum('total_value'), 2),
            'scopeLabel' => $scopeLabel,
            'selectedBranchId' => $effectiveBranchId,
            'canSelectBranch' => ! $isRestricted,
            'locations' => ! $isRestricted ? Location::query()->active()->orderBy('name')->get(['id', 'name']) : collect(),
            'selectedBrandName' => $selectedBrandName,
            'reportDate' => $reportDate,
            'includeZero' => $includeZero,
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name']),
            'generatedAt' => now(),
            'generatedBy' => $user?->name ?? 'System',
        ]);
    }

    /**
     * Resolve the active branch scope for the Stock Overview Sheet:
     * restricted users are strictly locked to their assigned branch;
     * unrestricted users default to their own assigned branch (when set)
     * and can explicitly switch to any branch or "all".
     */
    private function resolveOverviewBranchId(Request $request): ?int
    {
        $user = $request->user();

        if (BranchScope::isRestricted($user)) {
            return BranchScope::locationId($user);
        }

        if ($request->has('branch')) {
            $raw = $request->string('branch')->toString();
            if ($raw === '' || $raw === 'all') {
                return null;
            }

            return (int) $raw;
        }

        if ($request->filled('location_id')) {
            return $request->integer('location_id');
        }

        return $user?->branch_id !== null ? (int) $user->branch_id : null;
    }

    /**
     * Stream a professionally formatted CSV of stock levels honoring all active
     * filters (or all stock when unfiltered) and strict branch isolation.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $this->authorize('inventory.view');

        $user = $request->user();
        abort_unless(! $user->isFieldRepresentative(), 403, 'Field representatives must use their assigned stock workspace.');

        $threshold = (int) Setting::get('low_stock_threshold', 5);
        $sort = in_array($request->string('sort')->toString(), self::SORTABLE, true)
            ? $request->string('sort')->toString()
            : 'product_name';
        $direction = $request->string('direction')->toString() === 'desc' ? 'desc' : 'asc';

        [$base, $qtyExpr, $branchScoped, $branchId] = $this->buildStockQuery($request, $threshold);

        $rows = (clone $base)
            ->select('units.*', 'products.purchase_price AS unit_cost')
            ->when($branchScoped && $branchId !== null, fn ($q) => $q->selectRaw("{$qtyExpr} AS quantity"))
            ->tap(fn ($q) => match ($sort) {
                'product_name' => $q->orderBy('products.name', $direction),
                'unit_cost' => $q->orderBy('products.purchase_price', $direction),
                'stock_value' => $q->orderByRaw("{$qtyExpr} * COALESCE(products.purchase_price, 0) ".$direction),
                default => $q->orderByRaw("{$qtyExpr} ".$direction),
            })
            ->get();

        $scopeLabel = $branchScoped
            ? (Location::query()->whereKey($branchId)->value('name') ?? 'Assigned Branch')
            : ($request->filled('branch')
                ? (Location::query()->whereKey($request->integer('branch'))->value('name') ?? 'Selected Branch')
                : 'All Branches');

        $activeFilters = [];
        if ($request->filled('search')) {
            $activeFilters[] = 'Search: '.$request->string('search')->toString();
        }
        if ($request->filled('brand_id')) {
            $brandName = Brand::query()->whereKey($request->integer('brand_id'))->value('name');
            if ($brandName !== null) {
                $activeFilters[] = 'Brand: '.$brandName;
            }
        }
        if ($request->filled('category_id')) {
            $categoryName = Category::query()->whereKey($request->integer('category_id'))->value('name');
            if ($categoryName !== null) {
                $activeFilters[] = 'Category: '.$categoryName;
            }
        }
        if ($request->filled('stock_status')) {
            $statusLabel = match ($request->string('stock_status')->toString()) {
                'out' => 'Out of Stock',
                'low' => 'Low Stock',
                'in' => 'In Stock',
                default => $request->string('stock_status')->toString(),
            };
            $activeFilters[] = 'Status: '.$statusLabel;
        }

        $filterSummary = $activeFilters !== [] ? implode(' | ', $activeFilters) : 'None (Full Stock Inventory)';
        $filename = 'stock_inventory_'.($activeFilters !== [] ? 'filtered_' : 'all_').now()->format('Y-m-d_His').'.csv';
        $companyName = (string) config('app.name', "Cox's Bazaar Mobile Center");
        $generatedBy = (string) ($user?->name ?? 'System');
        $generatedAt = now()->format('d M Y, h:i A');

        return response()->streamDownload(function () use ($rows, $threshold, $scopeLabel, $filterSummary, $companyName, $generatedBy, $generatedAt): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            // UTF-8 BOM for clean Excel rendering
            fwrite($out, "\xEF\xBB\xBF");

            $safe = static function (mixed $value): string {
                $str = (string) ($value ?? '');
                if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1 && ! is_numeric($str)) {
                    return "'".$str;
                }

                return $str;
            };

            // Executive Report Header
            fputcsv($out, [$safe(strtoupper($companyName))]);
            fputcsv($out, ['STOCK INVENTORY REPORT']);
            fputcsv($out, ['Generated At', $generatedAt, 'Generated By', $safe($generatedBy)]);
            fputcsv($out, ['Branch Scope', $safe($scopeLabel), 'Active Filters', $safe($filterSummary)]);
            fputcsv($out, ['Low-Stock Threshold', '<= '.$threshold.' units', 'Total Matching SKUs', (string) $rows->count()]);
            fputcsv($out, []);

            // Table Header
            fputcsv($out, [
                '#',
                'SKU',
                'Product Name',
                'Brand',
                'Category',
                'Model',
                'Storage',
                'Color',
                'Barcode',
                'Unit',
                'Quantity',
                'Unit Cost (BDT)',
                'Sale Price (BDT)',
                'Stock Value (BDT)',
                'Stock Status',
            ]);

            $totalQty = 0;
            $totalValue = 0.0;
            $inStockCount = 0;
            $lowStockCount = 0;
            $outOfStockCount = 0;

            foreach ($rows as $index => $unit) {
                $product = $unit->product;
                $qty = (int) $unit->quantity;
                $unitCost = round((float) ($unit->unit_cost ?? $product?->purchase_price ?? 0), 2);
                $salePrice = round((float) ($product?->sale_price ?? 0), 2);
                $stockValue = round($qty * $unitCost, 2);

                if ($qty <= 0) {
                    $status = 'Out of Stock';
                    $outOfStockCount++;
                } elseif ($qty <= $threshold) {
                    $status = 'Low Stock';
                    $lowStockCount++;
                } else {
                    $status = 'In Stock';
                    $inStockCount++;
                }

                $totalQty += $qty;
                $totalValue = round($totalValue + $stockValue, 2);

                fputcsv($out, [
                    (string) ($index + 1),
                    $safe($product?->product_id ?? ''),
                    $safe($product?->name ?? $unit->displayName()),
                    $safe($product?->brand?->name ?? ''),
                    $safe($product?->category?->name ?? ''),
                    $safe($product?->model ?? ''),
                    $safe($product?->storage ?? ''),
                    $safe($product?->color ?? ''),
                    $safe($product?->barcode ?? ''),
                    $safe($unit->unit ?? 'Pcs'),
                    (string) $qty,
                    number_format($unitCost, 2, '.', ''),
                    number_format($salePrice, 2, '.', ''),
                    number_format($stockValue, 2, '.', ''),
                    $status,
                ]);
            }

            // Summary / Totals Footer
            fputcsv($out, []);
            fputcsv($out, [
                '',
                'TOTAL',
                $rows->count().' SKUs (In Stock: '.$inStockCount.' | Low Stock: '.$lowStockCount.' | Out of Stock: '.$outOfStockCount.')',
                '',
                '',
                '',
                '',
                '',
                '',
                '',
                (string) $totalQty,
                '',
                '',
                number_format($totalValue, 2, '.', ''),
                '',
            ]);

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Build the base stock query with all filters and branch isolation applied.
     *
     * @return array{0: Builder<Unit>, 1: string, 2: bool, 3: int|null}
     */
    private function buildStockQuery(Request $request, int $threshold): array
    {
        $user = $request->user();
        $branchScoped = BranchScope::isRestricted($user);
        $branchId = BranchScope::locationId($user);
        $qtyExpr = 'units.quantity';

        $base = Unit::query()
            ->with(['product.brand', 'product.category'])
            ->join('products', 'products.id', '=', 'units.product_id')
            ->whereNull('products.deleted_at')
            ->when($request->filled('search'), fn ($q) => $q->search($request->string('search')->toString()))
            ->when($request->filled('brand_id'), fn ($q) => $q->where('products.brand_id', $request->integer('brand_id')))
            ->when($request->filled('category_id'), fn ($q) => $q->where('products.category_id', $request->integer('category_id')));

        if ($branchScoped) {
            if ($branchId === null) {
                $base->whereRaw('1 = 0');
            } else {
                $qtyExpr = 'COALESCE(branch_stock.quantity, 0)';

                $base->joinSub(
                    StockMovement::query()
                        ->selectRaw('unit_id, COALESCE(SUM(quantity), 0) as quantity')
                        ->where(function (Builder $query) use ($branchId): void {
                            $query->where('location_id', $branchId)
                                ->when(
                                    StockService::holdsCentralPool($branchId),
                                    fn (Builder $central) => $central->orWhereNull('location_id')
                                );
                        })
                        ->groupBy('unit_id'),
                    'branch_stock',
                    fn ($join) => $join->on('branch_stock.unit_id', '=', 'units.id')
                );
            }
        }

        $base
            ->when($request->string('stock_status')->toString() === 'out', fn ($q) => $q->whereRaw("{$qtyExpr} <= 0"))
            ->when($request->string('stock_status')->toString() === 'low', fn ($q) => $q->whereRaw("{$qtyExpr} > 0")->whereRaw("{$qtyExpr} <= ?", [$threshold]))
            ->when($request->string('stock_status')->toString() === 'in', fn ($q) => $q->whereRaw("{$qtyExpr} > ?", [$threshold]));

        return [$base, $qtyExpr, $branchScoped, $branchId];
    }

    /**
     * Stock ledger history for one product variant (modal data).
     */
    public function movements(Request $request, Unit $unit): JsonResponse
    {
        $this->authorize('inventory.view');

        abort_unless(! $request->user()->isFieldRepresentative(), 403, 'Field representatives must use their assigned stock workspace.');

        $locationFilter = $this->resolveLocationFilter($request);
        $branchLocationIds = $this->resolveBranchLocationIds($request);

        $movements = $unit->stockMovements()
            ->latest('id')
            ->when($locationFilter !== null, fn ($q) => $q->where('location_id', $locationFilter))
            ->when($branchLocationIds !== null, fn ($q) => $q->whereIn('location_id', $branchLocationIds))
            ->limit(50)
            ->get()
            ->map(fn ($movement) => [
                'date' => $movement->created_at->format('d/m/Y H:i'),
                'type' => $movement->type->label(),
                'quantity' => (int) $movement->quantity,
                'quantity_after' => (int) $movement->quantity_after,
                'note' => $movement->note,
            ]);

        return response()->json([
            'success' => true,
            'product_name' => $unit->displayName(),
            'items' => $movements,
        ]);
    }

    /**
     * The location the current view is scoped to, or null for the shared
     * overview. Restricted users are locked to their own location; a
     * restricted user without one matches nothing until the branch-aware
     * scope lands centrally.
     */
    private function resolveLocationFilter(Request $request): ?int
    {
        $user = $request->user();

        if (LocationScope::isRestricted($user)) {
            return $user->branch_id !== null ? (int) $user->branch_id : -1;
        }

        return $request->filled('location_id') ? $request->integer('location_id') : null;
    }

    /**
     * Location ids of the branch picked in the overview filter, or null when no
     * branch filter applies. Only unrestricted users may filter by branch;
     * restricted users keep their automatic location scoping. A branch without
     * locations resolves to an empty list and therefore matches nothing.
     *
     * @return array<int, int>|null
     */
    private function resolveBranchLocationIds(Request $request): ?array
    {
        if (LocationScope::isRestricted($request->user()) || ! $request->filled('branch')) {
            return null;
        }

        // Locations are merged into branches: the Branch filter lists outlet
        // locations and the selected value is a location id.
        return [$request->integer('branch')];
    }

    /**
     * Recent stock movements of the selected scope (latest first), limited to
     * the stock lines matching the current table filters.
     *
     * @param  Builder<int, Unit>  $stockQuery
     * @param  array<int, int>|null  $branchLocationIds
     * @return Collection<int, StockMovement>
     */
    private function scopedMovements(?int $locationFilter, ?array $branchLocationIds, $stockQuery): Collection
    {
        return StockMovement::query()
            ->with(['unit.product', 'location'])
            ->whereIn('unit_id', (clone $stockQuery)->select('units.id'))
            ->when($locationFilter !== null, fn ($q) => $q->where(function (Builder $query) use ($locationFilter): void {
                $query->where('location_id', $locationFilter)
                    ->when(
                        StockService::holdsCentralPool($locationFilter),
                        fn (Builder $central) => $central->orWhereNull('location_id')
                    );
            }))
            ->when($branchLocationIds !== null, fn ($q) => $q->where(function (Builder $query) use ($branchLocationIds): void {
                $query->whereIn('location_id', $branchLocationIds)
                    ->when(
                        collect($branchLocationIds)->contains(fn (int $id): bool => StockService::holdsCentralPool($id)),
                        fn (Builder $central) => $central->orWhereNull('location_id')
                    );
            }))
            ->latest('id')
            ->limit(15)
            ->get();
    }
}
