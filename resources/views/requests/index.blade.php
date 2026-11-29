@extends('layouts.app')

@section('title', 'Inventory Requests — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Requests')

@section('content')
@php
    $buildUrl = static function (array $overrides = []) use ($currentType, $currentStatus, $search, $branchFilterId): string {
        $params = array_merge([
            'type' => $currentType !== 'all' ? $currentType : null,
            'status' => $currentStatus !== '' ? $currentStatus : null,
            'search' => $search !== '' ? $search : null,
            'branch' => $branchFilterId,
        ], $overrides);

        return route('requests.index', array_filter(
            $params,
            static fn (mixed $v): bool => $v !== null && $v !== ''
        ));
    };

    $typeTabs = array_values(array_filter([
        [
            'key' => 'all',
            'label' => 'All Requests',
            'count' => $summary['types']['all'],
            'icon' => 'enquiries',
            'visible' => true,
        ],
        [
            'key' => 'stock',
            'label' => 'Stock Requests',
            'count' => $summary['types']['stock'],
            'icon' => 'box',
            'visible' => $canViewStock,
        ],
        [
            'key' => 'product',
            'label' => 'New Product Requests',
            'count' => $summary['types']['product'],
            'icon' => 'smartphone',
            'visible' => $canViewProduct,
        ],
        [
            'key' => 'supplier',
            'label' => 'Supplier Orders',
            'count' => $summary['types']['supplier'],
            'icon' => 'warehouse',
            'visible' => $canViewSupplier,
        ],
    ], static fn (array $tab): bool => $tab['visible']));

    $statusPills = [
        '' => ['label' => 'All Statuses', 'count' => $summary['statuses']['all'], 'tone' => 'text-ink'],
        'open' => ['label' => 'Needs Action', 'count' => $summary['statuses']['open'], 'tone' => 'text-warning'],
        'in_transit' => ['label' => 'In Transit', 'count' => $summary['statuses']['in_transit'], 'tone' => 'text-brand-500'],
        'completed' => ['label' => 'Completed', 'count' => $summary['statuses']['completed'], 'tone' => 'text-success'],
        'rejected' => ['label' => 'Rejected / Cancelled', 'count' => $summary['statuses']['rejected'], 'tone' => 'text-danger'],
    ];

    $typeToneMap = [
        'stock' => 'bg-brand-500/10 text-brand-500 ring-brand-500/20',
        'product' => 'bg-warning/10 text-warning ring-warning/20',
        'supplier' => 'bg-success/10 text-success ring-success/20',
    ];

    $showLowStockStrip = $lowStockSuggestions->isNotEmpty()
        && (
            ($isHqOrWarehouse && auth()->user()?->can('create', App\Models\PurchaseOrder::class))
            || (! $isHqOrWarehouse && auth()->user()?->can('createRequest', App\Models\StockTransfer::class))
        );
@endphp

