<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ApprovalStatus;
use App\Enums\ProductRequestDeliveryStatus;
use App\Enums\ProductRequestStatus;
use App\Enums\PurchaseStatus;
use App\Enums\StockTransferStatus;
use App\Enums\SupplierOrderStatus;
use App\Models\ProductRequest;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Aggregates every inventory-related request type visible to the user:
 *  - Branch Stock Requests (StockTransfer where is_request = true)
 *  - New Product Requests (ProductRequest)
 *  - Supplier Restock Orders (PurchaseOrder)
 */
class InventoryRequestService
{
    public const TYPE_ALL = 'all';

    public const TYPE_STOCK = 'stock';

    public const TYPE_PRODUCT = 'product';

    public const TYPE_SUPPLIER = 'supplier';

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

    /**
     * Count active inventory requests/deliveries for the sidebar badge.
     */
    public static function openBadgeCountFor(?User $user): int
    {
        if ($user === null || $user->isSupplierPortalUser()) {
            return 0;
        }

        $count = 0;

        if (self::canViewStockRequests($user)) {
            $count += self::stockBaseQuery($user)
                ->where(function (Builder $q): void {
                    $q->whereIn('status', [
                        StockTransferStatus::Requested->value,
                        StockTransferStatus::InTransit->value,
                    ])->orWhereHas('dispatches', fn (Builder $d) => $d->where('status', StockTransferStatus::InTransit));
                })
                ->count();
        }

        if (self::canViewProductRequests($user)) {
            $count += ProductRequest::query()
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

        if (self::canViewSupplierOrders($user)) {
            $count += self::supplierOpenQuery(self::supplierBaseQuery($user))->count();
        }

        return $count;
    }

    public static function canViewStockRequests(User $user): bool
    {
        return $user->hasRole('Super Admin')
            || $user->can('stock-transfers.manage')
            || $user->can('stock-transfers.approve');
    }

    public static function canViewProductRequests(User $user): bool
    {
        return $user->hasRole('Super Admin')
            || $user->can('products.view')
            || $user->can('products.manage');
    }

    public static function canViewSupplierOrders(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * Summary counts per request type and lifecycle bucket, honoring branch scope
     * and optional branch filter.
     *
     * @return array{
     *   types: array{all: int, stock: int, product: int, supplier: int},
     *   statuses: array{all: int, open: int, in_transit: int, completed: int, rejected: int},
     *   kpis: array{needs_action: int, in_transit: int, completed: int, rejected: int}
     * }
     */
    public function summaryCounts(User $user, ?int $branchFilterId = null, string $activeType = self::TYPE_ALL): array
    {
        $stockCounts = $this->stockCounts($user, $branchFilterId);
        $productCounts = $this->productCounts($user, $branchFilterId);
        $supplierCounts = $this->supplierCounts($user, $branchFilterId);

        $typeCounts = [
            self::TYPE_ALL => $stockCounts['all'] + $productCounts['all'] + $supplierCounts['all'],
            self::TYPE_STOCK => $stockCounts['all'],
            self::TYPE_PRODUCT => $productCounts['all'],
            self::TYPE_SUPPLIER => $supplierCounts['all'],
        ];

        $selectedBuckets = match ($activeType) {
            self::TYPE_STOCK => [$stockCounts],
            self::TYPE_PRODUCT => [$productCounts],
            self::TYPE_SUPPLIER => [$supplierCounts],
            default => [$stockCounts, $productCounts, $supplierCounts],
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
        $items = collect();

        if ($type === self::TYPE_ALL || $type === self::TYPE_STOCK) {
            $items = $items->concat($this->fetchStockEntries($user, $status, $search, $branchFilterId));
        }

        if ($type === self::TYPE_ALL || $type === self::TYPE_PRODUCT) {
            $items = $items->concat($this->fetchProductEntries($user, $status, $search, $branchFilterId));
        }

        if ($type === self::TYPE_ALL || $type === self::TYPE_SUPPLIER) {
            $items = $items->concat($this->fetchSupplierEntries($user, $status, $search, $branchFilterId));
        }

        $sorted = $items
            ->sortByDesc(fn (array $entry): int => $entry['sort_timestamp'])
            ->values();

        $total = $sorted->count();
        $slice = $sorted->slice(($page - 1) * $perPage, $perPage)->values();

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

    protected static function supplierBaseQuery(User $user): Builder
    {
        return LocationScope::scopeQuery(PurchaseOrder::query(), $user, 'location_id');
    }

    protected static function supplierOpenQuery(Builder $query): Builder
    {
        return (clone $query)
            ->where('approval_status', '!=', ApprovalStatus::Rejected->value)
            ->whereIn('purchase_status', [
                PurchaseStatus::Pending->value,
                PurchaseStatus::Ordered->value,
            ]);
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

    /**
     * @return array{all: int, open: int, in_transit: int, completed: int, rejected: int}
     */
    protected function supplierCounts(User $user, ?int $branchFilterId): array
    {
        if (! self::canViewSupplierOrders($user)) {
            return ['all' => 0, 'open' => 0, 'in_transit' => 0, 'completed' => 0, 'rejected' => 0];
        }

        $query = self::supplierBaseQuery($user);
        if ($branchFilterId !== null && BranchScope::isUnrestricted($user)) {
            $query->where('location_id', $branchFilterId);
        }

        $all = (clone $query)->count();
        $open = self::supplierOpenQuery($query)->count();
        $inTransit = (clone $query)
            ->where('approval_status', '!=', ApprovalStatus::Rejected->value)
            ->where('purchase_status', PurchaseStatus::Ordered->value)
            ->where('supplier_status', SupplierOrderStatus::Accepted->value)
            ->count();

        $completed = (clone $query)
            ->where('approval_status', '!=', ApprovalStatus::Rejected->value)
            ->where('purchase_status', PurchaseStatus::Received->value)
            ->count();

        $rejected = (clone $query)
            ->where(function (Builder $q): void {
                $q->where('purchase_status', PurchaseStatus::Cancelled->value)
                    ->orWhere('approval_status', ApprovalStatus::Rejected->value);
            })
            ->count();

        return [
            'all' => $all,
            'open' => $open,
            'in_transit' => $inTransit,
            'completed' => $completed,
            'rejected' => $rejected,
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function fetchStockEntries(User $user, string $status, ?string $search, ?int $branchFilterId): Collection
    {
        if (! self::canViewStockRequests($user)) {
            return collect();
        }

        $query = self::stockBaseQuery($user)
            ->with([
                'fromLocation',
                'toLocation',
                'creator',
                'items.unit.product',
                'dispatches' => fn ($q) => $q->orderByDesc('id'),
            ]);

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

        return $query->latest('id')->get()->map(function (StockTransfer $transfer) use ($user): array {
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

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function fetchProductEntries(User $user, string $status, ?string $search, ?int $branchFilterId): Collection
    {
        if (! self::canViewProductRequests($user)) {
            return collect();
        }

        $query = ProductRequest::query()
            ->visibleTo($user)
            ->with(['location', 'brand', 'category', 'requester', 'createdProduct']);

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

        return $query->latest('id')->get()->map(function (ProductRequest $productRequest): array {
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

    /**
     * @return Collection<int, array<string, mixed>>
     */
    protected function fetchSupplierEntries(User $user, string $status, ?string $search, ?int $branchFilterId): Collection
    {
        if (! self::canViewSupplierOrders($user)) {
            return collect();
        }

        $query = self::supplierBaseQuery($user)
            ->with(['supplier', 'location', 'creator', 'items.unit.product']);

        if ($branchFilterId !== null && BranchScope::isUnrestricted($user)) {
            $query->where('location_id', $branchFilterId);
        }

        if ($search !== null && $search !== '') {
            $query->where(function (Builder $q) use ($search): void {
                $q->where('reference_no', 'like', "%{$search}%")
                    ->orWhereHas('supplier', fn (Builder $s) => $s->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('location', fn (Builder $l) => $l->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('creator', fn (Builder $u) => $u->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('items.unit.product', fn (Builder $p) => $p->where('name', 'like', "%{$search}%"));
            });
        }

        $query->when($status === self::STATUS_OPEN, function (Builder $q): void {
            $q->where('approval_status', '!=', ApprovalStatus::Rejected->value)
                ->whereIn('purchase_status', [
                    PurchaseStatus::Pending->value,
                    PurchaseStatus::Ordered->value,
                ]);
        })->when($status === self::STATUS_IN_TRANSIT, function (Builder $q): void {
            $q->where('approval_status', '!=', ApprovalStatus::Rejected->value)
                ->where('purchase_status', PurchaseStatus::Ordered->value)
                ->where('supplier_status', SupplierOrderStatus::Accepted->value);
        })->when($status === self::STATUS_COMPLETED, function (Builder $q): void {
            $q->where('approval_status', '!=', ApprovalStatus::Rejected->value)
                ->where('purchase_status', PurchaseStatus::Received->value);
        })->when($status === self::STATUS_REJECTED, function (Builder $q): void {
            $q->where(function (Builder $inner): void {
                $inner->where('purchase_status', PurchaseStatus::Cancelled->value)
                    ->orWhere('approval_status', ApprovalStatus::Rejected->value);
            });
        });

        return $query->latest('id')->get()->map(function (PurchaseOrder $order): array {
            [$badgeValue, $badgeLabel] = $order->managerDisplayStatus();

            $itemLabels = $order->items
                ->map(fn (PurchaseOrderItem $item): string => trim(($item->unit?->product?->name ?? 'Item').' × '.(int) $item->quantity))
                ->values();

            $headline = $itemLabels->take(2)->implode(', ');
            if ($itemLabels->count() > 2) {
                $headline .= ' +'.($itemLabels->count() - 2).' more';
            }
            if ($headline === '') {
                $headline = 'Supplier Order '.$order->reference_no;
            }

            $totalQty = (int) $order->items->sum('quantity');
            $readyToReceive = $order->purchase_status === PurchaseStatus::Ordered
                && $order->supplier_status === SupplierOrderStatus::Accepted;

            return [
                'type' => self::TYPE_SUPPLIER,
                'type_label' => 'Supplier Order',
                'reference' => $order->reference_no,
                'title' => $headline,
                'subtitle' => ($order->supplier?->name ?? 'Supplier').' → '.($order->location?->name ?? 'Warehouse'),
                'branch_name' => $order->location?->name ?? 'Main Warehouse',
                'source_name' => $order->supplier?->name ?? 'Supplier',
                'requester_name' => $order->creator?->name ?? '—',
                'date_label' => ($order->order_date ?? $order->created_at)?->format('d M Y, h:i A') ?? '—',
                'sort_timestamp' => ($order->order_date ?? $order->created_at)?->getTimestamp() ?? 0,
                'status_value' => $badgeValue,
                'status_label' => $badgeLabel,
                'secondary_badge_value' => $readyToReceive ? 'in-transit' : null,
                'secondary_badge_label' => $readyToReceive ? 'Accepted by Supplier' : null,
                'metrics' => [
                    'quantity' => $totalQty,
                    'items_count' => $order->items->count(),
                    'amount' => (float) $order->grand_total,
                    'ready_to_receive' => $readyToReceive,
                ],
                'show_url' => route('purchase-invoices.show', $order),
                'in_transit_url' => null,
                'model' => $order,
            ];
        });
    }
}
