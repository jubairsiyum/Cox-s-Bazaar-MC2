<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ProductRequestDeliveryStatus;
use App\Enums\ProductRequestStatus;
use App\Enums\StockTransferStatus;
use App\Models\ProductRequest;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Aggregates the inventory-related request types visible to the user:
 *  - Branch Stock Requests (StockTransfer where is_request = true)
 *  - New Product Requests (ProductRequest)
 */
class InventoryRequestService
{
    public const TYPE_ALL = 'all';

    public const TYPE_STOCK = 'stock';

    public const TYPE_PRODUCT = 'product';

    public const STATUS_ALL = '';

    public const STATUS_OPEN = 'open';

    public const STATUS_IN_TRANSIT = 'in_transit';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_REJECTED = 'rejected';

    /**
     * Headquarters (Super Admin) sources stock and new products from suppliers
     * rather than requesting from branches. Managers and outlet staff always
     * request stock and new products internally via HQ/warehouse.
     */
    public static function isHqOrWarehouse(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    private const BADGE_CACHE_VERSION_KEY = 'inventory_requests_badge_version';

    private const BADGE_CACHE_TTL_SECONDS = 60;

    private static bool $badgeInvalidationScheduled = false;

    /**
     * Count active inventory requests/deliveries for the sidebar badge.
     */
    public static function openBadgeCountFor(?User $user): int
    {
        if ($user === null) {
            return 0;
        }

        $canStock = self::canViewStockRequests($user);
        $canProduct = self::canViewProductRequests($user);

        if (! $canStock && ! $canProduct) {
            return 0;
        }

        $attrKey = '_open_inventory_requests_badge_'.$user->id;
        if (app()->bound('request')) {
            $req = request();
            if ($req->attributes->has($attrKey)) {
                return (int) $req->attributes->get($attrKey);
            }
        }

        $version = (int) Cache::rememberForever(self::BADGE_CACHE_VERSION_KEY, static fn (): int => 1);
        $branchScope = BranchScope::isUnrestricted($user)
            ? 'all'
            : ('loc:'.(BranchScope::locationId($user) ?? 'none'));
        $cacheKey = "inventory_requests:badge:v{$version}:u{$user->id}:{$branchScope}:s".($canStock ? '1' : '0').':p'.($canProduct ? '1' : '0');

        $count = (int) Cache::remember($cacheKey, self::BADGE_CACHE_TTL_SECONDS, static function () use ($user, $canStock, $canProduct): int {
            $total = 0;

            if ($canStock) {
                $total += self::stockBaseQuery($user)
                    ->where(function (Builder $q): void {
                        $q->whereIn('status', [
                            StockTransferStatus::Requested->value,
                            StockTransferStatus::InTransit->value,
                        ])->orWhereHas('dispatches', fn (Builder $d) => $d->where('status', StockTransferStatus::InTransit));
                    })
                    ->count();
            }

            if ($canProduct) {
                $total += ProductRequest::query()
                    ->visibleTo($user)
                    ->where(function (Builder $q): void {
                        $q->where('status', ProductRequestStatus::Pending->value)
                            ->orWhere(function (Builder $transit): void {
                                $transit->where('status', ProductRequestStatus::Approved->value)
                                    ->where('delivery_status', ProductRequestDeliveryStatus::InTransit->value);
                            });
                    })
                    ->count();
            }

            return $total;
        });

        if (app()->bound('request')) {
            request()->attributes->set($attrKey, $count);
        }

        return $count;
    }

    /**
     * Bump the inventory request sidebar badge cache epoch safely after commit.
     */
    public static function scheduleBadgeCacheInvalidation(): void
    {
        if (app()->bound('request')) {
            foreach (array_keys(request()->attributes->all()) as $key) {
                if (str_starts_with($key, '_open_inventory_requests_badge_')) {
                    request()->attributes->remove($key);
                }
            }
        }

        if (app()->runningUnitTests() && DB::transactionLevel() >= 1) {
            self::flushBadgeCache();

            return;
        }

        if (self::$badgeInvalidationScheduled) {
            return;
        }

        self::$badgeInvalidationScheduled = true;

        DB::afterCommit(static function (): void {
            self::$badgeInvalidationScheduled = false;
            self::flushBadgeCache();
        });

        DB::afterRollBack(static function (): void {
            self::$badgeInvalidationScheduled = false;
        });
    }

    public static function flushBadgeCache(): void
    {
        Cache::add(self::BADGE_CACHE_VERSION_KEY, 1);
        Cache::increment(self::BADGE_CACHE_VERSION_KEY);
    }

    public static function canViewStockRequests(User $user): bool
    {
        return $user->hasRole('Super Admin')
            || $user->can('stock-transfers.manage')
            || $user->can('stock-transfers.approve');
    }

    public static function canViewProductRequests(User $user): bool
    {
        return ! $user->isFieldRepresentative()
            && ($user->hasRole('Super Admin')
                || $user->can('products.view')
                || $user->can('products.manage'));
    }

    /**
     * Summary counts per request type and lifecycle bucket, honoring branch scope
     * and optional branch filter.
     *
     * @return array{
     *   types: array{all: int, stock: int, product: int},
     *   statuses: array{all: int, open: int, in_transit: int, completed: int, rejected: int},
     *   kpis: array{needs_action: int, in_transit: int, completed: int, rejected: int}
     * }
     */
    public function summaryCounts(User $user, ?int $branchFilterId = null, string $activeType = self::TYPE_ALL): array
    {
        $stockCounts = $this->stockCounts($user, $branchFilterId);
        $productCounts = $this->productCounts($user, $branchFilterId);

        $typeCounts = [
            self::TYPE_ALL => $stockCounts['all'] + $productCounts['all'],
            self::TYPE_STOCK => $stockCounts['all'],
            self::TYPE_PRODUCT => $productCounts['all'],
        ];

        $selectedBuckets = match ($activeType) {
            self::TYPE_STOCK => [$stockCounts],
            self::TYPE_PRODUCT => [$productCounts],
            default => [$stockCounts, $productCounts],
        };

        $statuses = [
            'all' => 0,
            self::STATUS_OPEN => 0,
            self::STATUS_IN_TRANSIT => 0,
            self::STATUS_COMPLETED => 0,
            self::STATUS_REJECTED => 0,
        ];

        foreach ($selectedBuckets as $bucket) {
            $statuses['all'] += $bucket['all'];
            $statuses[self::STATUS_OPEN] += $bucket['open'];
            $statuses[self::STATUS_IN_TRANSIT] += $bucket['in_transit'];
            $statuses[self::STATUS_COMPLETED] += $bucket['completed'];
            $statuses[self::STATUS_REJECTED] += $bucket['rejected'];
        }

        return [
            'types' => $typeCounts,
            'statuses' => $statuses,
            'kpis' => [
                'needs_action' => $statuses[self::STATUS_OPEN],
                'in_transit' => $statuses[self::STATUS_IN_TRANSIT],
                'completed' => $statuses[self::STATUS_COMPLETED],
                'rejected' => $statuses[self::STATUS_REJECTED],
            ],
        ];
    }

    /**
     * Build a paginated list of normalized inventory request entries.
     *
     * @param  array<string, mixed>  $queryParams
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(
        User $user,
        string $type = self::TYPE_ALL,
        string $status = self::STATUS_ALL,
        ?string $search = null,
        ?int $branchFilterId = null,
        int $perPage = 15,
        int $page = 1,
        string $pageUrl = '/requests',
        array $queryParams = []
    ): LengthAwarePaginator {
        $page = max(1, $page);
        $offset = ($page - 1) * $perPage;
        $window = $offset + $perPage;

        $includeStock = ($type === self::TYPE_ALL || $type === self::TYPE_STOCK) && self::canViewStockRequests($user);
        $includeProduct = ($type === self::TYPE_ALL || $type === self::TYPE_PRODUCT) && self::canViewProductRequests($user);

        $stockQuery = $includeStock ? $this->filteredStockQuery($user, $status, $search, $branchFilterId) : null;
        $productQuery = $includeProduct ? $this->filteredProductQuery($user, $status, $search, $branchFilterId) : null;

        $total = ($stockQuery !== null ? (clone $stockQuery)->count() : 0)
            + ($productQuery !== null ? (clone $productQuery)->count() : 0);

        $candidates = collect();

        if ($stockQuery !== null) {
            $stockRows = (clone $stockQuery)
                ->select(['id', 'transfer_date', 'created_at'])
                ->orderByRaw('COALESCE(transfer_date, created_at) DESC')
                ->orderByDesc('id')
                ->when(! $includeProduct, fn (Builder $q) => $q->offset($offset)->limit($perPage), fn (Builder $q) => $q->limit($window))
                ->get();

            foreach ($stockRows as $row) {
                $candidates->push([
                    'type' => self::TYPE_STOCK,
                    'id' => (int) $row->id,
                    'sort_timestamp' => ($row->transfer_date ?? $row->created_at)?->getTimestamp() ?? 0,
                ]);
            }
        }

        if ($productQuery !== null) {
            $productRows = (clone $productQuery)
                ->select(['id', 'created_at'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->when(! $includeStock, fn (Builder $q) => $q->offset($offset)->limit($perPage), fn (Builder $q) => $q->limit($window))
                ->get();

            foreach ($productRows as $row) {
                $candidates->push([
                    'type' => self::TYPE_PRODUCT,
                    'id' => (int) $row->id,
                    'sort_timestamp' => $row->created_at?->getTimestamp() ?? 0,
                ]);
            }
        }

        $selected = ($includeStock && $includeProduct)
            ? $candidates->sortByDesc(fn (array $entry): int => $entry['sort_timestamp'])->values()->slice($offset, $perPage)->values()
            : $candidates->values();

        $stockIds = $selected->where('type', self::TYPE_STOCK)->pluck('id')->all();
        $productIds = $selected->where('type', self::TYPE_PRODUCT)->pluck('id')->all();

        $stockMap = $stockIds === []
            ? collect()
            : $this->hydrateStockEntries($user, $stockIds)->keyBy(fn (array $entry): int => (int) $entry['model']->id);

        $productMap = $productIds === []
            ? collect()
            : $this->hydrateProductEntries($productIds)->keyBy(fn (array $entry): int => (int) $entry['model']->id);

        $slice = $selected
            ->map(fn (array $ref): ?array => $ref['type'] === self::TYPE_STOCK ? $stockMap->get($ref['id']) : $productMap->get($ref['id']))
            ->filter()
            ->values();

        return new LengthAwarePaginator(
            $slice,
            $total,
            $perPage,
            $page,
            [
                'path' => $pageUrl,
                'query' => $queryParams,
            ]
        );
    }

    /**
     * Root branch stock requests (excludes child dispatch records).
     */
    protected static function stockBaseQuery(User $user): Builder
    {
        $query = StockTransfer::query()
            ->where('is_request', true)
            ->whereNull('parent_transfer_id');

        $accessibleIds = LocationScope::accessibleLocationIds($user);
        if ($accessibleIds !== null) {
            if ($accessibleIds === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(function (Builder $q) use ($accessibleIds): void {
                    $q->whereIn('from_location_id', $accessibleIds)
                        ->orWhereIn('to_location_id', $accessibleIds);
                });
            }
        }

        return $query;
    }

    /**
     * @return array{all: int, open: int, in_transit: int, completed: int, rejected: int}
     */
    protected function stockCounts(User $user, ?int $branchFilterId): array
    {
        if (! self::canViewStockRequests($user)) {
            return ['all' => 0, 'open' => 0, 'in_transit' => 0, 'completed' => 0, 'rejected' => 0];
        }

        $query = self::stockBaseQuery($user);
        if ($branchFilterId !== null && BranchScope::isUnrestricted($user)) {
            $query->where(fn (Builder $q) => $q->where('from_location_id', $branchFilterId)->orWhere('to_location_id', $branchFilterId));
        }

        $all = (clone $query)->count();

        $inTransit = (clone $query)
            ->where(function (Builder $q): void {
                $q->where('status', StockTransferStatus::InTransit->value)
                    ->orWhere(function (Builder $openWithChild): void {
                        $openWithChild->where('status', StockTransferStatus::Requested->value)
                            ->whereHas('dispatches', fn (Builder $d) => $d->where('status', StockTransferStatus::InTransit));
                    });
            })
            ->count();

        $open = (clone $query)
            ->where(function (Builder $q): void {
                $q->whereIn('status', [
                    StockTransferStatus::Requested->value,
                    StockTransferStatus::InTransit->value,
                ])->orWhereHas('dispatches', fn (Builder $d) => $d->where('status', StockTransferStatus::InTransit));
            })
            ->count();

        $completed = (clone $query)->where('status', StockTransferStatus::Received->value)->count();
        $rejected = (clone $query)->whereIn('status', [
            StockTransferStatus::Rejected->value,
            StockTransferStatus::Cancelled->value,
        ])->count();

        return [
            'all' => $all,
            'open' => $open,
            'in_transit' => $inTransit,
            'completed' => $completed,
            'rejected' => $rejected,
        ];
    }

    /**
     * @return array{all: int, open: int, in_transit: int, completed: int, rejected: int}
     */
    protected function productCounts(User $user, ?int $branchFilterId): array
    {
        if (! self::canViewProductRequests($user)) {
            return ['all' => 0, 'open' => 0, 'in_transit' => 0, 'completed' => 0, 'rejected' => 0];
        }

        $query = ProductRequest::query()->visibleTo($user);
        if ($branchFilterId !== null && BranchScope::isUnrestricted($user)) {
            $query->where('location_id', $branchFilterId);
        }

        $all = (clone $query)->count();
        $inTransit = (clone $query)
            ->where('status', ProductRequestStatus::Approved->value)
            ->where('delivery_status', ProductRequestDeliveryStatus::InTransit->value)
            ->count();

        $open = (clone $query)
            ->where(function (Builder $q): void {
                $q->where('status', ProductRequestStatus::Pending->value)
                    ->orWhere(function (Builder $transit): void {
                        $transit->where('status', ProductRequestStatus::Approved->value)
                            ->where('delivery_status', ProductRequestDeliveryStatus::InTransit->value);
                    });
            })
            ->count();

        $completed = (clone $query)
            ->where('status', ProductRequestStatus::Approved->value)
            ->where(function (Builder $q): void {
                $q->whereNull('delivery_status')
                    ->orWhere('delivery_status', ProductRequestDeliveryStatus::Delivered->value);
            })
            ->count();

        $rejected = (clone $query)->where('status', ProductRequestStatus::Rejected->value)->count();

        return [
            'all' => $all,
            'open' => $open,
            'in_transit' => $inTransit,
            'completed' => $completed,
            'rejected' => $rejected,
        ];
    }

    protected function filteredStockQuery(User $user, string $status, ?string $search, ?int $branchFilterId): Builder
    {
        $query = self::stockBaseQuery($user);

        if ($branchFilterId !== null && BranchScope::isUnrestricted($user)) {
            $query->where(fn (Builder $q) => $q->where('from_location_id', $branchFilterId)->orWhere('to_location_id', $branchFilterId));
        }

        if ($search !== null && $search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->search($search)
                    ->orWhereHas('creator', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('items.unit.product', fn (Builder $p) => $p->where('name', 'like', "%{$search}%"));
            });
        }

        $query->when($status === self::STATUS_OPEN, function (Builder $q): void {
            $q->where(function (Builder $inner): void {
                $inner->whereIn('status', [
                    StockTransferStatus::Requested->value,
                    StockTransferStatus::InTransit->value,
                ])->orWhereHas('dispatches', fn (Builder $d) => $d->where('status', StockTransferStatus::InTransit));
            });
        })->when($status === self::STATUS_IN_TRANSIT, function (Builder $q): void {
            $q->where(function (Builder $inner): void {
                $inner->where('status', StockTransferStatus::InTransit->value)
                    ->orWhere(function (Builder $openWithChild): void {
                        $openWithChild->where('status', StockTransferStatus::Requested->value)
                            ->whereHas('dispatches', fn (Builder $d) => $d->where('status', StockTransferStatus::InTransit));
                    });
            });
        })->when($status === self::STATUS_COMPLETED, function (Builder $q): void {
            $q->where('status', StockTransferStatus::Received->value);
        })->when($status === self::STATUS_REJECTED, function (Builder $q): void {
            $q->whereIn('status', [
                StockTransferStatus::Rejected->value,
                StockTransferStatus::Cancelled->value,
            ]);
        });

        return $query;
    }

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, array<string, mixed>>
     */
    protected function hydrateStockEntries(User $user, array $ids): Collection
    {
        $transfers = StockTransfer::query()
            ->whereIn('id', $ids)
            ->with([
                'fromLocation',
                'toLocation',
                'creator',
                'items.unit.product',
                'dispatches' => fn ($q) => $q->orderByDesc('id'),
            ])
            ->get();

        return $transfers->map(function (StockTransfer $transfer) use ($user): array {
            $displayStatus = $transfer->displayStatusFor($user);
            $requestedTotal = $transfer->items->sum(fn (StockTransferItem $item): int => $item->requestedQty());
            $dispatchedTotal = $transfer->items->sum(fn (StockTransferItem $item): int => $item->dispatchedQty());
            $receivedTotal = $transfer->items->sum(fn (StockTransferItem $item): int => $item->receivedQty());
            $inTransitChild = $transfer->dispatches->first(fn (StockTransfer $child): bool => $child->status === StockTransferStatus::InTransit);

            $productNames = $transfer->items
                ->map(fn (StockTransferItem $item): string => trim(($item->unit?->product?->name ?? 'Item').' × '.$item->requestedQty()))
                ->values();

            $headline = $productNames->take(2)->implode(', ');
            if ($productNames->count() > 2) {
                $headline .= ' +'.($productNames->count() - 2).' more';
            }
            if ($headline === '') {
                $headline = 'Stock Request '.$transfer->reference_no;
            }

            $timestamp = ($transfer->transfer_date ?? $transfer->created_at)?->getTimestamp() ?? 0;

            return [
                'type' => self::TYPE_STOCK,
                'type_label' => 'Stock Request',
                'reference' => $transfer->reference_no,
                'title' => $headline,
                'subtitle' => ($transfer->fromLocation?->name ?? 'Source').' → '.($transfer->toLocation?->name ?? 'Branch'),
                'branch_name' => $transfer->toLocation?->name ?? '—',
                'source_name' => $transfer->fromLocation?->name ?? '—',
                'requester_name' => $transfer->creator?->name ?? '—',
                'date_label' => ($transfer->transfer_date ?? $transfer->created_at)?->format('d M Y, h:i A') ?? '—',
                'sort_timestamp' => $timestamp,
                'status_value' => $displayStatus['value'],
                'status_label' => $displayStatus['label'],
                'secondary_badge_value' => $inTransitChild !== null ? 'in-transit' : null,
                'secondary_badge_label' => $inTransitChild !== null ? 'Delivery In Transit' : null,
                'metrics' => [
                    'requested' => $requestedTotal,
                    'dispatched' => $dispatchedTotal,
                    'received' => $receivedTotal,
                    'items_count' => $transfer->items->count(),
                ],
                'show_url' => route('stock-transfers.show', $transfer),
                'in_transit_url' => $inTransitChild !== null ? route('stock-transfers.show', $inTransitChild) : null,
                'model' => $transfer,
            ];
        });
    }