<div x-data="{
        rejectOpen: false,
        rejectAction: '',
        rejectTitle: '',
        rejectReason: '',
        openReject(actionUrl, title) {
            this.rejectAction = actionUrl;
            this.rejectTitle = title;
            this.rejectReason = '';
            this.rejectOpen = true;
            this.$nextTick(() => this.$refs.rejectReasonInput?.focus());
        }
     }"
     class="space-y-6">

    {{-- Top Breadcrumb & Executive Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <nav class="flex items-center gap-1.5 text-xs text-muted mb-2" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <span class="text-muted">Inventory</span>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Requests</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Inventory Requests</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                    <span class="size-1.5 rounded-full bg-brand-500"></span>
                    {{ number_format($summary['types']['all']) }} {{ Str::plural('request', $summary['types']['all']) }}
                </span>
                @if($summary['kpis']['needs_action'] > 0)
                    <a href="{{ $buildUrl(['status' => 'open']) }}"
                       class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-700 ring-1 ring-amber-200/90 hover:bg-amber-100 dark:bg-amber-500/15 dark:text-amber-300 dark:ring-amber-500/30 dark:hover:bg-amber-500/25 transition-colors tabular-nums">
                        <span class="size-1.5 rounded-full bg-amber-500 dark:bg-amber-400"></span>
                        {{ number_format($summary['kpis']['needs_action']) }} needing action
                    </a>
                @endif
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">
                @if($isHqOrWarehouse)
                    Review incoming branch stock and product requests, and raise warehouse replenishment or new-product orders directly to suppliers.
                @else
                    Request stock or new products for your branch, track supplier deliveries, and confirm receipts.
                @endif
            </p>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap shrink-0">
            @if($isHqOrWarehouse)
                @can('create', App\Models\PurchaseOrder::class)
                    <a href="{{ route('purchase-orders.create', array_filter(['location_id' => $warehouseId])) }}"
                       class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                        <x-icon name="warehouse" class="size-4" />
                        <span>Request Stock from Supplier</span>
                    </a>
                @endcan
                @can('create', App\Models\Product::class)
                    <a href="{{ route('products.create', ['supplier_request' => 1]) }}"
                       class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors">
                        <x-icon name="plus" class="size-4 text-brand-500" />
                        <span>New Product from Supplier</span>
                    </a>
                @elsecan('create', App\Models\ProductRequest::class)
                    <a href="{{ route('products.requests.create') }}"
                       class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors">
                        <x-icon name="plus" class="size-4 text-brand-500" />
                        <span>New Product Request</span>
                    </a>
                @endcan
            @else
                @can('createRequest', App\Models\StockTransfer::class)
                    <a href="{{ route('stock-transfers.requests.create') }}"
                       class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                        <x-icon name="box" class="size-4" />
                        <span>Request Stock</span>
                    </a>
                @endcan
                @can('create', App\Models\ProductRequest::class)
                    <a href="{{ route('products.requests.create') }}"
                       class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors">
                        <x-icon name="plus" class="size-4 text-brand-500" />
                        <span>New Product Request</span>
                    </a>
                @endcan
            @endif
        </div>
    </div>

    {{-- KPI Intelligence Strip --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5 sm:gap-4">
        <a href="{{ $buildUrl(['status' => 'open']) }}"
           class="group rounded-3xl border {{ $currentStatus === 'open' ? 'border-amber-400 bg-amber-50/70 dark:border-amber-500/50 dark:bg-amber-500/10' : 'border-line bg-surface hover:border-amber-400/70 dark:hover:border-amber-500/40' }} p-4 sm:p-5 shadow-card transition-all">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-muted">Needs Action</span>
                <span class="flex size-9 items-center justify-center rounded-2xl bg-amber-100/90 text-amber-600 ring-1 ring-amber-200/90 dark:bg-amber-500/15 dark:text-amber-400 dark:ring-amber-500/25">
                    <x-icon name="alert-triangle" class="size-4.5" />
                </span>
            </div>
            <p class="mt-3 text-2xl sm:text-3xl font-bold text-ink tabular-nums">{{ number_format($summary['kpis']['needs_action']) }}</p>
            <p class="mt-1 text-[11px] text-muted">Pending approvals &amp; open supplier orders</p>
        </a>

        <a href="{{ $buildUrl(['status' => 'in_transit']) }}"
           class="group rounded-3xl border {{ $currentStatus === 'in_transit' ? 'border-brand-500 bg-brand-500/5' : 'border-line bg-surface hover:border-brand-500/50' }} p-4 sm:p-5 shadow-card transition-all">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-muted">In Transit / Ordered</span>
                <span class="flex size-9 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="truck" class="size-4.5" />
                </span>
            </div>
            <p class="mt-3 text-2xl sm:text-3xl font-bold text-ink tabular-nums">{{ number_format($summary['kpis']['in_transit']) }}</p>
            <p class="mt-1 text-[11px] text-muted">On the way &amp; awaiting receipt</p>
        </a>

        <a href="{{ $buildUrl(['status' => 'completed']) }}"
           class="group rounded-3xl border {{ $currentStatus === 'completed' ? 'border-success bg-success/5' : 'border-line bg-surface hover:border-success/50' }} p-4 sm:p-5 shadow-card transition-all">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-muted">Completed</span>
                <span class="flex size-9 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                    <x-icon name="check" class="size-4.5" />
                </span>
            </div>
            <p class="mt-3 text-2xl sm:text-3xl font-bold text-ink tabular-nums">{{ number_format($summary['kpis']['completed']) }}</p>
            <p class="mt-1 text-[11px] text-muted">Received stock &amp; delivered products</p>
        </a>

        <a href="{{ $buildUrl(['status' => 'rejected']) }}"
           class="group rounded-3xl border {{ $currentStatus === 'rejected' ? 'border-danger bg-danger/5' : 'border-line bg-surface hover:border-danger/50' }} p-4 sm:p-5 shadow-card transition-all">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold uppercase tracking-wider text-muted">Closed / Declined</span>
                <span class="flex size-9 items-center justify-center rounded-2xl bg-danger/10 text-danger ring-1 ring-danger/20">
                    <x-icon name="enquiries" class="size-4.5" />
                </span>
            </div>
            <p class="mt-3 text-2xl sm:text-3xl font-bold text-ink tabular-nums">{{ number_format($summary['kpis']['rejected']) }}</p>
            <p class="mt-1 text-[11px] text-muted">Rejected or cancelled requests</p>
        </a>
    </div>

    {{-- Quick Low-Stock Restock Strip --}}
    @if($showLowStockStrip)
        <div class="rounded-3xl border border-amber-200/90 dark:border-amber-500/25 bg-gradient-to-r from-amber-50/90 via-surface to-surface dark:from-amber-500/10 dark:via-surface dark:to-surface px-5 py-4 shadow-card">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-3">
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-2xl bg-amber-100 text-amber-600 ring-1 ring-amber-200/90 dark:bg-amber-500/15 dark:text-amber-400 dark:ring-amber-500/25">
                        <x-icon name="alert-triangle" class="size-4.5" />
                    </span>
                    <div>
                        <p class="text-xs sm:text-sm font-bold text-ink">
                            {{ $isHqOrWarehouse ? 'Low Stock — Restock from Supplier' : 'Low Stock Quick Request' }}
                        </p>
                        <p class="text-[11px] text-muted">
                            {{ $isHqOrWarehouse ? 'Tap a low-stock item to raise a purchase order to a supplier immediately.' : 'Tap an item running low at your branch to request replenishment immediately.' }}
                        </p>
                    </div>
                </div>
                <div class="flex items-center gap-2 flex-wrap">
                    @foreach($lowStockSuggestions as $suggestion)
                        @php
                            $currentQty = (int) ($suggestion['current_stock'] ?? $suggestion['branch_stock'] ?? 0);
                            $quickHref = $isHqOrWarehouse
                                ? route('purchase-orders.create', array_filter([
                                    'unit_id' => $suggestion['unit_id'] ?? null,
                                    'qty' => max(1, 5 - $currentQty),
                                    'location_id' => $warehouseId,
                                ]))
                                : route('stock-transfers.requests.create', ['product' => $suggestion['product_id']]);
                            $qtyChipClass = $currentQty <= 0
                                ? 'bg-rose-50 text-rose-700 ring-1 ring-rose-200/80 dark:bg-rose-500/15 dark:text-rose-300 dark:ring-rose-500/30'
                                : 'bg-amber-100/90 text-amber-800 ring-1 ring-amber-200/80 dark:bg-amber-500/15 dark:text-amber-300 dark:ring-amber-500/30';
                        @endphp
                        <a href="{{ $quickHref }}"
                           class="btn-scale inline-flex items-center gap-2 rounded-full border border-line bg-surface px-3.5 py-1.5 text-xs font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 transition-colors">
                            <span>{{ $suggestion['product_name'] }}</span>
                            <span class="rounded-full px-2 py-0.5 text-[10px] font-bold tabular-nums {{ $qtyChipClass }}">
                                {{ number_format($currentQty) }} left
                            </span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    {{-- Unified Requests Directory --}}
    <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">

        {{-- Request Type Tabs --}}
        <div class="border-b border-line px-5 sm:px-6 pt-4 pb-3 flex items-center justify-between gap-3 flex-wrap bg-surface">
            <div class="flex items-center gap-2 flex-wrap" role="tablist" aria-label="Request Types">
                @foreach($typeTabs as $tab)
                    <a href="{{ $buildUrl(['type' => $tab['key']]) }}"
                       role="tab"
                       aria-selected="{{ $currentType === $tab['key'] ? 'true' : 'false' }}"
                       class="inline-flex items-center gap-2 rounded-2xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-all {{ $currentType === $tab['key'] ? 'bg-brand-500 text-on-brand shadow-xs' : 'bg-soft text-muted hover:text-ink' }}">
                        <x-icon :name="$tab['icon']" class="size-4" />
                        <span>{{ $tab['label'] }}</span>
                        <span class="rounded-full px-2 py-0.5 text-[10px] font-bold tabular-nums {{ $currentType === $tab['key'] ? 'bg-on-brand/20 text-on-brand' : 'bg-surface text-ink' }}">
                            {{ number_format($tab['count']) }}
                        </span>
                    </a>
                @endforeach
            </div>

            @if($currentType === 'product' && $canViewProduct)
                <a href="{{ route('products.requests.index') }}"
                   class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-500 hover:underline">
                    <span>Open Dedicated Product Log</span>
                    <x-icon name="arrow-up-right" class="size-3.5" />
                </a>
            @elseif($currentType === 'supplier' && auth()->user()?->can('viewAny', App\Models\PurchaseOrder::class))
                <a href="{{ route('purchase-invoices.index') }}"
                   class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-500 hover:underline">
                    <span>Open Purchase Invoices</span>
                    <x-icon name="arrow-up-right" class="size-3.5" />
                </a>
            @endif
        </div>

        {{-- Search, Branch Filter & Status Filter Pills --}}
        <div class="flex flex-col gap-3.5 border-b border-line px-5 sm:px-6 py-4 bg-canvas/30">
            <form method="GET" action="{{ route('requests.index') }}" class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                @if($currentType !== 'all')
                    <input type="hidden" name="type" value="{{ $currentType }}">
                @endif
                @if($currentStatus !== '')
                    <input type="hidden" name="status" value="{{ $currentStatus }}">
                @endif

                <div class="flex flex-1 flex-col gap-2.5 sm:flex-row sm:items-center">
                    <div class="relative flex-1 max-w-md">
                        <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 size-4 text-muted" />
                        <input type="search"
                               name="search"
                               value="{{ $search }}"
                               placeholder="Search by ref, product, supplier, branch, or requester..."
                               class="w-full rounded-2xl border border-line bg-surface pl-10 pr-4 py-2 text-xs sm:text-sm text-ink placeholder:text-muted focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20" />
                    </div>

                    @if($branches->isNotEmpty())
                        <select name="branch"
                                onchange="this.form.submit()"
                                class="rounded-2xl border border-line bg-surface px-3.5 py-2 text-xs sm:text-sm text-ink focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                            <option value="">All Branches &amp; Warehouses</option>
                            @foreach($branches as $loc)
                                <option value="{{ $loc->id }}" @selected($branchFilterId === (int) $loc->id)>{{ $loc->name }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button type="submit"
                            class="btn-scale inline-flex items-center gap-1.5 rounded-2xl bg-soft px-3.5 py-2 text-xs font-semibold text-ink hover:bg-brand-500 hover:text-on-brand transition-colors cursor-pointer">
                        <span>Apply</span>
                    </button>
                    @if($search !== '' || $branchFilterId !== null || $currentStatus !== '' || $currentType !== 'all')
                        <a href="{{ route('requests.index') }}"
                           class="inline-flex items-center gap-1 rounded-2xl border border-line bg-surface px-3 py-2 text-xs font-semibold text-muted hover:text-ink transition-colors">
                            <span>Reset</span>
                        </a>
                    @endif
                </div>
            </form>

            <div class="flex items-center gap-1.5 flex-wrap">
                @foreach($statusPills as $statusKey => $pill)
                    <a href="{{ $buildUrl(['status' => $statusKey]) }}"
                       class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold transition-all {{ $currentStatus === $statusKey ? 'bg-ink text-surface shadow-xs' : 'bg-surface border border-line text-muted hover:text-ink' }}">
                        <span>{{ $pill['label'] }}</span>
                        <span class="rounded-full px-1.5 py-0.2 text-[10px] tabular-nums {{ $currentStatus === $statusKey ? 'bg-surface/20 text-surface' : 'bg-soft ' . $pill['tone'] }}">
                            {{ number_format($pill['count']) }}
                        </span>
                    </a>
                @endforeach
            </div>
        </div>

        {{-- Mobile Cards (< md) --}}
        <div class="divide-y divide-line md:hidden">
            @forelse($requests as $entry)
                @php
                    $model = $entry['model'];
                    $typeBadgeClass = $typeToneMap[$entry['type']] ?? 'bg-soft text-ink ring-line';
                @endphp
                <div class="p-4 space-y-3 bg-surface">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold ring-1 {{ $typeBadgeClass }}">
                                    {{ $entry['type_label'] }}
                                </span>
                                <span class="font-mono text-xs font-semibold text-muted">{{ $entry['reference'] }}</span>
                            </div>
                            <a href="{{ $entry['show_url'] }}" class="mt-1.5 block text-sm font-bold text-ink hover:text-brand-500 break-words">
                                {{ $entry['title'] }}
                            </a>
                            <p class="text-xs text-muted mt-0.5 break-words">{{ $entry['subtitle'] }}</p>
                        </div>
                        <div class="flex flex-col items-end gap-1 shrink-0">
                            <x-status-badge :status="$entry['status_value']" :label="$entry['status_label']" />
                            @if(!empty($entry['secondary_badge_value']))
                                <x-status-badge :status="$entry['secondary_badge_value']" :label="$entry['secondary_badge_label']" />
                            @endif
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-2 rounded-2xl bg-canvas/60 px-3 py-2 text-[11px]">
                        <div>
                            <span class="text-muted block">Destination / Branch</span>
                            <span class="font-semibold text-ink">{{ $entry['branch_name'] }}</span>
                        </div>
                        <div>
                            <span class="text-muted block">Source / Supplier</span>
                            <span class="font-semibold text-ink">{{ $entry['source_name'] }}</span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between gap-2 pt-1 flex-wrap">
                        <span class="text-[11px] text-muted tabular-nums">{{ $entry['date_label'] }}</span>
                        <div class="flex items-center gap-2 flex-wrap">
                            @if($entry['type'] === 'stock' && !empty($entry['in_transit_url']))
                                <a href="{{ $entry['in_transit_url'] }}"
                                   class="inline-flex items-center gap-1 rounded-xl bg-brand-500 px-3 py-1.5 text-xs font-semibold text-on-brand">
                                    <x-icon name="truck" class="size-3.5" />
                                    <span>Receive</span>
                                </a>
                            @elseif($entry['type'] === 'product' && $model->isPending() && auth()->user()?->can('approve', $model))
                                <form method="POST" action="{{ route('products.requests.approve', $model) }}"
                                      onsubmit="return confirm('Approve this product request and add it to the catalog?');" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="inline-flex items-center gap-1 rounded-xl bg-success px-3 py-1.5 text-xs font-semibold text-on-brand cursor-pointer">
                                        <span>Approve</span>
                                    </button>
                                </form>
                                <button type="button"
                                        @click="openReject('{{ route('products.requests.reject', $model) }}', @js($entry['title']))"
                                        class="inline-flex items-center gap-1 rounded-xl border border-danger/30 bg-danger/10 px-3 py-1.5 text-xs font-semibold text-danger cursor-pointer">
                                    <span>Reject</span>
                                </button>
                            @elseif($entry['type'] === 'product' && $model->isInTransit() && auth()->user()?->can('receive', $model))
                                <form method="POST" action="{{ route('products.requests.receive', $model) }}"
                                      onsubmit="return confirm('Confirm receipt of this product at your branch?');" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="inline-flex items-center gap-1 rounded-xl bg-brand-500 px-3 py-1.5 text-xs font-semibold text-on-brand cursor-pointer">
                                        <span>Receive</span>
                                    </button>
                                </form>
                            @elseif($entry['type'] === 'supplier' && !empty($entry['metrics']['ready_to_receive']) && auth()->user()?->can('update', $model))
                                <form method="POST" action="{{ route('purchase-invoices.receive', $model) }}"
                                      onsubmit="return confirm('Mark this supplier order received and add stock?');" class="inline">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="inline-flex items-center gap-1 rounded-xl bg-brand-500 px-3 py-1.5 text-xs font-semibold text-on-brand cursor-pointer">
                                        <span>Mark Received</span>
                                    </button>
                                </form>
                            @endif

                            <a href="{{ $entry['show_url'] }}"
                               class="inline-flex items-center gap-1 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink hover:border-brand-500 hover:text-brand-500">
                                <span>View</span>
                            </a>
                        </div>
                    </div>
                </div>
            @empty
                <div class="py-12 px-6 text-center">
                    <div class="max-w-sm mx-auto flex flex-col items-center justify-center text-center">
                        <div class="flex size-14 items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-line mb-3.5">
                            <x-icon name="enquiries" class="size-7" />
                        </div>
                        <h3 class="text-base font-semibold text-ink">No matching inventory requests</h3>
                        <p class="text-xs text-muted mt-1 leading-relaxed">
                            Try clearing your search or filters, or create a new request above.
                        </p>
                    </div>
                </div>
            @endforelse
        </div>

        {{-- Desktop Table (>= md) --}}
        <div class="hidden md:block">
            <table class="data-table w-full text-left border-collapse" id="unified-requests-table">
                <thead>
                    <tr class="border-b border-line bg-canvas/40 text-xs font-semibold text-muted tracking-wider uppercase">
                        <th scope="col" class="py-3.5 px-4 text-start font-bold text-ink">Type &amp; Ref</th>
                        <th scope="col" class="py-3.5 px-4 text-start font-bold text-ink">Request Summary</th>
                        <th scope="col" class="py-3.5 px-4 text-start font-bold text-ink">Route &amp; Requester</th>
                        <th scope="col" class="py-3.5 px-4 text-start font-bold text-ink">Quantity / Value</th>
                        <th scope="col" class="py-3.5 px-4 text-start font-bold text-ink">Status</th>
                        <th scope="col" class="py-3.5 px-4 text-end font-bold text-ink">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-surface">
                    @forelse($requests as $entry)
                        @php
                            $model = $entry['model'];
                            $typeBadgeClass = $typeToneMap[$entry['type']] ?? 'bg-soft text-ink ring-line';
                        @endphp
                        <tr class="hover:bg-soft/40 transition-colors duration-150 align-top">
                            <td class="py-4 px-4 text-start">
                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold ring-1 {{ $typeBadgeClass }}">
                                    {{ $entry['type_label'] }}
                                </span>
                                <div class="mt-1.5 font-mono text-xs font-semibold text-muted">{{ $entry['reference'] }}</div>
                                <div class="text-[11px] text-muted mt-0.5 tabular-nums">{{ $entry['date_label'] }}</div>
                            </td>

                            <td class="py-4 px-4 text-start max-w-xs">
                                <a href="{{ $entry['show_url'] }}" class="text-sm font-semibold text-ink hover:text-brand-500 transition-colors break-words">
                                    {{ $entry['title'] }}
                                </a>
                                <div class="text-xs text-muted mt-0.5 break-words">
                                    {{ $entry['subtitle'] }}
                                </div>
                            </td>

                            <td class="py-4 px-4 text-start">
                                <div class="text-sm font-medium text-ink">{{ $entry['branch_name'] }}</div>
                                <div class="text-[11px] text-muted mt-0.5">From: {{ $entry['source_name'] }}</div>
                                <div class="text-[11px] text-muted">By: {{ $entry['requester_name'] }}</div>
                            </td>

                            <td class="py-4 px-4 text-start text-xs">
                                @if($entry['type'] === 'stock')
                                    <div class="font-semibold text-ink tabular-nums">
                                        Requested {{ number_format($entry['metrics']['requested']) }}
                                    </div>
                                    <div class="text-[11px] text-muted tabular-nums mt-0.5">
                                        Sent {{ number_format($entry['metrics']['dispatched']) }} · Received {{ number_format($entry['metrics']['received']) }}
                                    </div>
                                @elseif($entry['type'] === 'product')
                                    <div class="font-semibold text-ink tabular-nums">
                                        {{ number_format($entry['metrics']['quantity']) }} {{ $entry['metrics']['unit'] }}
                                    </div>
                                    @if(!empty($entry['metrics']['sku']))
                                        <div class="text-[11px] text-muted font-mono mt-0.5">{{ $entry['metrics']['sku'] }}</div>
                                    @endif
                                @else
                                    <div class="font-semibold text-ink tabular-nums">
                                        {{ number_format($entry['metrics']['quantity']) }} units ({{ number_format($entry['metrics']['items_count']) }} {{ Str::plural('item', $entry['metrics']['items_count']) }})
                                    </div>
                                    <div class="text-[11px] font-bold text-muted tabular-nums mt-0.5">
                                        ৳{{ number_format((float) $entry['metrics']['amount'], 2) }}
                                    </div>
                                @endif
                            </td>

                            <td class="py-4 px-4 text-start">
                                <div class="flex flex-col items-start gap-1">
                                    <x-status-badge :status="$entry['status_value']" :label="$entry['status_label']" />
                                    @if(!empty($entry['secondary_badge_value']))
                                        <x-status-badge :status="$entry['secondary_badge_value']" :label="$entry['secondary_badge_label']" />
                                    @endif
                                </div>
                            </td>

                            <td class="py-4 px-4 text-end">
                                <div class="inline-flex items-center justify-end gap-1.5 flex-wrap">
                                    @if($entry['type'] === 'stock')
                                        @if(!empty($entry['in_transit_url']))
                                            <a href="{{ $entry['in_transit_url'] }}"
                                               class="btn-scale inline-flex items-center gap-1 rounded-xl bg-brand-500 px-3 py-1.5 text-xs font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                                                <x-icon name="truck" class="size-3.5" />
                                                <span>Receive Delivery</span>
                                            </a>
                                        @endif
                                        <a href="{{ $entry['show_url'] }}"
                                           class="btn-scale inline-flex items-center gap-1 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors">
                                            <span>Review</span>
                                        </a>
                                    @elseif($entry['type'] === 'product')
                                        @if($model->isPending() && auth()->user()?->can('approve', $model))
                                            <form method="POST" action="{{ route('products.requests.approve', $model) }}"
                                                  onsubmit="return confirm('Approve this request and add the product to the catalog?');" class="inline">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit"
                                                        class="btn-scale inline-flex items-center gap-1 rounded-xl bg-success px-2.5 py-1.5 text-xs font-semibold text-on-brand shadow-sm hover:opacity-95 transition-opacity cursor-pointer">
                                                    <x-icon name="check" class="size-3.5" />
                                                    <span>Approve</span>
                                                </button>
                                            </form>
                                            <button type="button"
                                                    @click="openReject('{{ route('products.requests.reject', $model) }}', @js($entry['title']))"
                                                    class="btn-scale inline-flex items-center gap-1 rounded-xl border border-danger/30 bg-danger/10 px-2.5 py-1.5 text-xs font-semibold text-danger hover:bg-danger hover:text-on-brand transition-colors cursor-pointer">
                                                <x-svg.x class="size-3.5" />
                                                <span>Reject</span>
                                            </button>
                                        @endif
                                        @if($model->isInTransit() && auth()->user()?->can('receive', $model))
                                            <form method="POST" action="{{ route('products.requests.receive', $model) }}"
                                                  onsubmit="return confirm('Confirm receipt of this product at your branch?');" class="inline">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit"
                                                        class="btn-scale inline-flex items-center gap-1 rounded-xl bg-brand-500 px-3 py-1.5 text-xs font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                                                    <x-icon name="check" class="size-3.5" />
                                                    <span>Receive</span>
                                                </button>
                                            </form>
                                        @endif
                                        <a href="{{ $entry['show_url'] }}"
                                           class="btn-scale inline-flex items-center gap-1 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors">
                                            <span>View</span>
                                        </a>
                                    @else
                                        @if(!empty($entry['metrics']['ready_to_receive']) && auth()->user()?->can('update', $model))
                                            <form method="POST" action="{{ route('purchase-invoices.receive', $model) }}"
                                                  onsubmit="return confirm('Mark this supplier order received and add stock?');" class="inline">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit"
                                                        class="btn-scale inline-flex items-center gap-1 rounded-xl bg-brand-500 px-3 py-1.5 text-xs font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                                                    <x-icon name="check" class="size-3.5" />
                                                    <span>Mark Received</span>
                                                </button>
                                            </form>
                                        @endif
                                        <a href="{{ $entry['show_url'] }}"
                                           class="btn-scale inline-flex items-center gap-1 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors">
                                            <span>View</span>
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-12 px-6 text-center">
                                <div class="max-w-sm mx-auto flex flex-col items-center justify-center text-center">
                                    <div class="flex size-14 items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-line mb-3.5">
                                        <x-icon name="enquiries" class="size-7" />
                                    </div>
                                    <h3 class="text-base font-semibold text-ink">No matching inventory requests</h3>
                                    <p class="text-xs text-muted mt-1 leading-relaxed">
                                        Branch stock requests, new product requests, and supplier replenishment orders all appear here.
                                    </p>
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($requests->hasPages())
            <div class="px-5 sm:px-6 py-4 border-t border-line">
                <x-pagination :paginator="$requests" />
            </div>
        @endif
    </div>

    {{-- Inline Rejection Modal for Product Requests --}}
    <div x-show="rejectOpen"
         x-cloak
         x-transition.opacity
         class="fixed inset-0 z-50 flex items-center justify-center bg-overlay p-4"
         @keydown.escape.window="rejectOpen = false">
        <div @click.outside="rejectOpen = false"
             class="w-full max-w-md rounded-3xl border border-line bg-surface p-6 shadow-2xl space-y-4">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h3 class="text-lg font-bold text-ink">Reject Product Request</h3>
                    <p class="text-xs text-muted mt-0.5" x-text="rejectTitle"></p>
                </div>
                <button type="button" @click="rejectOpen = false" class="rounded-xl p-1.5 text-muted hover:bg-soft hover:text-ink cursor-pointer">
                    <x-svg.x class="size-4" />
                </button>
            </div>

            <form method="POST" :action="rejectAction" class="space-y-4">
                @csrf
                @method('PATCH')
                <div>
                    <label for="hub-reject-reason" class="block text-xs font-semibold text-ink mb-1.5">
                        Reason for rejection <span class="text-danger">*</span>
                    </label>
                    <textarea id="hub-reject-reason"
                              name="rejection_reason"
                              x-ref="rejectReasonInput"
                              x-model="rejectReason"
                              rows="3"
                              required
                              placeholder="Explain why this product request is declined (e.g. duplicate catalog item, discontinue model)..."
                              class="w-full rounded-2xl border border-line bg-canvas px-3.5 py-2.5 text-sm text-ink placeholder:text-muted focus:border-danger focus:outline-none focus:ring-2 focus:ring-danger/20"></textarea>
                </div>

                <div class="flex items-center justify-end gap-2">
                    <button type="button" @click="rejectOpen = false"
                            class="rounded-xl border border-line bg-surface px-4 py-2 text-xs font-semibold text-ink hover:bg-soft cursor-pointer">
                        Cancel
                    </button>
                    <button type="submit"
                            class="btn-scale rounded-xl bg-danger px-4 py-2 text-xs font-semibold text-on-brand shadow-sm hover:opacity-95 cursor-pointer">
                        Confirm Rejection
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
