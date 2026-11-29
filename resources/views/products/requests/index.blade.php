@extends('layouts.app')

@section('title', 'New Product Requests — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'New Product Requests')

@section('content')
@php
    $statusLink = static fn (string $status) => route('products.requests.index', array_filter([
        'status' => $status,
        'search' => $search !== '' ? $search : null,
        'branch' => $branchId,
    ], static fn (mixed $v): bool => $v !== null && $v !== ''));
    $isHqOrWarehouse = auth()->user() !== null && \App\Services\InventoryRequestService::isHqOrWarehouse(auth()->user());
    $warehouseId = auth()->user() !== null
        ? (\App\Services\BranchScope::locationId(auth()->user()) ?? \App\Models\Location::mainWarehouse()?->id)
        : null;
@endphp

<div x-data="{
        rejectOpen: false,
        rejectAction: '',
        rejectTitle: '',
        openReject(actionUrl, title) {
            this.rejectAction = actionUrl;
            this.rejectTitle = title;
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
                <a href="{{ route('requests.index') }}" class="hover:text-brand-500 transition-colors">Inventory Requests</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">New Product Requests</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">New Product Requests</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                    <span class="size-1.5 rounded-full bg-brand-500"></span>
                    {{ number_format($statusCounts['all']) }} {{ Str::plural('request', $statusCounts['all']) }}
                </span>
                @if($statusCounts['in_transit'] > 0)
                    <a href="{{ $statusLink('in_transit') }}"
                       class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 hover:bg-brand-500/20 transition-colors tabular-nums">
                        <x-icon name="truck" class="size-3.5" />
                        <span>{{ number_format($statusCounts['in_transit']) }} in transit</span>
                    </a>
                @endif
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">
                New catalog product requests submitted by branches. Approved products ship to the requesting branch until received.
            </p>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap shrink-0">
            <a href="{{ route('requests.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                <x-icon name="enquiries" class="size-4 text-muted" />
                <span>All Requests Hub</span>
            </a>
            @if($isHqOrWarehouse)
                @can('create', App\Models\PurchaseOrder::class)
                    <a href="{{ route('purchase-orders.create', array_filter(['location_id' => $warehouseId])) }}"
                       class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors">
                        <x-icon name="warehouse" class="size-4 text-brand-500" />
                        <span>Request Stock from Supplier</span>
                    </a>
                @endcan
                @can('create', App\Models\Product::class)
                    <a href="{{ route('products.create', ['supplier_request' => 1]) }}"
                       class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                        <x-icon name="plus" class="size-4" />
                        <span>New Product from Supplier</span>
                    </a>
                @elsecan('create', App\Models\ProductRequest::class)
                    <a href="{{ route('products.requests.create') }}"
                       class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                        <x-icon name="plus" class="size-4" />
                        <span>New Product Request</span>
                    </a>
                @endcan
            @else
                @can('createRequest', App\Models\StockTransfer::class)
                    <a href="{{ route('stock-transfers.requests.create') }}"
                       class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors">
                        <x-icon name="box" class="size-4 text-brand-500" />
                        <span>Request Stock</span>
                    </a>
                @endcan
                @can('create', App\Models\ProductRequest::class)
                    <a href="{{ route('products.requests.create') }}"
                       class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                        <x-icon name="plus" class="size-4" />
                        <span>New Product Request</span>
                    </a>
                @endcan
            @endif
        </div>
    </div>

    {{-- KPI Strip --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3.5 sm:gap-4">
        <a href="{{ $statusLink('pending') }}"
           class="rounded-3xl border {{ $currentStatus === 'pending' ? 'border-warning bg-warning/5' : 'border-line bg-surface hover:border-warning/40' }} p-4 shadow-card transition-all">
            <span class="text-xs font-semibold uppercase tracking-wider text-muted">Awaiting Approval</span>
            <p class="mt-2 text-2xl font-bold text-ink tabular-nums">{{ number_format($statusCounts['pending']) }}</p>
        </a>
        <a href="{{ $statusLink('in_transit') }}"
           class="rounded-3xl border {{ $currentStatus === 'in_transit' ? 'border-brand-500 bg-brand-500/5' : 'border-line bg-surface hover:border-brand-500/40' }} p-4 shadow-card transition-all">
            <span class="text-xs font-semibold uppercase tracking-wider text-muted">In Transit</span>
            <p class="mt-2 text-2xl font-bold text-ink tabular-nums">{{ number_format($statusCounts['in_transit']) }}</p>
        </a>
        <a href="{{ $statusLink('approved') }}"
           class="rounded-3xl border {{ $currentStatus === 'approved' ? 'border-success bg-success/5' : 'border-line bg-surface hover:border-success/40' }} p-4 shadow-card transition-all">
            <span class="text-xs font-semibold uppercase tracking-wider text-muted">Approved</span>
            <p class="mt-2 text-2xl font-bold text-ink tabular-nums">{{ number_format($statusCounts['approved']) }}</p>
        </a>
        <a href="{{ $statusLink('rejected') }}"
           class="rounded-3xl border {{ $currentStatus === 'rejected' ? 'border-danger bg-danger/5' : 'border-line bg-surface hover:border-danger/40' }} p-4 shadow-card transition-all">
            <span class="text-xs font-semibold uppercase tracking-wider text-muted">Rejected</span>
            <p class="mt-2 text-2xl font-bold text-ink tabular-nums">{{ number_format($statusCounts['rejected']) }}</p>
        </a>
    </div>

    {{-- Requests Directory Shell --}}
    <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">

        <div class="flex flex-col gap-4 border-b border-line px-5 sm:px-6 py-4 sm:py-5 bg-surface">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                <div>
                    <h2 class="text-base sm:text-lg font-bold text-ink">Request Log</h2>
                    <p class="text-xs text-muted mt-0.5">
                        Showing {{ number_format($requests->count()) }} of {{ number_format($requests->total()) }} {{ Str::plural('request', $requests->total()) }}
                    </p>
                </div>

                {{-- Status Filter Pills --}}
                <div class="flex items-center gap-1.5 flex-wrap">
                    @foreach ([
                        '' => ['label' => 'All', 'count' => $statusCounts['all'], 'tone' => 'text-ink'],
                        'pending' => ['label' => 'Awaiting Approval', 'count' => $statusCounts['pending'], 'tone' => 'text-warning'],
                        'in_transit' => ['label' => 'In Transit', 'count' => $statusCounts['in_transit'], 'tone' => 'text-brand-500'],
                        'approved' => ['label' => 'Approved', 'count' => $statusCounts['approved'], 'tone' => 'text-success'],
                        'rejected' => ['label' => 'Rejected', 'count' => $statusCounts['rejected'], 'tone' => 'text-danger'],
                    ] as $value => $pill)
                        <a href="{{ $statusLink($value) }}"
                           class="inline-flex items-center gap-1.5 rounded-full px-3 py-1.5 text-xs font-semibold transition-all {{ $currentStatus === $value ? 'bg-brand-500 text-on-brand shadow-xs' : 'bg-soft text-muted hover:text-ink' }}">
                            <span>{{ $pill['label'] }}</span>
                            <span class="rounded-full px-1.5 py-0.2 text-[10px] tabular-nums {{ $currentStatus === $value ? 'bg-on-brand/20 text-on-brand' : 'bg-surface ' . $pill['tone'] }}">
                                {{ number_format($pill['count']) }}
                            </span>
                        </a>
                    @endforeach
                </div>
            </div>

            <form method="GET" action="{{ route('products.requests.index') }}" class="flex flex-col gap-2.5 sm:flex-row sm:items-center sm:justify-between">
                @if($currentStatus !== '')
                    <input type="hidden" name="status" value="{{ $currentStatus }}">
                @endif

                <div class="flex flex-1 flex-col gap-2.5 sm:flex-row sm:items-center">
                    <div class="relative flex-1 max-w-md">
                        <x-icon name="search" class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 size-4 text-muted" />
                        <input type="search"
                               name="search"
                               value="{{ $search }}"
                               placeholder="Search product, model, brand, category, or branch..."
                               class="w-full rounded-2xl border border-line bg-canvas pl-10 pr-4 py-2 text-xs sm:text-sm text-ink placeholder:text-muted focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20" />
                    </div>

                    @if($branches->isNotEmpty())
                        <select name="branch"
                                onchange="this.form.submit()"
                                class="rounded-2xl border border-line bg-canvas px-3.5 py-2 text-xs sm:text-sm text-ink focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                            <option value="">All Branches</option>
                            @foreach($branches as $loc)
                                <option value="{{ $loc->id }}" @selected($branchId === (int) $loc->id)>{{ $loc->name }}</option>
                            @endforeach
                        </select>
                    @endif
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button type="submit"
                            class="btn-scale rounded-2xl bg-soft px-3.5 py-2 text-xs font-semibold text-ink hover:bg-brand-500 hover:text-on-brand transition-colors cursor-pointer">
                        Filter
                    </button>
                    @if($search !== '' || $branchId !== null || $currentStatus !== '')
                        <a href="{{ route('products.requests.index') }}"
                           class="rounded-2xl border border-line bg-surface px-3 py-2 text-xs font-semibold text-muted hover:text-ink transition-colors">
                            Reset
                        </a>
                    @endif
                </div>
            </form>
        </div>

        <div class="table-wrap max-w-full overflow-x-auto">
            <table class="data-table w-full text-left border-collapse" id="product-requests-table">
                <thead>
                    <tr class="border-b border-line bg-canvas/40 text-xs font-semibold text-muted tracking-wider uppercase">
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink">Product</th>
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink">Qty</th>
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink">Branch</th>
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink">Requested By</th>
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink">Date</th>
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink">Status</th>
                        <th scope="col" class="py-3.5 px-5 text-end font-bold text-ink">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-surface">
                    @forelse($requests as $productRequest)
                        <tr class="hover:bg-soft/40 transition-colors duration-150">
                            <td class="py-4 px-5 text-start">
                                <a href="{{ route('products.requests.show', $productRequest) }}" class="text-sm font-semibold text-ink hover:text-brand-500 transition-colors">
                                    {{ $productRequest->displayName() }}
                                </a>
                                <div class="text-[11px] text-muted mt-0.5">
                                    {{ $productRequest->brand?->name ?? 'Unbranded' }} · {{ $productRequest->category?->name ?? 'Uncategorized' }}
                                </div>
                            </td>
                            <td class="py-4 px-5 text-start whitespace-nowrap text-xs font-semibold text-ink tabular-nums">
                                {{ number_format((int) $productRequest->quantity) }} {{ $productRequest->unit ?? 'pcs' }}
                            </td>
                            <td class="py-4 px-5 text-start whitespace-nowrap text-sm text-ink">
                                {{ $productRequest->location?->name ?? '—' }}
                            </td>
                            <td class="py-4 px-5 text-start whitespace-nowrap text-sm text-ink">
                                {{ $productRequest->requester?->name ?? '—' }}
                            </td>
                            <td class="py-4 px-5 text-start whitespace-nowrap text-sm text-muted tabular-nums">
                                {{ $productRequest->created_at->format('d M Y, h:i A') }}
                            </td>
                            <td class="py-4 px-5 text-start whitespace-nowrap">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <x-status-badge :status="$productRequest->status" />
                                    @if($productRequest->delivery_status)
                                        <x-status-badge :status="$productRequest->delivery_status" />
                                    @endif
                                </div>
                                @if($productRequest->status->value === 'approved' && $productRequest->createdProduct)
                                    <div class="text-[11px] text-muted mt-1 font-mono">{{ $productRequest->createdProduct->product_id }}</div>
                                @endif
                            </td>
                            <td class="py-4 px-5 text-end whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-2">
                                    @if($productRequest->isPending() && auth()->user()?->can('approve', $productRequest))
                                        <form method="POST" action="{{ route('products.requests.approve', $productRequest) }}"
                                              onsubmit="return confirm('Approve this request and add the product to the catalog?');" class="inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                    class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-success px-3 py-1.5 text-xs font-semibold text-on-brand shadow-sm hover:opacity-95 transition-opacity cursor-pointer">
                                                <x-icon name="check" class="size-3.5" />
                                                <span>Approve</span>
                                            </button>
                                        </form>
                                        <button type="button"
                                                @click="openReject('{{ route('products.requests.reject', $productRequest) }}', @js($productRequest->displayName()))"
                                                class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-danger/30 bg-danger/10 px-3 py-1.5 text-xs font-semibold text-danger hover:bg-danger hover:text-on-brand transition-colors cursor-pointer">
                                            <x-svg.x class="size-3.5" />
                                            <span>Reject</span>
                                        </button>
                                    @endif
                                    @if($productRequest->isInTransit() && auth()->user()?->can('receive', $productRequest))
                                        <form method="POST" action="{{ route('products.requests.receive', $productRequest) }}"
                                              onsubmit="return confirm('Confirm receipt of this product at your branch?');" class="inline">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                    class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-brand-500 px-3 py-1.5 text-xs font-semibold text-on-brand shadow-sm hover:opacity-95 transition-opacity cursor-pointer">
                                                <x-icon name="check" class="size-3.5" />
                                                <span>Receive</span>
                                            </button>
                                        </form>
                                    @endif
                                    <a href="{{ route('products.requests.show', $productRequest) }}"
                                       class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors">
                                        <span>View</span>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="py-12 px-6 text-center">
                                <div class="max-w-sm mx-auto flex flex-col items-center justify-center text-center">
                                    <div class="flex size-14 items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-line mb-3.5">
                                        <x-icon name="smartphone" class="size-7" />
                                    </div>
                                    <h3 class="text-base font-semibold text-ink">No product requests</h3>
                                    <p class="text-xs text-muted mt-1 leading-relaxed">
                                        Products your branch asks for will be listed here with their approval status.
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

    {{-- Inline Rejection Modal --}}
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
                    <label for="pr-reject-reason" class="block text-xs font-semibold text-ink mb-1.5">
                        Reason for rejection <span class="text-danger">*</span>
                    </label>
                    <textarea id="pr-reject-reason"
                              name="rejection_reason"
                              x-ref="rejectReasonInput"
                              rows="3"
                              required
                              placeholder="Explain why this product request is declined..."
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