    protected function filteredProductQuery(User $user, string $status, ?string $search, ?int $branchFilterId): Builder
    {
        $query = ProductRequest::query()->visibleTo($user);

        if ($branchFilterId !== null && BranchScope::isUnrestricted($user)) {
            $query->where('location_id', $branchFilterId);
        }

        if ($search !== null && $search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhere('note', 'like', "%{$search}%")
                    ->orWhereHas('brand', fn (Builder $b) => $b->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('category', fn (Builder $c) => $c->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('location', fn (Builder $l) => $l->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('requester', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"));
            });
        }

        $query->when($status === self::STATUS_OPEN, function (Builder $q): void {
            $q->where(function (Builder $inner): void {
                $inner->where('status', ProductRequestStatus::Pending->value)
                    ->orWhere(function (Builder $transit): void {
                        $transit->where('status', ProductRequestStatus::Approved->value)
                            ->where('delivery_status', ProductRequestDeliveryStatus::InTransit->value);
                    });
            });
        })->when($status === self::STATUS_IN_TRANSIT, function (Builder $q): void {
            $q->where('status', ProductRequestStatus::Approved->value)
                ->where('delivery_status', ProductRequestDeliveryStatus::InTransit->value);
        })->when($status === self::STATUS_COMPLETED, function (Builder $q): void {
            $q->where('status', ProductRequestStatus::Approved->value)
                ->where(function (Builder $inner): void {
                    $inner->whereNull('delivery_status')
                        ->orWhere('delivery_status', ProductRequestDeliveryStatus::Delivered->value);
                });
        })->when($status === self::STATUS_REJECTED, function (Builder $q): void {
            $q->where('status', ProductRequestStatus::Rejected->value);
        });

        return $query;
    }

    /**
     * @param  array<int, int>  $ids
     * @return Collection<int, array<string, mixed>>
     */
    protected function hydrateProductEntries(array $ids): Collection
    {
        $requests = ProductRequest::query()
            ->whereIn('id', $ids)
            ->with(['location', 'brand', 'category', 'requester', 'createdProduct'])
            ->get();

        return $requests->map(function (ProductRequest $productRequest): array {
            $subtitleParts = array_filter([
                $productRequest->brand?->name ?? 'Unbranded',
                $productRequest->category?->name ?? 'Uncategorized',
                $productRequest->quantity > 0 ? $productRequest->quantity.' '.($productRequest->unit ?? 'pcs') : null,
            ]);

            return [
                'type' => self::TYPE_PRODUCT,
                'type_label' => 'New Product',
                'reference' => 'PR-'.str_pad((string) $productRequest->id, 4, '0', STR_PAD_LEFT),
                'title' => $productRequest->displayName(),
                'subtitle' => implode(' · ', $subtitleParts),
                'branch_name' => $productRequest->location?->name ?? '—',
                'source_name' => 'Headquarters Catalog',
                'requester_name' => $productRequest->requester?->name ?? '—',
                'date_label' => $productRequest->created_at?->format('d M Y, h:i A') ?? '—',
                'sort_timestamp' => $productRequest->created_at?->getTimestamp() ?? 0,
                'status_value' => $productRequest->status->badge(),
                'status_label' => $productRequest->status->label(),
                'secondary_badge_value' => $productRequest->delivery_status?->badge(),
                'secondary_badge_label' => $productRequest->delivery_status?->label(),
                'metrics' => [
                    'quantity' => (int) $productRequest->quantity,
                    'unit' => $productRequest->unit ?? 'pcs',
                    'sku' => $productRequest->createdProduct?->product_id,
                ],
                'show_url' => route('products.requests.show', $productRequest),
                'in_transit_url' => null,
                'model' => $productRequest,
            ];
        });
    }
}
