@extends('layouts.app')

@section('title', 'POS Terminal — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'POS Terminal')

@php
    $posUser = auth()->user();
    $isPosAdmin = ! ($isRestrictedPosUser ?? (\App\Services\BranchScope::isRestricted($posUser)));
    $posDefaultLoc = (int) ($defaultLocationId ?? 0);
    $resolvedLocationName = $activeLocationName
        ?? $locations->firstWhere('id', $restoreLocationId ?: $posDefaultLoc)?->name
        ?? 'Assigned Outlet';
@endphp

@section('content')
<div x-data="posTerminal({
        locationId: @js($restoreLocationId ?: null),
        isRestricted: @js(!$isPosAdmin),
        activeLocationName: @js($resolvedLocationName),
        initialUnits: @js($initialUnits ?? []),
        customers: @js($customers->map(fn ($customer) => ['id' => (int) $customer->id, 'name' => $customer->name, 'mobile' => $customer->mobile])),
        customerName: @js(old('customer_name', '')),
        customerId: @js(old('customer_id', '')),
        customerPhone: @js(old('mobile_no', '')),
        rows: @js($cartRows),
        discountMode: @js($hasOldCartDiscount ? 'amount' : 'percent'),
        discountValue: @js($oldCartDiscount),
        note: @js(old('note', ''))
    })"
    @keydown.window="if ($event.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName) && !$event.ctrlKey && !$event.metaKey && !$event.altKey) { $event.preventDefault(); $refs.searchInput?.focus(); } else if ($event.altKey && $event.key.toLowerCase() === 'i') { $event.preventDefault(); $refs.imeiInput?.focus(); }"
    @barcode-scanned.window="handleHardwareScan($event.detail?.code)"
    class="space-y-4">

    {{-- Compact Executive Toolbar --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2.5 flex-wrap">
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-ink">POS Terminal</h1>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-success/10 px-2.5 py-0.5 text-[11px] font-semibold text-success ring-1 ring-success/20">
                <span class="size-1.5 rounded-full bg-success"></span>
                Quick Sale
            </span>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-2.5 py-0.5 text-[11px] font-semibold text-brand-500 ring-1 ring-brand-500/20">
                <x-icon name="store" class="size-3" />
                <span>Branch: <strong x-text="selectedLocationLabel"></strong></span>
            </span>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <a href="{{ route('collections.index') }}"
               class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                <x-icon name="enquiries" class="size-3.5" />
                <span>Sales Invoices</span>
            </a>
            <a href="{{ route('reports.sales') }}"
               class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                <x-icon name="trend-up" class="size-3.5" />
                <span>Sales Report</span>
            </a>
        </div>
    </div>

    @if (session('pos_invoice_id'))
        <div class="rounded-2xl border border-success/30 bg-success/10 px-4 py-3 shadow-2xs">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                <div class="flex items-center gap-2.5">
                    <div class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-success/15 text-success ring-1 ring-success/25">
                        <x-icon name="check" class="size-4" />
                    </div>
                    <div>
                        <p class="text-xs sm:text-sm font-bold text-ink">{{ session('success') }}</p>
                        <p class="text-[11px] text-muted">Stock deducted and invoice posted immediately.</p>
                    </div>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <a href="{{ route('sales-invoices.show', session('pos_invoice_id')) }}"
                       class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors">
                        <span>View Invoice</span>
                    </a>
                    <a href="{{ route('sales-invoices.print', session('pos_invoice_id')) }}" target="_blank"
                       class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-brand-500 hover:bg-brand-600 px-3 py-1.5 text-xs font-semibold text-on-brand transition-colors">
                        <span>Print Receipt</span>
                    </a>
                </div>
            </div>
        </div>
    @endif

    @if ($errors->any())
        <div class="rounded-2xl border border-danger/30 bg-danger/10 px-4 py-3 shadow-2xs">
            <div class="flex items-start gap-3">
                <div class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-danger/15 text-danger ring-1 ring-danger/25">
                    <x-icon name="alert-triangle" class="size-4" />
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-xs sm:text-sm font-bold text-danger">Please Enter Valid Data</p>
                    <ul class="mt-1 list-disc list-inside space-y-0.5 text-xs text-ink/90">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('pos.store') }}">
        @csrf

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            {{-- Left: Compact Branch Product Catalog + Scanner (7 cols) --}}
            <div class="lg:col-span-7 min-w-0">
                <div class="rounded-2xl border border-line bg-surface p-3.5 sm:p-4 shadow-card space-y-3">
                    {{-- Compact IMEI Scanner Strip --}}
                    <div class="rounded-xl border border-brand-500/20 bg-brand-500/[0.04] px-3 py-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                            <label for="pos_imei_scanner" class="inline-flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-ink">
                                <span class="inline-flex size-5 items-center justify-center rounded-md bg-brand-500/15 text-brand-500">
                                    <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M3 7V5a2 2 0 0 1 2-2h2" />
                                        <path d="M17 3h2a2 2 0 0 1 2 2v2" />
                                        <path d="M21 17v2a2 2 0 0 1-2 2h-2" />
                                        <path d="M7 21H5a2 2 0 0 1-2-2v-2" />
                                        <path d="M7 8v8" />
                                        <path d="M11 8v8" />
                                        <path d="M15 8v8" />
                                        <path d="M17 8v8" />
                                    </svg>
                                </span>
                                <span>IMEI Scanner</span>
                            </label>
                            <div class="flex items-center gap-2 text-[10px] text-muted">
                                <span class="inline-flex items-center gap-1 rounded-full bg-success/10 px-2 py-0.5 font-semibold text-success ring-1 ring-success/20">
                                    <span class="size-1.5 rounded-full bg-success"></span>
                                    USB / BT Ready
                                </span>
                                <span class="hidden sm:inline"><kbd class="rounded border border-line bg-surface px-1 py-0.5 font-bold text-ink">Alt+I</kbd></span>
                            </div>
                        </div>

                        <div class="flex gap-2">
                            <div class="relative flex-1">
                                <input id="pos_imei_scanner"
                                       x-ref="imeiInput"
                                       type="text"
                                       inputmode="numeric"
                                       autocomplete="off"
                                       x-model="imeiInput"
                                       @keydown.enter.prevent="scanImei()"
                                       placeholder="Scan or enter IMEI 1 / IMEI 2..."
                                       class="w-full rounded-xl border border-line bg-surface px-3 py-2 pr-8 text-xs sm:text-sm font-mono text-ink placeholder:font-sans placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                <button type="button"
                                        x-show="imeiInput.trim() !== ''"
                                        x-cloak
                                        @click="imeiInput = ''; imeiFeedback = null; $refs.imeiInput?.focus()"
                                        aria-label="Clear IMEI input"
                                        class="absolute right-2 top-1/2 -translate-y-1/2 rounded-lg p-1 text-muted hover:bg-soft hover:text-ink transition-colors cursor-pointer">
                                    <x-svg.x class="size-3.5" />
                                </button>
                            </div>
                            <button type="button"
                                    @click="scanImei()"
                                    :disabled="scanningImei || imeiInput.trim() === ''"
                                    class="btn-scale inline-flex items-center justify-center gap-1.5 rounded-xl bg-brand-500 hover:bg-brand-600 disabled:opacity-50 disabled:cursor-not-allowed px-3.5 py-2 text-xs font-semibold text-on-brand shadow-xs transition-colors cursor-pointer shrink-0">
                                <span x-text="scanningImei ? 'Scanning...' : 'Scan & Add'"></span>
                            </button>
                        </div>

                        <template x-if="imeiFeedback">
                            <p class="mt-1.5 text-[11px] font-medium flex items-center gap-1.5"
                               :class="{
                                   'text-success': imeiFeedback.type === 'success',
                                   'text-warning': imeiFeedback.type === 'warning',
                                   'text-danger': imeiFeedback.type === 'error'
                               }"
                               x-text="imeiFeedback.message"></p>
                        </template>
                    </div>

                    {{-- Search + Selling Branch Row --}}
                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end">
                        <div class="{{ $isPosAdmin ? 'sm:col-span-7' : 'sm:col-span-8' }}">
                            <label for="pos_product_search" class="flex items-center justify-between text-[11px] font-semibold uppercase tracking-wider text-muted mb-1">
                                <span>Search / Barcode</span>
                                <span class="text-[10px] font-medium normal-case hidden sm:inline">Press <kbd class="rounded border border-line bg-soft px-1 py-0.5 font-bold text-ink">/</kbd></span>
                            </label>
                            <div class="relative">
                                <input id="pos_product_search"
                                       x-ref="searchInput"
                                       type="text"
                                       x-model="searchQuery"
                                       @input.debounce.200ms="searchUnits()"
                                       @keydown.enter.prevent="searchUnits()"
                                       placeholder="Search product name or barcode..."
                                       class="w-full rounded-xl border border-line bg-canvas/40 px-3 py-2 pl-9 pr-8 text-xs sm:text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:bg-surface focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                <x-icon name="search" class="size-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted pointer-events-none" />
                                <button type="button"
                                        x-show="searchQuery.trim() !== ''"
                                        x-cloak
                                        @click="searchQuery = ''; searchUnits(); $refs.searchInput?.focus()"
                                        aria-label="Clear search"
                                        class="absolute right-2 top-1/2 -translate-y-1/2 rounded-lg p-1 text-muted hover:bg-soft hover:text-ink transition-colors cursor-pointer">
                                    <x-svg.x class="size-3.5" />
                                </button>
                            </div>
                        </div>

                        <div class="{{ $isPosAdmin ? 'sm:col-span-5' : 'sm:col-span-4' }}">
                            <label for="location_id" class="block text-[11px] font-semibold uppercase tracking-wider text-muted mb-1">
                                Selling Branch<span class="text-danger">*</span>
                            </label>
                            @if (!$isPosAdmin && $posDefaultLoc)
                                <div class="w-full rounded-xl border border-line bg-soft/60 px-3 py-2 text-xs sm:text-sm text-ink flex items-center gap-1.5">
                                    <x-icon name="store" class="size-3.5 text-brand-500 shrink-0" />
                                    <span class="font-semibold truncate">{{ $resolvedLocationName }}</span>
                                </div>
                                <input type="hidden" id="location_id" name="location_id" :value="locationId">
                            @else
                                <select id="location_id" name="location_id" required x-model="locationId" @change="searchUnits()"
                                        class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-xs sm:text-sm font-medium text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20 transition-all @error('location_id') border-danger @enderror">
                                    <option value="">Please Select</option>
                                    @foreach($locations as $location)
                                        <option value="{{ $location->id }}">{{ $location->name }}</option>
                                    @endforeach
                                </select>
                            @endif
                            @error('location_id')
                                <p class="mt-1 text-[11px] font-medium text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    {{-- Filter Pills Bar: Brand Chips + In-Stock Toggle --}}
                    <div class="flex flex-wrap items-center justify-between gap-2 pb-2.5 border-b border-line/70">
                        <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar max-w-full">
                            <button type="button"
                                    @click="selectedBrand = 'all'"
                                    class="shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-semibold transition-colors cursor-pointer"
                                    :class="selectedBrand === 'all' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'bg-soft/70 text-muted hover:text-ink'">
                                All Brands
                            </button>
                            <template x-for="brand in availableBrands" :key="brand">
                                <button type="button"
                                        @click="selectedBrand = (selectedBrand === brand ? 'all' : brand)"
                                        class="shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-semibold transition-colors cursor-pointer"
                                        :class="selectedBrand === brand ? 'bg-brand-500 text-on-brand shadow-2xs' : 'bg-soft/70 text-muted hover:text-ink'"
                                        x-text="brand"></button>
                            </template>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <button type="button"
                                    @click="inStockOnly = !inStockOnly"
                                    class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold transition-colors cursor-pointer"
                                    :class="inStockOnly ? 'border-success/40 bg-success/10 text-success' : 'border-line bg-surface text-muted hover:text-ink'">
                                <span class="size-1.5 rounded-full" :class="inStockOnly ? 'bg-success' : 'bg-muted/60'"></span>
                                <span>In Stock</span>
                            </button>
                            <span class="text-[11px] font-medium text-muted tabular-nums"
                                  x-text="filteredResults.length + ' ' + (filteredResults.length === 1 ? 'item' : 'items')"></span>
                        </div>
                    </div>

                    {{-- Compact Branch Product Grid --}}
                    <div>
                        <div x-show="loadingSearch && !loaded" x-cloak class="py-8 text-center rounded-xl border border-dashed border-line bg-canvas/20">
                            <p class="text-xs text-muted">Loading branch products...</p>
                        </div>

                        <div x-show="filteredResults.length > 0"
                             class="max-h-[68vh] overflow-y-auto rounded-2xl border border-line bg-canvas/35 p-2.5 sm:p-3 custom-scrollbar">
                            <div class="grid grid-cols-1 sm:grid-cols-2 2xl:grid-cols-3 gap-2.5">
                                <template x-for="unit in filteredResults" :key="unit.id">
                                    <div @click="unit.in_stock && addRow(unit)"
                                         class="group rounded-2xl border bg-surface p-3.5 shadow-2xs transition-all flex flex-col justify-between gap-3"
                                         :class="[
                                             !unit.in_stock
                                                 ? 'border-line opacity-55 cursor-not-allowed'
                                                 : (cartQty(unit.id) > 0
                                                     ? 'border-brand-500/50 ring-1 ring-brand-500/15 bg-brand-500/[0.02] hover:shadow-sm cursor-pointer'
                                                     : 'border-line hover:border-brand-500/40 hover:shadow-sm cursor-pointer')
                                         ]">
                                        <div class="min-w-0 space-y-1.5">
                                            <div class="flex items-start justify-between gap-2">
                                                <h4 class="text-sm font-bold text-ink leading-snug line-clamp-2" x-text="unit.display_name"></h4>
                                                <template x-if="unit.product_id || unit.sku || unit.barcode">
                                                    <span class="inline-flex shrink-0 items-center rounded-md bg-soft px-1.5 py-0.5 font-mono text-[10px] font-semibold text-muted border border-line/80"
                                                          x-text="unit.sku || unit.product_id || unit.barcode"></span>
                                                </template>
                                            </div>

                                            <p class="text-[11px] text-muted truncate"
                                               x-text="[unit.brand_name, unit.model, unit.storage, unit.color].filter(Boolean).join(' · ') || (unit.brand_name || 'General')"></p>

                                            <template x-if="unit.imeis && unit.imeis.length > 0">
                                                <div class="flex flex-wrap gap-1 pt-0.5">
                                                    <template x-for="(imei, iIdx) in unit.imeis.slice(0, 2)" :key="imei">
                                                        <span class="inline-flex items-center rounded-md border border-brand-500/20 bg-brand-500/5 px-1.5 py-0.5 text-[10px] font-mono font-semibold text-ink"
                                                              x-text="'IMEI: ' + imei"></span>
                                                    </template>
                                                    <span x-show="unit.imeis.length > 2"
                                                          class="inline-flex items-center rounded-md bg-soft px-1.5 py-0.5 text-[10px] font-semibold text-muted"
                                                          x-text="'+' + (unit.imeis.length - 2) + ' more'"></span>
                                                </div>
                                            </template>

                                            @if ($isPosAdmin)
                                                <p x-show="unit.branches && unit.branches.length" class="text-[10px] font-medium text-brand-500/90 truncate"
                                                   x-text="unit.branches ? unit.branches.map(b => b.name + ': ' + b.quantity).join(' · ') : ''"></p>
                                            @endif
                                        </div>

                                        <div class="pt-2.5 border-t border-line/60 flex items-center justify-between gap-2">
                                            <div class="min-w-0 space-y-1">
                                                <div class="text-sm font-extrabold text-brand-500 tabular-nums leading-none" x-text="formatMoney(unit.sale_price)"></div>
                                                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-bold ring-1 tabular-nums"
                                                      :class="!unit.in_stock
                                                          ? 'bg-danger/10 text-danger ring-danger/20'
                                                          : (unit.quantity <= 5 ? 'bg-warning/10 text-warning ring-warning/20' : 'bg-success/10 text-success ring-success/20')">
                                                    <span class="size-1.5 rounded-full"
                                                          :class="!unit.in_stock ? 'bg-danger' : (unit.quantity <= 5 ? 'bg-warning' : 'bg-success')"></span>
                                                    <span x-text="unit.in_stock ? (unit.quantity + ' ' + (unit.unit || 'Pcs')) : 'Out'"></span>
                                                </span>
                                            </div>

                                            <button type="button"
                                                    @click.stop="addRow(unit)"
                                                    :disabled="!unit.in_stock"
                                                    class="btn-scale inline-flex items-center gap-1 whitespace-nowrap shrink-0 rounded-xl px-3 py-1.5 text-xs font-semibold shadow-2xs transition-all cursor-pointer"
                                                    :class="unit.in_stock
                                                        ? (cartQty(unit.id) > 0
                                                            ? 'bg-success text-on-brand hover:bg-success/90'
                                                            : 'bg-brand-500 hover:bg-brand-600 text-on-brand')
                                                        : 'bg-soft text-muted cursor-not-allowed border border-line'">
                                                <x-icon name="plus" class="size-3.5 shrink-0" />
                                                <span x-text="!unit.in_stock ? 'Out' : (cartQty(unit.id) > 0 ? 'Add (' + cartQty(unit.id) + ')' : 'Add')"></span>
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <div x-show="loaded && filteredResults.length === 0" x-cloak
                             class="py-8 text-center rounded-xl border border-dashed border-line bg-canvas/20">
                            <div class="max-w-xs mx-auto flex flex-col items-center">
                                <div class="flex size-10 items-center justify-center rounded-xl bg-soft text-brand-500 ring-1 ring-line mb-2">
                                    <x-icon name="box" class="size-5" />
                                </div>
                                <p class="text-xs sm:text-sm font-bold text-ink">No products found</p>
                                <p class="text-[11px] text-muted mt-0.5">
                                    No products match your filters at <span class="font-semibold text-ink" x-text="selectedLocationLabel"></span>.
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Right: Unified Sticky Bill & Checkout Console (5 cols) --}}
            <div class="lg:col-span-5 lg:sticky lg:top-20 min-w-0">
                <div class="rounded-2xl border border-line bg-surface shadow-card overflow-hidden divide-y divide-line">

                    {{-- 1. Bill Header --}}
                    <div class="flex items-center justify-between gap-3 px-4 py-3 bg-soft/30">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                                <x-icon name="cart" class="size-4" />
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-sm font-bold text-ink leading-tight">Current Bill</h2>
                                <p class="text-[11px] text-muted tabular-nums"
                                   x-text="rows.length === 0 ? 'Tap a product or scan IMEI' : (rows.length + (rows.length === 1 ? ' item' : ' items') + ' · ' + totalUnits + ' pcs')"></p>
                            </div>
                        </div>

                        <button type="button"
                                x-show="rows.length > 0"
                                x-cloak
                                @click="clearCart()"
                                class="shrink-0 rounded-lg border border-danger/25 bg-danger/5 px-2.5 py-1 text-[11px] font-semibold text-danger hover:bg-danger hover:text-on-brand transition-colors cursor-pointer">
                            Clear
                        </button>
                    </div>

                    {{-- 2. Compact Customer & Optional Note Strip --}}
                    <div class="px-4 py-3 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <label for="customer_name" class="text-[11px] font-semibold uppercase tracking-wider text-muted">
                                Customer <span class="normal-case font-normal">(Optional — Walk-in)</span>
                            </label>
                            <button type="button"
                                    @click="showNote = !showNote"
                                    class="text-[11px] font-semibold text-brand-500 hover:underline cursor-pointer"
                                    x-text="showNote ? 'Hide Note' : '+ Note'"></button>
                        </div>

                        <div class="grid grid-cols-1 gap-2" :class="customerName.trim() !== '' && !matchedCustomer ? 'sm:grid-cols-2' : ''">
                            <div>
                                <input type="text" id="customer_name" name="customer_name" list="pos_customer_options" autocomplete="off"
                                       x-model="customerName" @input="syncCustomer()" @change="syncCustomer()"
                                       placeholder="Walk-in or search/type customer..."
                                       class="w-full rounded-xl border border-line bg-surface px-3 py-1.5 text-xs sm:text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20 transition-all @error('customer_name') border-danger @enderror">
                                <datalist id="pos_customer_options">
                                    @foreach($customers as $customer)
                                        <option value="{{ $customer->name }}"></option>
                                    @endforeach
                                </datalist>
                                <input type="hidden" name="customer_id" :value="customerId">
                                @error('customer_id')
                                    <p class="mt-1 text-[11px] font-medium text-danger">{{ $message }}</p>
                                @enderror
                                @error('customer_name')
                                    <p class="mt-1 text-[11px] font-medium text-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            <div x-show="customerName.trim() !== '' && !matchedCustomer" x-cloak>
                                <input type="text" id="mobile_no" name="mobile_no" x-model="customerPhone" autocomplete="off"
                                       :required="customerName.trim() !== '' && !matchedCustomer"
                                       placeholder="Mobile No* (01XXXXXXXXX)"
                                       aria-label="Mobile No"
                                       class="w-full rounded-xl border border-line bg-surface px-3 py-1.5 text-xs sm:text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20 transition-all @error('mobile_no') border-danger @enderror">
                                @error('mobile_no')
                                    <p class="mt-1 text-[11px] font-medium text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div x-show="showNote" x-cloak>
                            <textarea id="pos_note" name="note" rows="2" x-model="note"
                                      placeholder="Optional sale remark..."
                                      class="w-full rounded-xl border border-line bg-surface px-3 py-1.5 text-xs text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20"></textarea>
                        </div>
                    </div>

                    {{-- 3. Compact Scrollable Cart Items --}}
                    <div>
                        <div x-show="rows.length > 0" x-cloak class="max-h-[34vh] overflow-y-auto divide-y divide-line custom-scrollbar">
                            <template x-for="(row, index) in rows" :key="row.unit_id">
                                <div class="px-4 py-2.5 space-y-2 hover:bg-soft/25 transition-colors">
                                    <input type="hidden" :name="`items[${index}][unit_id]`" :value="row.unit_id">

                                    {{-- Item Header --}}
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="flex items-start gap-2 min-w-0 flex-1">
                                            <span class="mt-0.5 inline-flex size-4.5 shrink-0 items-center justify-center rounded bg-soft text-[10px] font-bold text-ink tabular-nums"
                                                  x-text="index + 1"></span>
                                            <div class="min-w-0 flex-1">
                                                <div class="flex items-center gap-1.5 flex-wrap">
                                                    <p class="text-xs sm:text-[13px] font-semibold text-ink leading-snug break-words" x-text="row.product_name"></p>
                                                    <span class="inline-flex items-center rounded bg-soft px-1.5 py-0.5 text-[10px] font-semibold text-muted tabular-nums"
                                                          x-text="'Avail: ' + row.stock"></span>
                                                </div>
                                                <template x-if="row.scanned_imeis && row.scanned_imeis.length > 0">
                                                    <div class="mt-1 flex flex-wrap gap-1">
                                                        <template x-for="(pu, puIdx) in row.scanned_imeis" :key="pu.id">
                                                            <span class="inline-flex items-center gap-1 rounded-md border border-brand-500/25 bg-brand-500/10 px-1.5 py-0.5 text-[10px] font-mono font-semibold text-brand-600 dark:text-brand-400">
                                                                <input type="hidden" :name="`items[${index}][product_unit_ids][]`" :value="pu.id">
                                                                <span x-text="'IMEI: ' + pu.label"></span>
                                                                <button type="button"
                                                                        @click="removeScannedImei(index, puIdx)"
                                                                        aria-label="Remove scanned IMEI"
                                                                        class="rounded p-0.5 hover:bg-danger/15 hover:text-danger transition-colors cursor-pointer">
                                                                    <x-svg.x class="size-2.5" />
                                                                </button>
                                                            </span>
                                                        </template>
                                                    </div>
                                                </template>
                                            </div>
                                        </div>

                                        <button type="button"
                                                @click="rows.splice(index, 1)"
                                                aria-label="Remove item"
                                                title="Remove item"
                                                class="shrink-0 rounded-lg p-1 text-muted hover:bg-danger/10 hover:text-danger transition-colors cursor-pointer">
                                            <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                    </div>

                                    {{-- Compact Controls Row: Qty, Rate, Disc, Line Total --}}
                                    <div class="grid grid-cols-12 gap-1.5 items-end">
                                        <div class="col-span-4">
                                            <label class="block text-[10px] font-semibold uppercase tracking-wider text-muted mb-0.5">Qty</label>
                                            <div class="flex items-center rounded-lg border border-line bg-surface overflow-hidden">
                                                <button type="button"
                                                        @click="decrementRow(index)"
                                                        :disabled="(row.quantity || 1) <= Math.max(1, (row.scanned_imeis || []).length)"
                                                        class="px-2 py-1 text-xs font-bold text-ink hover:bg-soft disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer">
                                                    −
                                                </button>
                                                <input type="number"
                                                       :min="Math.max(1, (row.scanned_imeis || []).length)"
                                                       step="1"
                                                       :max="row.stock"
                                                       :name="`items[${index}][quantity]`"
                                                       x-model.number="row.quantity"
                                                       class="w-full min-w-0 border-x border-line bg-transparent px-1 py-1 text-center text-xs font-bold text-ink tabular-nums focus:outline-hidden">
                                                <button type="button"
                                                        @click="incrementRow(index)"
                                                        :disabled="(row.quantity || 1) >= (row.stock || 1)"
                                                        class="px-2 py-1 text-xs font-bold text-ink hover:bg-soft disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer">
                                                    +
                                                </button>
                                            </div>
                                        </div>

                                        <div class="col-span-3">
                                            <label class="block text-[10px] font-semibold uppercase tracking-wider text-muted mb-0.5">Rate (৳)</label>
                                            <input type="number"
                                                   min="0"
                                                   step="0.01"
                                                   :name="`items[${index}][unit_price]`"
                                                   x-model.number="row.unit_price"
                                                   @if(!$isPosAdmin) readonly @endif
                                                   class="w-full min-w-0 rounded-lg border border-line {{ $isPosAdmin ? 'bg-surface' : 'bg-soft/60 cursor-not-allowed' }} px-2 py-1 text-xs font-semibold text-ink tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                        </div>

                                        <div class="col-span-2">
                                            <label class="block text-[10px] font-semibold uppercase tracking-wider text-muted mb-0.5">Disc</label>
                                            <input type="number"
                                                   min="0"
                                                   step="0.01"
                                                   :name="`items[${index}][discount]`"
                                                   x-model.number="row.discount"
                                                   class="w-full min-w-0 rounded-lg border border-line bg-surface px-1.5 py-1 text-xs font-semibold text-ink tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                        </div>

                                        <div class="col-span-3 text-right">
                                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-muted mb-0.5">Total</span>
                                            <span class="text-xs sm:text-sm font-extrabold text-brand-500 tabular-nums" x-text="formatMoney(lineTotal(row))"></span>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div x-show="rows.length === 0" x-cloak class="py-6 px-4 text-center bg-canvas/20">
                            <div class="flex flex-col items-center">
                                <div class="flex size-9 items-center justify-center rounded-xl bg-soft text-brand-500 ring-1 ring-line mb-2">
                                    <x-icon name="cart" class="size-4.5" />
                                </div>
                                <p class="text-xs font-bold text-ink">Cart is empty</p>
                                <p class="text-[11px] text-muted mt-0.5">Select any in-stock product or scan an IMEI to start billing.</p>
                            </div>
                        </div>

                        @if($errors->has('items') || $errors->has('items.*'))
                            <div class="px-4 py-2.5 border-t border-danger/20 bg-danger/5 space-y-0.5">
                                @error('items')
                                    <p class="text-xs font-medium text-danger">{{ $message }}</p>
                                @enderror
                                @foreach ($errors->get('items.*') as $messages)
                                    @foreach ($messages as $message)
                                        <p class="text-xs font-medium text-danger">{{ $message }}</p>
                                    @endforeach
                                @endforeach
                            </div>
                        @endif
                    </div>

                    {{-- 4. Summary Totals + Minimalist Discount + Complete Sale --}}
                    <div class="px-4 py-3.5 bg-canvas/30 space-y-3">
                        <dl class="space-y-2 text-xs sm:text-sm">
                            <div class="flex items-center justify-between">
                                <dt class="text-muted">Subtotal</dt>
                                <dd class="font-semibold text-ink tabular-nums" x-text="formatMoney(subtotal)"></dd>
                            </div>

                            {{-- Minimalist Cart Discount Control --}}
                            <div class="flex items-center justify-between gap-3">
                                <dt class="flex items-center gap-1.5 text-muted">
                                    <label for="discount_value" class="cursor-pointer">Discount</label>
                                    <button type="button"
                                            x-show="discountValue > 0"
                                            x-cloak
                                            @click="clearDiscount()"
                                            title="Clear discount"
                                            aria-label="Clear discount"
                                            class="inline-flex size-4 items-center justify-center rounded-full text-[11px] font-bold text-muted hover:bg-danger/10 hover:text-danger transition-colors cursor-pointer">
                                        &times;
                                    </button>
                                </dt>
                                <dd class="flex items-center">
                                    <div class="inline-flex items-center rounded-lg border border-line bg-surface overflow-hidden shadow-2xs focus-within:border-brand-500 focus-within:ring-2 focus-within:ring-brand-500/20 transition-all">
                                        <input type="number" id="discount_value" step="0.01" min="0"
                                               x-model.number="discountValue"
                                               aria-label="Cart Discount"
                                               placeholder="0"
                                               class="w-16 sm:w-20 bg-transparent px-2 py-1 text-xs font-semibold text-ink text-right tabular-nums focus:outline-hidden">
                                        <div class="flex items-center border-l border-line bg-soft/60 p-0.5">
                                            <button type="button" @click="discountMode = 'percent'"
                                                    class="rounded px-1.5 py-0.5 text-[10px] font-bold transition-colors cursor-pointer"
                                                    :class="discountMode === 'percent' ? 'bg-brand-500 text-on-brand' : 'text-muted hover:text-ink'">%</button>
                                            <button type="button" @click="discountMode = 'amount'"
                                                    class="rounded px-1.5 py-0.5 text-[10px] font-bold transition-colors cursor-pointer"
                                                    :class="discountMode === 'amount' ? 'bg-brand-500 text-on-brand' : 'text-muted hover:text-ink'">৳</button>
                                        </div>
                                    </div>
                                    <input type="hidden" name="cart_discount" :value="cartDiscount">
                                </dd>
                            </div>

                            <div class="flex items-center justify-between" x-show="totalDiscount > 0" x-cloak>
                                <dt class="text-muted">Total Savings</dt>
                                <dd class="font-semibold text-danger tabular-nums" x-text="'-' + formatMoney(totalDiscount)"></dd>
                            </div>

                            <div class="flex items-center justify-between pt-2.5 border-t border-line">
                                <dt class="text-sm font-bold text-ink">Grand Total</dt>
                                <dd class="text-2xl font-extrabold text-brand-500 tabular-nums" x-text="formatMoney(grandTotal)"></dd>
                            </div>
                        </dl>

                        {{-- Auto-settled full grand total --}}
                        <input type="hidden" name="paid_amount" :value="grandTotal">

                        <button type="submit" :disabled="rows.length === 0"
                                class="btn-scale w-full inline-flex items-center justify-center gap-2 rounded-xl bg-brand-500 hover:bg-brand-600 disabled:opacity-50 disabled:cursor-not-allowed px-5 py-3 text-sm font-semibold text-on-brand shadow-sm transition-colors cursor-pointer">
                            <x-icon name="check" class="size-4.5" />
                            <span>Complete Sale</span>
                            <span x-show="rows.length > 0" x-cloak class="font-bold tabular-nums" x-text="'· ' + formatMoney(grandTotal)"></span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </form>

    {{-- Compact Recent POS Sales Log --}}
    <div class="rounded-2xl border border-line bg-surface shadow-card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-line">
            <div>
                <h2 class="text-sm sm:text-base font-bold text-ink">Recent POS Sales</h2>
                <p class="text-[11px] text-muted">
                    {{ $isPosAdmin ? 'Latest quick-sale invoices across all branches & warehouses.' : 'Latest quick-sale invoices posted at ' . $resolvedLocationName . '.' }}
                </p>
            </div>
            <a href="{{ route('collections.index') }}"
               class="inline-flex items-center gap-1 rounded-full border border-line bg-surface px-3 py-1 text-xs font-semibold text-ink hover:bg-soft hover:text-brand-500 transition-colors">
                <span>View All</span>
                <x-icon name="arrow-up-right" class="size-3.5" />
            </a>
        </div>

        <div class="max-w-full overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-line bg-canvas/40 text-[11px] font-semibold uppercase tracking-wider text-muted">
                        <th class="py-2.5 px-4">Invoice #</th>
                        <th class="py-2.5 px-4">Branch</th>
                        <th class="py-2.5 px-4">Customer</th>
                        <th class="py-2.5 px-4 hidden md:table-cell">Items</th>
                        <th class="py-2.5 px-4">Sold</th>
                        <th class="py-2.5 px-4 text-right">Total</th>
                        <th class="py-2.5 px-4 text-center">Payment</th>
                        <th class="py-2.5 px-4 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse(($recentPosSales ?? collect()) as $sale)
                        @php
                            $saleItems = $sale->items;
                            $saleSummary = $saleItems->isEmpty()
                                ? '—'
                                : $saleItems->take(2)->map(fn ($it) => ($it->unit?->displayName() ?? 'Product') . ' (' . $it->quantity . 'x)')->implode(', ')
                                    . ($saleItems->count() > 2 ? ' +' . ($saleItems->count() - 2) . ' more' : '');
                        @endphp
                        <tr class="hover:bg-soft/35 transition-colors">
                            <td class="py-2.5 px-4 whitespace-nowrap">
                                <a href="{{ route('sales-invoices.show', $sale) }}" class="text-xs sm:text-sm font-bold text-brand-500 hover:underline tabular-nums">
                                    {{ $sale->invoice_no }}
                                </a>
                            </td>
                            <td class="py-2.5 px-4 text-xs font-semibold text-muted whitespace-nowrap">
                                {{ $sale->location?->name ?? '—' }}
                            </td>
                            <td class="py-2.5 px-4 text-xs sm:text-sm font-medium text-ink">
                                {{ $sale->customer?->name ?? 'Walk-in Customer' }}
                            </td>
                            <td class="py-2.5 px-4 hidden md:table-cell max-w-xs truncate text-xs text-ink/80">
                                {{ $saleSummary }}
                            </td>
                            <td class="py-2.5 px-4 whitespace-nowrap">
                                <span class="block text-xs font-semibold text-brand-500">{{ $sale->invoice_date?->diffForHumans() ?? 'Just now' }}</span>
                                <span class="block text-[10px] text-muted tabular-nums">{{ $sale->invoice_date?->format('d M Y, h:i A') ?? '—' }}</span>
                            </td>
                            <td class="py-2.5 px-4 text-right whitespace-nowrap text-xs sm:text-sm font-bold text-ink tabular-nums">
                                {{ \App\Helpers\Money::format($sale->grand_total) }}
                            </td>
                            <td class="py-2.5 px-4 text-center whitespace-nowrap">
                                <x-status-badge :status="$sale->payment_status->badge()" :label="$sale->payment_status->label()" />
                            </td>
                            <td class="py-2.5 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ route('sales-invoices.show', $sale) }}" class="rounded-lg border border-line bg-soft px-2 py-1 text-[11px] font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors">View</a>
                                    <a href="{{ route('sales-invoices.print', $sale) }}" target="_blank" class="rounded-lg border border-line bg-soft px-2 py-1 text-[11px] font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors">Print</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-6 text-center text-xs text-muted">
                                No POS sales recorded at this branch yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function posTerminal(state) {
    return {
        rows: Array.isArray(state.rows) ? state.rows.map(r => ({ ...r, scanned_imeis: Array.isArray(r.scanned_imeis) ? r.scanned_imeis : [] })) : [],
        searchQuery: '',
        imeiInput: '',
        scanningImei: false,
        imeiFeedback: null,
        selectedBrand: 'all',
        inStockOnly: false,
        results: Array.isArray(state.initialUnits) ? state.initialUnits : [],
        loaded: Array.isArray(state.initialUnits),
        loadingSearch: false,
        showNote: Boolean(state.note),
        note: state.note || '',
        isRestricted: Boolean(state.isRestricted),
        activeLocationName: state.activeLocationName || '',
        locationOptions: @js($locations->map(fn ($l) => ['id' => (string) $l->id, 'name' => $l->name])->values()),
        discountMode: state.discountMode === 'amount' ? 'amount' : 'percent',
        discountValue: parseFloat(state.discountValue) || 0,
        locationId: state.locationId || null,
        customerName: state.customerName || '',
        customerId: state.customerId ? String(state.customerId) : '',
        customerPhone: state.customerPhone || '',
        customerDirectory: (state.customers || []).map(c => ({ id: c.id, name: c.name, mobile: c.mobile })),

        async init() {
            if (!this.loaded || this.results.length === 0) {
                await this.searchUnits();
            }
        },

        get selectedLocationLabel() {
            if (this.isRestricted || !this.locationId) {
                return this.activeLocationName || 'Assigned Branch';
            }
            const found = this.locationOptions.find(l => l.id === String(this.locationId));
            return found ? found.name : (this.activeLocationName || 'All Branches');
        },

        get availableBrands() {
            const seen = new Set();
            for (const unit of this.results) {
                if (unit.brand_name) {
                    seen.add(unit.brand_name);
                }
            }
            return Array.from(seen).sort((a, b) => a.localeCompare(b));
        },

        get filteredResults() {
            return this.results.filter(unit => {
                if (this.selectedBrand !== 'all' && unit.brand_name !== this.selectedBrand) {
                    return false;
                }
                if (this.inStockOnly && !unit.in_stock) {
                    return false;
                }
                return true;
            });
        },

        get totalUnits() {
            return this.rows.reduce((sum, row) => sum + Math.max(0, parseInt(row.quantity, 10) || 0), 0);
        },

        cartQty(unitId) {
            const row = this.rows.find(r => r.unit_id === unitId);
            return row ? (parseInt(row.quantity, 10) || 0) : 0;
        },

        get matchedCustomer() {
            const key = String(this.customerName || '').trim().replace(/\s+/g, ' ').toLowerCase();
            if (key === '') {
                return null;
            }
            return this.customerDirectory.find(c => String(c.name || '').trim().replace(/\s+/g, ' ').toLowerCase() === key) || null;
        },

        syncCustomer() {
            const customer = this.matchedCustomer;
            if (customer) {
                this.customerId = String(customer.id);
                this.customerPhone = customer.mobile || '';
                return;
            }
            if (this.customerId !== '' || String(this.customerName || '').trim() === '') {
                this.customerPhone = '';
            }
            this.customerId = '';
        },

        formatMoney(value) {
            if (typeof window.formatBDT === 'function') {
                return window.formatBDT(value);
            }
            return '৳' + (parseFloat(value) || 0).toFixed(2);
        },

        initials(label) {
            const parts = String(label || '').trim().toUpperCase().split(/\s+/).filter(Boolean);
            if (parts.length === 0) {
                return '?';
            }
            return parts.slice(0, 2).map(part => part.charAt(0)).join('');
        },

        async searchUnits() {
            this.loadingSearch = true;
            try {
                const params = new URLSearchParams({ search: this.searchQuery.trim() });
                if (this.locationId) {
                    params.set('location_id', this.locationId);
                }

                const response = await fetch(@js(route('pos.search-units')) + '?' + params.toString(), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await response.json();
                this.results = data.units || [];

                // Sync stock metadata for cart rows when location changes.
                if (this.rows.length > 0 && this.searchQuery.trim() === '') {
                    const byId = new Map(this.results.map(u => [u.id, u]));
                    this.rows.forEach(row => {
                        const match = byId.get(row.unit_id);
                        if (match) {
                            row.stock = match.quantity || 0;
                            row.branches = match.sell_location
                                ? [{ name: match.sell_location, quantity: match.quantity || 0 }]
                                : (match.branches || []);
                        }
                    });
                }

                // A barcode scan resolves to a single product — add it right away.
                if (this.results.length === 1 && this.searchQuery.trim().length >= 8) {
                    this.addRow(this.results[0]);
                }
            } catch (error) {
                this.results = [];
            } finally {
                this.loaded = true;
                this.loadingSearch = false;
            }
        },

        async handleHardwareScan(code) {
            const raw = String(code || '').trim();
            if (!raw) return;

            const normalized = raw.replace(/[\s\-]+/g, '');
            if (/^\d{8,20}$/.test(normalized)) {
                const matched = await this.scanImei(normalized, true);
                if (matched) return;
            }

            this.searchQuery = raw;
            await this.searchUnits();
        },

        async scanImei(overrideCode = null, silentFallback = false) {
            const raw = String(overrideCode !== null ? overrideCode : this.imeiInput).trim();
            const normalized = raw.replace(/[\s\-]+/g, '');
            if (!normalized || this.scanningImei) {
                return false;
            }

            const alreadyInCart = this.rows.some(row =>
                (row.scanned_imeis || []).some(pu => pu.imei_1 === normalized || pu.imei_2 === normalized || pu.label === normalized)
            );
            if (alreadyInCart) {
                this.imeiFeedback = { type: 'warning', message: `IMEI ${normalized} is already in the cart.` };
                window.Alpine?.store('toast')?.show(`IMEI ${normalized} is already in the cart.`, 'warning');
                this.imeiInput = '';
                this.$refs.imeiInput?.focus();
                return true;
            }

            this.scanningImei = true;
            this.imeiFeedback = null;

            try {
                const params = new URLSearchParams({ imei: normalized });
                if (this.locationId) {
                    params.set('location_id', this.locationId);
                }

                const response = await fetch(@js(route('pos.lookup-imei')) + '?' + params.toString(), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await response.json().catch(() => ({}));

                if (!response.ok || !data.success || !data.unit || !data.product_unit) {
                    if (silentFallback && response.status === 404) {
                        return false;
                    }
                    const msg = data.message || `No available device found for IMEI ${normalized}.`;
                    this.imeiFeedback = { type: 'error', message: msg };
                    window.Alpine?.store('toast')?.show(msg, 'error');
                    return false;
                }

                this.addScannedDevice(data.unit, data.product_unit);
                this.imeiInput = '';
                this.imeiFeedback = { type: 'success', message: `Added ${data.unit.display_name} (IMEI: ${data.product_unit.label})` };
                window.Alpine?.store('toast')?.show(`Added ${data.unit.display_name} (${data.product_unit.label})`, 'success', 2500);
                this.$refs.imeiInput?.focus();
                return true;
            } catch (error) {
                const msg = 'Could not look up IMEI. Please check your connection and try again.';
                this.imeiFeedback = { type: 'error', message: msg };
                window.Alpine?.store('toast')?.show(msg, 'error');
                return false;
            } finally {
                this.scanningImei = false;
            }
        },

        addScannedDevice(unit, productUnit) {
            const existing = this.rows.find(row => row.unit_id === unit.id);
            if (existing) {
                if (!Array.isArray(existing.scanned_imeis)) {
                    existing.scanned_imeis = [];
                }
                if (existing.scanned_imeis.some(pu => pu.id === productUnit.id)) {
                    this.imeiFeedback = { type: 'warning', message: `IMEI ${productUnit.label} is already in the cart.` };
                    return;
                }
                existing.stock = unit.quantity || existing.stock || 1;
                existing.scanned_imeis.push(productUnit);
                existing.quantity = Math.min(
                    Math.max((parseInt(existing.quantity, 10) || 0) + 1, existing.scanned_imeis.length),
                    Math.max(existing.stock, existing.scanned_imeis.length)
                );
            } else {
                this.rows.push({
                    unit_id: unit.id,
                    product_name: unit.display_name,
                    quantity: 1,
                    unit_price: parseFloat(unit.sale_price) || 0,
                    discount: 0,
                    stock: unit.quantity || 1,
                    branches: unit.sell_location
                        ? [{ name: unit.sell_location, quantity: unit.quantity || 1 }]
                        : (unit.branches || []),
                    scanned_imeis: [productUnit]
                });
            }
        },

        removeScannedImei(rowIndex, imeiIndex) {
            const row = this.rows[rowIndex];
            if (!row || !Array.isArray(row.scanned_imeis)) return;
            row.scanned_imeis.splice(imeiIndex, 1);
            const nextQty = (parseInt(row.quantity, 10) || 1) - 1;
            if (nextQty <= 0 && row.scanned_imeis.length === 0) {
                this.rows.splice(rowIndex, 1);
            } else {
                row.quantity = Math.max(1, nextQty, row.scanned_imeis.length);
            }
        },

        addRow(unit) {
            if (!unit.in_stock) {
                return;
            }

            const existing = this.rows.find(row => row.unit_id === unit.id);
            if (existing) {
                existing.quantity = Math.min((existing.quantity || 0) + 1, unit.quantity || 1);
            } else {
                this.rows.push({
                    unit_id: unit.id,
                    product_name: unit.display_name,
                    quantity: 1,
                    unit_price: parseFloat(unit.sale_price) || 0,
                    discount: 0,
                    stock: unit.quantity || 0,
                    branches: unit.sell_location
                        ? [{ name: unit.sell_location, quantity: unit.quantity || 0 }]
                        : (unit.branches || []),
                    scanned_imeis: []
                });
            }

            if (this.searchQuery.trim() !== '') {
                this.searchQuery = '';
                this.searchUnits();
            }
        },

        incrementRow(index) {
            const row = this.rows[index];
            if (!row) return;
            const max = Math.max(1, parseInt(row.stock, 10) || 1);
            row.quantity = Math.min(max, (parseInt(row.quantity, 10) || 1) + 1);
        },

        decrementRow(index) {
            const row = this.rows[index];
            if (!row) return;
            const minQty = Math.max(1, (row.scanned_imeis || []).length);
            row.quantity = Math.max(minQty, (parseInt(row.quantity, 10) || 1) - 1);
        },

        clearCart() {
            this.rows = [];
        },

        lineTotal(row) {
            return Math.max(0, (row.quantity || 0) * (row.unit_price || 0) - (row.discount || 0));
        },

        clearDiscount() {
            this.discountValue = 0;
        },

        get cartDiscount() {
            const value = parseFloat(this.discountValue) || 0;
            const amount = this.discountMode === 'percent' ? this.subtotal * value / 100 : value;
            return Math.min(this.subtotal, Math.round(amount * 100) / 100);
        },

        get subtotal() {
            return this.rows.reduce((sum, row) => sum + this.lineTotal(row), 0);
        },

        get discountTotal() {
            return this.rows.reduce((sum, row) => sum + (parseFloat(row.discount) || 0), 0);
        },

        get totalDiscount() {
            return this.discountTotal + this.cartDiscount;
        },

        get grandTotal() {
            return Math.max(0, this.subtotal - this.cartDiscount);
        }
    };
}
</script>
@endsection
