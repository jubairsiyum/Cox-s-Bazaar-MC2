@extends('layouts.app')

@section('title', 'Product Request — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Product Requests')

@section('content')
@php
    $canApprove = auth()->user()?->can('approve', $productRequest) && $productRequest->isPending();
    $canReject = auth()->user()?->can('reject', $productRequest) && $productRequest->isPending();
    $canReceive = $productRequest->isApproved() && $productRequest->isInTransit() && auth()->user()?->can('receive', $productRequest);
    $createdProduct = $productRequest->createdProduct;
@endphp

<div class="space-y-6">

    {{-- Executive Header & Action Bar --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <nav class="flex items-center gap-1.5 text-xs text-muted mb-2" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <span class="text-muted">Master Data</span>
                <span class="text-muted/60">/</span>
                <a href="{{ route('products.requests.index') }}" class="hover:text-brand-500 transition-colors">Product Requests</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">{{ $productRequest->displayName() }}</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">{{ $productRequest->displayName() }}</h1>
                <x-status-badge :status="$productRequest->status" />
                @if($productRequest->delivery_status)
                    <x-status-badge :status="$productRequest->delivery_status" />
                @endif
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">
                Requested {{ $productRequest->created_at->format('d M Y, h:i A') }} by {{ $productRequest->requester?->name ?? 'a branch user' }} from {{ $productRequest->location?->name ?? 'an unassigned branch' }}
            </p>
        </div>

        <div class="flex items-center gap-2 flex-wrap shrink-0">
            @if($canApprove)
                <form method="POST" action="{{ route('products.requests.approve', $productRequest) }}"
                      onsubmit="return confirm('Approve this request and add the product to the catalog?');">
                    @csrf
                    @method('PATCH')
                    <button type="submit"
                            class="btn-scale inline-flex items-center gap-1.5 rounded-2xl bg-success px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:opacity-95 transition-opacity cursor-pointer">
                        <x-icon name="check" class="size-4" />
                        <span>Approve &amp; Add Product</span>
                    </button>
                </form>
            @endif

            @if($canReject)
                <a href="#reject-decision"
                   class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-danger/30 bg-danger/10 px-4 py-2.5 text-xs sm:text-sm font-semibold text-danger hover:bg-danger hover:text-on-brand transition-colors">
                    <x-svg.x class="size-4" />
                    <span>Reject</span>
                </a>
            @endif

            @if($canReceive)
                <form method="POST" action="{{ route('products.requests.receive', $productRequest) }}"
                      onsubmit="return confirm('Confirm receipt of this product at your branch?');">
                    @csrf
                    @method('PATCH')
                    <button type="submit"
                            class="btn-scale inline-flex items-center gap-1.5 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                        <x-icon name="check" class="size-4" />
                        <span>Receive Product</span>
                    </button>
                </form>
            @endif

            <a href="{{ route('products.requests.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                <x-svg.arrow-left class="size-4 text-muted" />
                <span>Back to Requests</span>
            </a>
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-3 items-start">

        {{-- Requested product details --}}
        <div class="xl:col-span-2 space-y-6">
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                <div class="flex items-center gap-3.5 border-b border-line px-6 py-5 bg-canvas/30">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                        <x-icon name="smartphone" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-ink">Requested Product Details</h2>
                        <p class="text-xs text-muted mt-0.5">Submitted product specifications. Approval adds the product to the catalog.</p>
                    </div>
                </div>

                <dl class="p-6 grid gap-5 sm:grid-cols-2 text-sm">
                    <div class="sm:col-span-2 flex items-start gap-4">
                        @if($productRequest->photo)
                            <x-thumbnail :src="\Illuminate\Support\Facades\Storage::disk('public')->url($productRequest->photo)" :alt="$productRequest->name . ' photo'" :label="$productRequest->name" size="size-14 rounded-xl" />
                        @elseif($productRequest->brand)
                            <x-brand-logo :name="$productRequest->brand->name" size="default" />
                        @endif
                        <div class="min-w-0">
                            <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Product Name</dt>
                            <dd class="mt-1 font-semibold text-ink">{{ $productRequest->name }}</dd>
                        </div>
                    </div>

                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Brand</dt>
                        <dd class="mt-1 font-semibold text-ink">{{ $productRequest->brand?->name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Category</dt>
                        <dd class="mt-1 font-semibold text-ink">{{ $productRequest->category?->name ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Model</dt>
                        <dd class="mt-1 font-semibold text-ink">{{ $productRequest->model ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Barcode / IMEI</dt>
                        <dd class="mt-1 font-mono font-semibold text-ink">{{ $productRequest->barcode ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Storage</dt>
                        <dd class="mt-1 font-semibold text-ink">{{ $productRequest->storage ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Color</dt>
                        <dd class="mt-1 font-semibold text-ink">{{ $productRequest->color ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Purchase Price</dt>
                        <dd class="mt-1 font-semibold text-ink tabular-nums">{{ $productRequest->purchase_price !== null ? \App\Helpers\Money::format($productRequest->purchase_price) : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Sale Price</dt>
                        <dd class="mt-1 font-semibold text-ink tabular-nums">{{ $productRequest->sale_price !== null ? \App\Helpers\Money::format($productRequest->sale_price) : '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Requested Quantity</dt>
                        <dd class="mt-1 font-semibold text-ink tabular-nums">{{ number_format($productRequest->quantity) }} {{ $productRequest->unit }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Status on Creation</dt>
                        <dd class="mt-1 font-semibold text-ink">{{ ucfirst($productRequest->product_status) }}</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Note</dt>
                        <dd class="mt-1 text-ink whitespace-pre-line">{{ $productRequest->note ?: '—' }}</dd>
                    </div>
                </dl>
            </div>

            {{-- Super Admin: Branch Stock Verification --}}
            @if($branchStockVerification !== null)
                <section x-data="{ stockQuery: '' }" class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 border-b border-line px-6 py-5 bg-canvas/30">
                        <div class="flex items-center gap-3.5">
                            <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                                <x-icon name="warehouse" class="size-5" />
                            </div>
                            <div>
                                <h2 class="text-base font-bold text-ink">
                                    Branch Stock Verification
                                    @if($productRequest->location)
                                        <span class="text-brand-500">· {{ $productRequest->location->name }}</span>
                                    @endif
                                </h2>
                                <p class="text-xs text-muted mt-0.5">Verify this branch's current stock and any similar catalog items before approving or rejecting.</p>
                            </div>
                        </div>

                        @if($productRequest->location)
                            <a href="{{ route('branches.show', $productRequest->location) }}"
                               class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3.5 py-2 text-xs font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors shrink-0 self-start sm:self-auto">
                                <span>Open Branch Profile</span>
                                <x-icon name="arrow-up-right" class="size-3.5" />
                            </a>
                        @endif
                    </div>

                    <div class="p-6 space-y-5">
                        {{-- Branch Stock Summary Strip --}}
                        <div class="grid grid-cols-3 gap-3">
                            <div class="rounded-2xl border border-line bg-canvas/40 p-3.5">
                                <span class="block text-[10px] font-semibold uppercase tracking-wider text-muted">SKUs in Stock</span>
                                <span class="mt-1 block text-lg font-extrabold text-ink tabular-nums">{{ number_format($branchStockVerification['skus_in_stock']) }}</span>
                            </div>
                            <div class="rounded-2xl border border-line bg-canvas/40 p-3.5">
                                <span class="block text-[10px] font-semibold uppercase tracking-wider text-muted">Total Branch Units</span>
                                <span class="mt-1 block text-lg font-extrabold text-brand-500 tabular-nums">{{ number_format($branchStockVerification['total_units']) }}</span>
                            </div>
                            <div class="rounded-2xl border border-line bg-canvas/40 p-3.5">
                                <span class="block text-[10px] font-semibold uppercase tracking-wider text-muted">Low Stock Items</span>
                                <span class="mt-1 block text-lg font-extrabold tabular-nums {{ $branchStockVerification['low_stock_count'] > 0 ? 'text-warning' : 'text-success' }}">
                                    {{ number_format($branchStockVerification['low_stock_count']) }}
                                </span>
                            </div>
                        </div>

                        {{-- Approved Product Live Stock --}}
                        @if($branchStockVerification['created_product_stock'] !== null)
                            @php $createdStock = $branchStockVerification['created_product_stock']; @endphp
                            <div class="rounded-2xl border border-success/30 bg-success/5 p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-wider text-success">Created Product Live Stock</p>
                                    <p class="text-xs text-muted mt-0.5">{{ $createdProduct?->displayName() }}</p>
                                </div>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="inline-flex items-center rounded-full bg-surface px-3 py-1 text-xs font-bold text-ink border border-line tabular-nums">
                                        {{ $productRequest->location?->name ?? 'Branch' }}: {{ number_format($createdStock['branch_stock']) }} {{ $createdStock['unit'] }}
                                    </span>
                                    <span class="inline-flex items-center rounded-full bg-surface px-3 py-1 text-xs font-bold tabular-nums border border-line {{ $createdStock['warehouse_stock'] <= $branchStockVerification['threshold'] ? 'text-warning' : 'text-brand-500' }}">
                                        Warehouse: {{ number_format($createdStock['warehouse_stock']) }} {{ $createdStock['unit'] }}
                                    </span>
                                    @if($createdStock['warehouse_stock'] <= $branchStockVerification['threshold'])
                                        @can('create', \App\Models\PurchaseOrder::class)
                                            <a href="{{ route('purchase-orders.create', ['unit_id' => $createdStock['unit_id'], 'qty' => max(1, (int) $productRequest->quantity ?: 5), 'location_id' => $branchStockVerification['warehouse_id']]) }}"
                                               class="btn-scale inline-flex items-center gap-1 rounded-xl border border-amber-300/90 bg-amber-50 px-3 py-1 text-xs font-semibold text-amber-800 hover:bg-amber-600 hover:text-white dark:border-amber-500/35 dark:bg-amber-500/15 dark:text-amber-300 dark:hover:bg-amber-500 dark:hover:text-slate-950 transition-colors">
                                                <x-icon name="cart" class="size-3.5" />
                                                <span>Restock from Supplier</span>
                                            </a>
                                        @endcan
                                    @endif
                                </div>
                            </div>
                        @endif

                        {{-- Matching / Similar Products Already in Catalog --}}
                        @if($branchStockVerification['matching_catalog']->isNotEmpty())
                            <div class="rounded-2xl border border-warning/30 bg-warning/5 p-4 space-y-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <h3 class="text-xs font-bold uppercase tracking-wider text-warning">Similar Products Already in Catalog</h3>
                                    <span class="text-[11px] text-muted">Compare existing branch &amp; warehouse stock</span>
                                </div>
                                <div class="divide-y divide-line rounded-xl border border-line bg-surface overflow-hidden">
                                    @foreach($branchStockVerification['matching_catalog'] as $match)
                                        <div class="px-4 py-2.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                            <div class="min-w-0">
                                                <p class="text-xs font-bold text-ink truncate">{{ $match['display_name'] }}</p>
                                                <p class="text-[11px] text-muted">
                                                    <span class="font-mono">{{ $match['product_code'] }}</span>
                                                    @if($match['brand_name']) · {{ $match['brand_name'] }} @endif
                                                </p>
                                            </div>
                                            <div class="flex items-center gap-2 flex-wrap shrink-0">
                                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold tabular-nums {{ $match['branch_stock'] <= $branchStockVerification['threshold'] ? 'bg-warning/10 text-warning ring-1 ring-warning/20' : 'bg-soft text-ink border border-line' }}">
                                                    At {{ $productRequest->location?->name ?? 'Branch' }}: {{ number_format($match['branch_stock']) }} {{ $match['unit'] }}
                                                </span>
                                                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold tabular-nums {{ $match['warehouse_stock'] <= $branchStockVerification['threshold'] ? 'bg-danger/10 text-danger ring-1 ring-danger/20' : 'bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20' }}">
                                                    Warehouse: {{ number_format($match['warehouse_stock']) }} {{ $match['unit'] }}
                                                </span>
                                                @if($match['unit_id'] && $match['warehouse_stock'] <= $branchStockVerification['threshold'])
                                                    @can('create', \App\Models\PurchaseOrder::class)
                                                        <a href="{{ route('purchase-orders.create', ['unit_id' => $match['unit_id'], 'qty' => max(1, (int) $productRequest->quantity ?: 5), 'location_id' => $branchStockVerification['warehouse_id']]) }}"
                                                           class="btn-scale inline-flex items-center gap-1 rounded-lg border border-warning/40 bg-warning/10 px-2.5 py-0.5 text-[11px] font-semibold text-warning hover:bg-warning hover:text-on-brand transition-colors">
                                                            <x-icon name="cart" class="size-3" />
                                                            <span>Restock</span>
                                                        </a>
                                                    @endcan
                                                @endif
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif

                        {{-- Requesting Branch Current Stock Snapshot --}}
                        <div class="space-y-3">
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-ink">
                                    Current Stock at {{ $productRequest->location?->name ?? 'Requesting Branch' }}
                                </h3>
                                @if($branchStockVerification['branch_items']->isNotEmpty())
                                    <input type="text"
                                           x-model="stockQuery"
                                           placeholder="Filter branch stock..."
                                           class="w-full sm:w-56 rounded-xl border border-line bg-canvas/50 px-3 py-1.5 text-xs text-ink placeholder:text-muted focus:border-brand-500 focus:bg-surface focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                @endif
                            </div>

                            @if($branchStockVerification['branch_items']->isNotEmpty())
                                <div class="rounded-2xl border border-line overflow-hidden">
                                    <div class="overflow-x-auto">
                                        <table class="data-table w-full text-left border-collapse">
                                            <thead>
                                                <tr class="border-b border-line bg-canvas/40 text-[11px] font-bold uppercase tracking-wider text-muted">
                                                    <th class="py-2.5 px-4">Product</th>
                                                    <th class="py-2.5 px-4 text-end">Branch Stock</th>
                                                    <th class="py-2.5 px-4 text-end">Warehouse</th>
                                                    <th class="py-2.5 px-4 text-end">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-line bg-surface text-xs">
                                                @foreach($branchStockVerification['branch_items'] as $branchItem)
                                                    @php
                                                        $searchKey = strtolower($branchItem['product_name'] . ' ' . $branchItem['product_code'] . ' ' . ($branchItem['brand_name'] ?? '') . ' ' . ($branchItem['category_name'] ?? ''));
                                                        $isLow = $branchItem['branch_stock'] <= $branchStockVerification['threshold'];
                                                        $isWarehouseLow = $branchItem['warehouse_stock'] <= $branchStockVerification['threshold'];
                                                    @endphp
                                                    <tr x-show="stockQuery.trim() === '' || @js($searchKey).includes(stockQuery.trim().toLowerCase())"
                                                        class="hover:bg-soft/40 transition-colors">
                                                        <td class="py-2.5 px-4">
                                                            <div class="flex items-center gap-2 flex-wrap">
                                                                <span class="font-semibold text-ink">{{ $branchItem['product_name'] }}</span>
                                                                @if($branchItem['is_same_brand'] || $branchItem['is_same_category'])
                                                                    <span class="rounded-md bg-brand-500/10 px-1.5 py-0.5 text-[10px] font-semibold text-brand-500">Related</span>
                                                                @endif
                                                            </div>
                                                            <div class="text-[11px] text-muted mt-0.5">
                                                                <span class="font-mono">{{ $branchItem['product_code'] }}</span>
                                                                @if($branchItem['brand_name']) · {{ $branchItem['brand_name'] }} @endif
                                                                @if($branchItem['category_name']) · {{ $branchItem['category_name'] }} @endif
                                                            </div>
                                                        </td>
                                                        <td class="py-2.5 px-4 text-end whitespace-nowrap">
                                                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold tabular-nums {{ $branchItem['branch_stock'] <= 0 ? 'bg-danger/10 text-danger ring-1 ring-danger/20' : ($isLow ? 'bg-warning/10 text-warning ring-1 ring-warning/20' : 'bg-success/10 text-success ring-1 ring-success/20') }}">
                                                                {{ number_format($branchItem['branch_stock']) }} {{ $branchItem['unit'] }}
                                                            </span>
                                                        </td>
                                                        <td class="py-2.5 px-4 text-end whitespace-nowrap tabular-nums">
                                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $isWarehouseLow ? 'bg-danger/10 text-danger' : 'text-muted' }}">
                                                                {{ number_format($branchItem['warehouse_stock']) }} {{ $branchItem['unit'] }}
                                                            </span>
                                                        </td>
                                                        <td class="py-2.5 px-4 text-end whitespace-nowrap">
                                                            @if($isWarehouseLow || $isLow)
                                                                @can('create', \App\Models\PurchaseOrder::class)
                                                                    <a href="{{ route('purchase-orders.create', ['unit_id' => $branchItem['unit_id'], 'qty' => max(5, $branchStockVerification['threshold'] - $branchItem['warehouse_stock'] + 5), 'location_id' => $branchStockVerification['warehouse_id']]) }}"
                                                                       class="btn-scale inline-flex items-center gap-1 rounded-lg border border-warning/40 bg-warning/10 px-2.5 py-1 text-[11px] font-semibold text-warning hover:bg-warning hover:text-on-brand transition-colors">
                                                                        <x-icon name="cart" class="size-3" />
                                                                        <span>Restock</span>
                                                                    </a>
                                                                @endcan
                                                            @else
                                                                <span class="text-[11px] text-muted">—</span>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @else
                                <div class="rounded-2xl border border-dashed border-line bg-canvas/30 p-5 text-center text-xs text-muted">
                                    This branch currently has no recorded stock items in its ledger.
                                </div>
                            @endif
                        </div>
                    </div>
                </section>
            @endif

            {{-- Super Admin decision: approve, or reject with a reason --}}
            @if($canReject)
                <div id="reject-decision" class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden scroll-mt-6">
                    <div class="flex items-center gap-3.5 border-b border-line px-6 py-5 bg-canvas/30">
                        <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-danger/10 text-danger ring-1 ring-danger/20">
                            <x-svg.x class="size-5" />
                        </div>
                        <div>
                            <h2 class="text-base font-bold text-ink">Reject This Request</h2>
                            <p class="text-xs text-muted mt-0.5">Rejecting adds nothing to the catalog. The reason is shown to the requesting branch.</p>
                        </div>
                    </div>

                    <form method="POST" action="{{ route('products.requests.reject', $productRequest) }}" class="p-6 space-y-4">
                        @csrf
                        @method('PATCH')
                        <div>
                            <label for="rejection-reason" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-ink">
                                Reason<span class="text-danger ml-0.5">*</span>
                            </label>
                            <textarea id="rejection-reason" name="reason" rows="3" required maxlength="500"
                                      placeholder="e.g. Duplicate of an existing model, wrong category, unverified barcode"
                                      class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all resize-y @error('reason') border-danger @enderror">{{ old('reason') }}</textarea>
                            @error('reason')
                                <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="flex justify-end">
                            <button type="submit"
                                    class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-danger px-5 py-2.5 text-sm font-semibold text-on-brand shadow-sm hover:opacity-95 transition-opacity cursor-pointer">
                                <x-svg.x class="size-4" />
                                <span>Reject Request</span>
                            </button>
                        </div>
                    </form>
                </div>
            @endif
        </div>

        {{-- Request status & audit trail --}}
        <div class="space-y-5 xl:sticky xl:top-6">
            <div class="rounded-3xl border border-line bg-surface p-6 shadow-card space-y-4">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Request Status</span>
                    <x-status-badge :status="$productRequest->status" />
                </div>

                <dl class="space-y-3 text-sm">
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Branch</dt>
                        <dd class="font-semibold text-ink text-right">{{ $productRequest->location?->name ?? '—' }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Requested by</dt>
                        <dd class="font-semibold text-ink text-right">{{ $productRequest->requester?->name ?? '—' }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Submitted</dt>
                        <dd class="font-semibold text-ink text-right tabular-nums">{{ $productRequest->created_at->format('d M Y, h:i A') }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Decided by</dt>
                        <dd class="font-semibold text-ink text-right">{{ $productRequest->reviewer?->name ?? '—' }}</dd>
                    </div>
                    <div class="flex items-start justify-between gap-3">
                        <dt class="text-muted">Decided at</dt>
                        <dd class="font-semibold text-ink text-right tabular-nums">{{ $productRequest->reviewed_at?->format('d M Y, h:i A') ?? '—' }}</dd>
                    </div>
                    @if($productRequest->isApproved())
                        <div class="flex items-start justify-between gap-3">
                            <dt class="text-muted">Delivery</dt>
                            <dd class="font-semibold text-ink text-right">
                                <x-status-badge :status="$productRequest->delivery_status" />
                            </dd>
                        </div>
                        @if($productRequest->isDelivered())
                            <div class="flex items-start justify-between gap-3">
                                <dt class="text-muted">Received by</dt>
                                <dd class="font-semibold text-ink text-right">{{ $productRequest->receivedBy?->name ?? '—' }}</dd>
                            </div>
                            <div class="flex items-start justify-between gap-3">
                                <dt class="text-muted">Received at</dt>
                                <dd class="font-semibold text-ink text-right tabular-nums">{{ $productRequest->delivered_at?->format('d M Y, h:i A') ?? '—' }}</dd>
                            </div>
                        @endif
                    @endif
                </dl>

                @if($productRequest->status->value === 'rejected' && filled($productRequest->rejection_reason))
                    <div class="rounded-2xl border border-danger/30 bg-danger/10 p-4 text-xs text-danger">
                        <p class="font-bold uppercase tracking-wider">Rejection reason</p>
                        <p class="mt-1 text-ink">{{ $productRequest->rejection_reason }}</p>
                    </div>
                @endif

                @if($productRequest->status->value === 'approved' && $createdProduct)
                    <div class="rounded-2xl border border-success/30 bg-success/10 p-4 text-xs">
                        <p class="font-bold uppercase tracking-wider text-success">Added to catalog</p>
                        <p class="mt-1 text-ink">
                            <span class="font-semibold">{{ $createdProduct->displayName() }}</span>
                            <span class="font-mono text-muted">· {{ $createdProduct->product_id }}</span>
                        </p>
                        @can('update', $createdProduct)
                            <a href="{{ route('products.edit', $createdProduct) }}" class="mt-2 inline-flex items-center gap-1 font-semibold text-brand-500 hover:underline">
                                <span>Open product</span>
                                <x-icon name="arrow-up-right" class="size-3.5" />
                            </a>
                        @endcan
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
