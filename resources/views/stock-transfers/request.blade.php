@extends('layouts.app')

@section('title', 'Request Stock — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Stock Transfers')

@section('content')
@php
    $pendingBySource = $pendingRequestsBySource ?? [];
    $sourcePayload = $sources->map(fn ($source) => [
        'id' => (int) $source->id,
        'name' => (string) $source->name,
        'code' => (string) ($source->code ?? ''),
        'type' => $source->type?->value ?? 'branch',
        'type_label' => $source->type?->label() ?? 'Location',
        'pending_request' => $pendingBySource[(int) $source->id] ?? null,
    ])->values();
@endphp

<div class="space-y-6">

    {{-- Top Breadcrumb & Executive Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <nav class="flex items-center gap-1.5 text-xs text-muted mb-2" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <a href="{{ route('products.index') }}" class="hover:text-brand-500 transition-colors">Products</a>
                <span class="text-muted/60">/</span>
                <a href="{{ route('stock-transfers.index') }}" class="hover:text-brand-500 transition-colors">Stock Transfers</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Request Stock</span>
            </nav>

            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Request Stock</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="store" class="size-3.5" />
                    <span>{{ $branchName }}</span>
                </span>
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">
                Pick a source branch or warehouse, adjust quantities, and send your request. Stock moves once the source approves it.
            </p>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap shrink-0">
            <a href="{{ route('products.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                <x-icon name="smartphone" class="size-4 text-muted" />
                <span>Products</span>
            </a>
            <a href="{{ route('stock-transfers.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                <x-svg.arrow-left class="size-4 text-muted" />
                <span>Back to Transfers</span>
            </a>
        </div>
    </div>

    <form method="POST"
          action="{{ route('stock-transfers.requests.store') }}"
          x-data="stockRequestForm({
              items: @js($items),
              sources: @js($sourcePayload),
              fromLocationId: @js($selectedFromLocationId),
              lowStockSuggestions: @js($lowStockSuggestions->values()),
              lowStockThreshold: {{ $lowStockThreshold }},
              searchUrl: @js(route('stock-transfers.requests.search-units'))
          })"
          class="space-y-6">
        @csrf

        {{-- Validation Summary --}}
        @if ($errors->any())
            <div class="rounded-2xl border border-danger/30 bg-danger/10 p-4 flex items-start gap-3">
                <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-danger/15 text-danger">
                    <x-icon name="alert-triangle" class="size-4" />
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-danger">Please Enter Valid Data</p>
                    <ul class="mt-1 list-disc list-inside space-y-0.5 text-xs text-ink/90">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        @endif

        <div class="grid gap-6 xl:grid-cols-3 items-start">

            {{-- Left 2 Columns: Source Selector, Products, Notes --}}
            <div class="xl:col-span-2 space-y-6">

                {{-- Card 1: Products & Quantities --}}
                <div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card space-y-5">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-line">
                        <div class="flex items-center gap-3">
                            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                                <x-icon name="box" class="size-5" />
                            </div>
                            <div>
                                <h2 class="text-base font-bold text-ink">Requested Products &amp; Quantities</h2>
                                <p class="text-xs text-muted mt-0.5">Review your branch stock, set quantities, or add more products below.</p>
                            </div>
                        </div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-soft px-3 py-1 text-xs font-semibold text-ink border border-line tabular-nums self-start sm:self-auto">
                            <span x-text="items.length"></span>
                            <span x-text="items.length === 1 ? 'product' : 'products'"></span>
                            <span class="text-muted">·</span>
                            <span x-text="`${totalUnits} ${totalUnits === 1 ? 'unit' : 'units'}`"></span>
                        </span>
                    </div>

                    {{-- Selected Items List --}}
                    <div class="space-y-3">
                        <template x-for="(item, index) in items" :key="`${item.unit_id}-${index}`">
                            <div class="rounded-2xl border border-line bg-canvas/40 p-4 transition-all hover:border-brand-500/35">
                                <input type="hidden" :name="`items[${index}][unit_id]`" :value="item.unit_id">

                                <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                                    {{-- Product Identity + Stock Context --}}
                                    <div class="flex items-start gap-3.5 min-w-0 flex-1">
                                        <template x-if="item.photo_url">
                                            <img :src="item.photo_url" :alt="item.product_name"
                                                 class="size-12 rounded-xl object-contain bg-surface border border-line p-0.5 shrink-0">
                                        </template>
                                        <template x-if="!item.photo_url">
                                            <div class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-surface text-brand-500 border border-line shadow-2xs">
                                                <x-icon name="smartphone" class="size-5" />
                                            </div>
                                        </template>

                                        <div class="min-w-0 flex-1 space-y-1.5">
                                            <div class="flex items-center gap-2 flex-wrap">
                                                <h3 class="text-sm font-bold text-ink leading-snug" x-text="item.product_name"></h3>
                                                <span x-show="item.product_code"
                                                      class="rounded-md bg-surface px-1.5 py-0.5 font-mono text-[10px] font-semibold text-muted border border-line"
                                                      x-text="item.product_code"></span>
                                            </div>

                                            <p class="text-[11px] text-muted" x-show="item.brand_name || item.category_name || item.model">
                                                <span x-text="[item.brand_name, item.category_name, item.model].filter(Boolean).join(' · ')"></span>
                                            </p>

                                            {{-- Live Stock Context Badges --}}
                                            <div class="flex items-center gap-2 flex-wrap pt-0.5">
                                                <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-semibold tabular-nums"
                                                      :class="branchBadgeClass(item.branch_stock)">
                                                    <span>At {{ $branchName }}:</span>
                                                    <strong x-text="`${item.branch_stock ?? 0} ${item.unit || 'Pcs'}`"></strong>
                                                </span>

                                                <template x-if="fromLocationId">
                                                    <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-semibold tabular-nums"
                                                          :class="sourceStockFor(item) >= (parseInt(item.quantity, 10) || 0)
                                                              ? 'bg-success/10 text-success ring-1 ring-success/20'
                                                              : (sourceStockFor(item) > 0
                                                                  ? 'bg-warning/10 text-warning ring-1 ring-warning/20'
                                                                  : 'bg-soft text-muted border border-line')">
                                                        <span x-text="`At ${selectedSourceName}:`"></span>
                                                        <strong x-text="`${sourceStockFor(item)} ${item.unit || 'Pcs'}`"></strong>
                                                    </span>
                                                </template>

                                                <template x-if="!fromLocationId && item.best_source">
                                                    <button type="button"
                                                            @click="selectSource(item.best_source.location_id)"
                                                            class="inline-flex items-center gap-1 rounded-full bg-brand-500/10 px-2.5 py-0.5 text-[11px] font-semibold text-brand-500 ring-1 ring-brand-500/20 hover:bg-brand-500 hover:text-on-brand transition-colors cursor-pointer">
                                                        <span x-text="`Available at ${item.best_source.location_name}: ${item.best_source.quantity}`"></span>
                                                    </button>
                                                </template>
                                            </div>
                                        </div>
                                    </div>

                                    {{-- Quantity Stepper + Quick Increments + Remove --}}
                                    <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0 pt-2 lg:pt-0 border-t lg:border-t-0 border-line/60">
                                        <div class="space-y-1.5">
                                            <div class="flex items-center gap-1.5">
                                                <button type="button"
                                                        @click="stepQty(index, -1)"
                                                        class="btn-scale flex size-9 items-center justify-center rounded-xl border border-line bg-surface text-sm font-bold text-ink hover:bg-soft transition-colors cursor-pointer"
                                                        aria-label="Decrease quantity">
                                                    −
                                                </button>
                                                <input type="number"
                                                       min="1"
                                                       step="1"
                                                       :name="`items[${index}][quantity]`"
                                                       x-model.number="item.quantity"
                                                       aria-label="Quantity"
                                                       class="w-20 rounded-xl border border-line bg-surface px-2.5 py-2 text-center text-sm font-bold text-ink tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                                <button type="button"
                                                        @click="stepQty(index, 1)"
                                                        class="btn-scale flex size-9 items-center justify-center rounded-xl border border-line bg-surface text-sm font-bold text-ink hover:bg-soft transition-colors cursor-pointer"
                                                        aria-label="Increase quantity">
                                                    +
                                                </button>
                                                <span class="ml-1 text-xs font-semibold text-muted" x-text="item.unit || 'Pcs'"></span>
                                            </div>

                                            <div class="flex items-center gap-1 justify-end">
                                                @foreach([5, 10, 20] as $preset)
                                                    <button type="button"
                                                            @click="item.quantity = {{ $preset }}"
                                                            :class="Number(item.quantity) === {{ $preset }} ? 'bg-brand-500 text-on-brand border-brand-500' : 'bg-surface text-muted border-line hover:text-ink'"
                                                            class="rounded-lg border px-2 py-0.5 text-[10px] font-semibold tabular-nums transition-colors cursor-pointer">
                                                        {{ $preset }}
                                                    </button>
                                                @endforeach
                                            </div>
                                        </div>

                                        <button type="button"
                                                @click="removeItem(index)"
                                                class="inline-flex size-9 items-center justify-center rounded-xl border border-line bg-surface text-danger hover:border-danger/40 hover:bg-danger/10 transition-colors cursor-pointer"
                                                title="Remove product">
                                            <x-svg.trash-bin class="size-4" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </template>

                        {{-- Empty State --}}
                        <div x-show="items.length === 0" x-cloak
                             class="rounded-2xl border border-dashed border-line bg-canvas/30 py-10 px-6 text-center">
                            <div class="mx-auto flex size-12 items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-line mb-3">
                                <x-icon name="box" class="size-6" />
                            </div>
                            <p class="text-sm font-semibold text-ink">No products added yet</p>
                            <p class="text-xs text-muted mt-1">Search the catalog below or click a low-stock suggestion to add products to your request.</p>
                        </div>
                    </div>

                    {{-- Add More Products Search --}}
                    <div class="pt-2 border-t border-line/70 space-y-3">
                        <div class="relative" @click.outside="searchResults = []">
                            <label for="stock-request-search" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                                Add Products to Request
                            </label>
                            <div class="relative flex items-center">
                                <span class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-muted">
                                    <x-icon name="search" class="size-4" />
                                </span>
                                <input id="stock-request-search"
                                       type="text"
                                       x-model="searchQuery"
                                       @input.debounce.300ms="searchProducts()"
                                       @keydown.escape="searchResults = []"
                                       placeholder="Search by product name, PRD code, model, or barcode..."
                                       class="w-full rounded-2xl border border-line bg-canvas/50 pl-11 pr-10 py-3 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:bg-surface focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                                <span x-show="searching" x-cloak class="absolute inset-y-0 right-0 pr-3.5 flex items-center">
                                    <span class="size-4 rounded-full border-2 border-brand-500 border-t-transparent animate-spin"></span>
                                </span>
                            </div>

                            <div x-show="searchResults.length > 0" x-cloak
                                 class="absolute z-30 mt-2 w-full rounded-2xl border border-line bg-surface shadow-card max-h-72 overflow-auto p-1.5">
                                <template x-for="product in searchResults" :key="product.unit_id">
                                    <button type="button"
                                            @click="addProduct(product)"
                                            class="w-full flex items-center justify-between gap-3 rounded-xl px-3.5 py-2.5 text-left hover:bg-soft transition-colors cursor-pointer">
                                        <div class="min-w-0">
                                            <span class="block text-sm font-semibold text-ink truncate" x-text="product.product_name"></span>
                                            <span class="block text-[11px] text-muted truncate">
                                                <span class="font-mono" x-text="product.product_code"></span>
                                                <span x-show="product.brand_name" x-text="' · ' + product.brand_name"></span>
                                                <span x-text="' · Unit: ' + product.unit"></span>
                                            </span>
                                        </div>
                                        <div class="flex items-center gap-2 shrink-0">
                                            <span class="inline-flex items-center rounded-full bg-soft px-2.5 py-0.5 text-[11px] font-semibold tabular-nums text-muted ring-1 ring-line"
                                                  x-text="`Branch: ${product.branch_stock}`"></span>
                                            <template x-if="product.best_source">
                                                <span class="inline-flex items-center rounded-full bg-success/10 px-2.5 py-0.5 text-[11px] font-semibold tabular-nums text-success ring-1 ring-success/20"
                                                      x-text="`${product.best_source.location_name}: ${product.best_source.quantity}`"></span>
                                            </template>
                                        </div>
                                    </button>
                                </template>
                            </div>
                        </div>

                        {{-- Low Stock Quick-Add Strip --}}
                        <div x-show="availableLowStock.length > 0" x-cloak class="rounded-2xl border border-amber-200/90 dark:border-amber-500/25 bg-gradient-to-r from-amber-50/80 via-surface to-surface dark:from-amber-500/10 dark:via-surface dark:to-surface p-3.5 space-y-2 shadow-2xs">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-300">
                                    Also Low at {{ $branchName }} — Click to Add
                                </span>
                                <span class="text-[11px] text-muted" x-text="`${availableLowStock.length} low-stock ${availableLowStock.length === 1 ? 'item' : 'items'}`"></span>
                            </div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <template x-for="suggestion in availableLowStock" :key="suggestion.unit_id">
                                    <button type="button"
                                            @click="addProduct(suggestion)"
                                            class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 transition-colors cursor-pointer">
                                        <x-icon name="plus" class="size-3.5 text-brand-500" />
                                        <span x-text="suggestion.product_name"></span>
                                        <span class="rounded-full px-1.5 py-0.5 text-[10px] font-bold tabular-nums"
                                              :class="suggestion.current_stock <= 0 ? 'bg-rose-50 text-rose-700 ring-1 ring-rose-200/80 dark:bg-rose-500/15 dark:text-rose-300 dark:ring-rose-500/30' : 'bg-amber-100/90 text-amber-800 ring-1 ring-amber-200/80 dark:bg-amber-500/15 dark:text-amber-300 dark:ring-amber-500/30'"
                                              x-text="`${suggestion.current_stock} left`"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    @error('items')
                        <p class="text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                    @foreach ($errors->get('items.*') as $messages)
                        @foreach ($messages as $message)
                            <p class="text-xs font-medium text-danger">{{ $message }}</p>
                        @endforeach
                    @endforeach
                </div>

                {{-- Card 2: Request From (Source Selection with Live Availability) --}}
                <div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card space-y-5">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-line">
                        <div class="flex items-center gap-3">
                            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                                <x-icon name="truck" class="size-5" />
                            </div>
                            <div>
                                <h2 class="text-base font-bold text-ink">Request From</h2>
                                <p class="text-xs text-muted mt-0.5">Choose the warehouse or branch that should send this stock to {{ $branchName }}.</p>
                            </div>
                        </div>
                    </div>

                    {{-- Accessible Select (kept synced with visual cards) --}}
                    <div>
                        <label for="from_location_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                            Source Location <span class="text-danger">*</span>
                        </label>
                        <select id="from_location_id" name="from_location_id" x-model="fromLocationId" required
                                class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm font-medium text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('from_location_id') border-danger @enderror">
                            <option value="">Please Select</option>
                            @foreach($sources as $source)
                                <option value="{{ $source->id }}" @selected($selectedFromLocationId === (string) $source->id)>{{ $source->name }}</option>
                            @endforeach
                        </select>
                        @error('from_location_id')
                            <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Visual Source Cards with Live Stock Availability --}}
                    @if($sources->isNotEmpty())
                        <div class="grid gap-3 sm:grid-cols-2">
                            <template x-for="source in sources" :key="source.id">
                                <button type="button"
                                        @click="selectSource(source.id)"
                                        :class="String(fromLocationId) === String(source.id)
                                            ? 'border-brand-500 bg-brand-500/5 ring-2 ring-brand-500/20'
                                            : 'border-line bg-canvas/40 hover:border-brand-500/40 hover:bg-surface'"
                                        class="flex items-start justify-between gap-3 rounded-2xl border p-3.5 text-left transition-all cursor-pointer">
                                    <div class="flex items-center gap-3 min-w-0">
                                        <div class="flex size-9 shrink-0 items-center justify-center rounded-xl"
                                             :class="String(fromLocationId) === String(source.id) ? 'bg-brand-500 text-on-brand' : 'bg-surface text-muted border border-line'">
                                            <x-icon name="warehouse" class="size-4" />
                                        </div>
                                        <div class="min-w-0">
                                            <p class="text-sm font-bold text-ink truncate" x-text="source.name"></p>
                                            <p class="text-[11px] text-muted" x-text="source.type_label + (source.code ? ' · ' + source.code : '')"></p>
                                            <p x-show="source.pending_request" x-cloak class="mt-1 text-[10px] font-semibold text-brand-500"
                                               x-text="source.pending_request ? `Merges into open ${source.pending_request.reference_no} (${source.pending_request.items_count} items)` : ''"></p>
                                        </div>
                                    </div>

                                    <div class="shrink-0 text-right">
                                        <template x-if="items.length === 1">
                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-bold tabular-nums"
                                                  :class="sourceAvailableQty(source.id, items[0]) >= (parseInt(items[0].quantity, 10) || 0)
                                                      ? 'bg-success/10 text-success ring-1 ring-success/20'
                                                      : (sourceAvailableQty(source.id, items[0]) > 0
                                                          ? 'bg-warning/10 text-warning ring-1 ring-warning/20'
                                                          : 'bg-soft text-muted border border-line')"
                                                  x-text="`${sourceAvailableQty(source.id, items[0])} ${items[0].unit || 'Pcs'}`"></span>
                                        </template>
                                        <template x-if="items.length > 1">
                                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-bold tabular-nums"
                                                  :class="coveredCountAt(source.id) === items.length
                                                      ? 'bg-success/10 text-success ring-1 ring-success/20'
                                                      : (coveredCountAt(source.id) > 0
                                                          ? 'bg-warning/10 text-warning ring-1 ring-warning/20'
                                                          : 'bg-soft text-muted border border-line')"
                                                  x-text="`${coveredCountAt(source.id)}/${items.length} ready`"></span>
                                        </template>
                                    </div>
                                </button>
                            </template>
                        </div>
                    @endif
                </div>

                {{-- Card 3: Note --}}
                <div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card space-y-3">
                    <div class="flex items-center justify-between">
                        <label for="additional_notes" class="block text-xs font-semibold uppercase tracking-wider text-ink">
                            Request Note
                        </label>
                        <span class="text-[11px] text-muted">Optional</span>
                    </div>
                    <textarea id="additional_notes"
                              name="additional_notes"
                              x-model="notes"
                              rows="3"
                              placeholder="Why you need this stock, urgency, or delivery notes (optional)"
                              class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all resize-y @error('additional_notes') border-danger @enderror">{{ old('additional_notes') }}</textarea>
                    <div class="flex items-center gap-1.5 flex-wrap">
                        @foreach(['Low stock restock', 'Customer order pending', 'Urgent branch transfer', 'Weekend demand'] as $quickNote)
                            <button type="button"
                                    @click="applyQuickNote(@js($quickNote))"
                                    class="rounded-lg border border-line bg-soft/70 px-2.5 py-1 text-[11px] font-medium text-muted hover:text-ink hover:bg-soft transition-colors cursor-pointer">
                                + {{ $quickNote }}
                            </button>
                        @endforeach
                    </div>
                    @error('additional_notes')
                        <p class="text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Right Sticky Column: Route & Summary --}}
            <div class="space-y-5 xl:sticky xl:top-6">
                <div class="rounded-3xl border border-line bg-surface p-6 shadow-card space-y-5">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Request Summary</span>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-2.5 py-0.5 text-[11px] font-semibold text-brand-500 ring-1 ring-brand-500/20">
                            Transfer Request
                        </span>
                    </div>

                    {{-- Visual From -> To Route --}}
                    <div class="rounded-2xl border border-line bg-canvas/40 p-4 space-y-3">
                        <div>
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-muted">From Source</span>
                            <p class="text-sm font-bold mt-0.5"
                               :class="selectedSourceName ? 'text-ink' : 'text-warning'"
                               x-text="selectedSourceName || 'Select a source location'"></p>
                        </div>

                        <div class="flex items-center gap-2 text-muted">
                            <span class="h-px flex-1 bg-line"></span>
                            <span class="flex size-7 items-center justify-center rounded-full bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                                <x-svg.arrow-right class="size-3.5" />
                            </span>
                            <span class="h-px flex-1 bg-line"></span>
                        </div>

                        <div>
                            <span class="block text-[10px] font-bold uppercase tracking-wider text-brand-500">To Your Branch</span>
                            <p class="text-sm font-bold text-ink mt-0.5">{{ $branchName }}</p>
                        </div>
                    </div>

                    {{-- Totals --}}
                    <dl class="space-y-2.5 text-sm">
                        <div class="flex items-center justify-between">
                            <dt class="text-muted">Products</dt>
                            <dd class="font-bold text-ink tabular-nums" x-text="items.length"></dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="text-muted">Total Requested Qty</dt>
                            <dd class="font-bold text-brand-500 tabular-nums" x-text="`${totalUnits} ${totalUnits === 1 ? 'unit' : 'units'}`"></dd>
                        </div>
                        <template x-if="fromLocationId && items.length > 0">
                            <div class="pt-2 border-t border-line flex items-start justify-between gap-2 text-xs">
                                <dt class="text-muted">Source Coverage</dt>
                                <dd class="font-semibold text-right"
                                    :class="allItemsCoveredAtSelectedSource ? 'text-success' : 'text-warning'"
                                    x-text="allItemsCoveredAtSelectedSource ? 'Ready at source' : 'Partial / check with source'"></dd>
                            </div>
                        </template>
                    </dl>

                    {{-- Submit Actions --}}
                    <div class="pt-2 space-y-2.5">
                        <button type="submit"
                                :disabled="items.length === 0"
                                :class="items.length === 0 ? 'opacity-50 cursor-not-allowed' : 'hover:bg-brand-600 cursor-pointer'"
                                class="btn-scale w-full inline-flex items-center justify-center gap-2 rounded-2xl bg-brand-500 px-5 py-3 text-sm font-semibold text-on-brand shadow-sm transition-colors">
                            <x-icon name="check" class="size-4" />
                            <span>Send Request</span>
                        </button>
                        <a href="{{ route('stock-transfers.index') }}"
                           class="btn-scale w-full inline-flex items-center justify-center rounded-2xl border border-line bg-surface px-5 py-2.5 text-sm font-semibold text-ink hover:bg-soft transition-colors">
                            Cancel
                        </a>
                    </div>
                </div>

                {{-- Helpful Note Card --}}
                <div class="rounded-3xl border border-line bg-surface p-5 shadow-card space-y-2.5">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-ink">Approval Note</h3>
                    <p class="text-xs text-muted leading-relaxed">
                        You can request any quantity even if a source shows low stock — availability is verified when <strong class="text-ink" x-text="selectedSourceName || 'the source'"></strong> approves your request.
                    </p>
                </div>
            </div>
        </div>
    </form>
</div>

<script>
function stockRequestForm(state) {
    return {
        items: state.items || [],
        sources: state.sources || [],
        fromLocationId: state.fromLocationId || '',
        lowStockSuggestions: state.lowStockSuggestions || [],
        lowStockThreshold: state.lowStockThreshold ?? 5,
        searchUrl: state.searchUrl,
        notes: @js((string) old('additional_notes', '')),
        searchQuery: '',
        searchResults: [],
        searching: false,

        get selectedSourceName() {
            const found = this.sources.find(s => String(s.id) === String(this.fromLocationId));
            return found ? found.name : '';
        },

        get totalUnits() {
            return this.items.reduce((sum, item) => sum + (parseInt(item.quantity, 10) || 0), 0);
        },

        get availableLowStock() {
            const existingIds = new Set(this.items.map(item => Number(item.unit_id)));
            return this.lowStockSuggestions.filter(item => !existingIds.has(Number(item.unit_id)));
        },

        get allItemsCoveredAtSelectedSource() {
            if (!this.fromLocationId || this.items.length === 0) return false;
            return this.items.every(item => this.sourceStockFor(item) >= (parseInt(item.quantity, 10) || 0));
        },

        selectSource(id) {
            this.fromLocationId = String(id);
        },

        sourceAvailableQty(locationId, item) {
            const map = item?.availability || {};
            return parseInt(map[locationId] ?? map[String(locationId)] ?? 0, 10) || 0;
        },

        sourceStockFor(item) {
            if (!this.fromLocationId) return 0;
            return this.sourceAvailableQty(this.fromLocationId, item);
        },

        coveredCountAt(locationId) {
            return this.items.filter(item => this.sourceAvailableQty(locationId, item) >= (parseInt(item.quantity, 10) || 0)).length;
        },

        branchBadgeClass(qty) {
            const count = parseInt(qty, 10) || 0;
            if (count <= 0) {
                return 'bg-danger/10 text-danger ring-1 ring-danger/20';
            }
            if (count <= this.lowStockThreshold) {
                return 'bg-warning/10 text-warning ring-1 ring-warning/20';
            }
            return 'bg-soft text-ink border border-line';
        },

        stepQty(index, delta) {
            const current = parseInt(this.items[index].quantity, 10) || 1;
            this.items[index].quantity = Math.max(1, current + delta);
        },

        applyQuickNote(text) {
            const current = this.notes.trim();
            if (!current) {
                this.notes = text;
                return;
            }
            if (!current.toLowerCase().includes(text.toLowerCase())) {
                this.notes = `${current} — ${text}`;
            }
        },

        async searchProducts() {
            const query = this.searchQuery.trim();

            if (query.length === 0) {
                this.searchResults = [];
                return;
            }

            this.searching = true;
            try {
                const response = await fetch(`${this.searchUrl}?q=${encodeURIComponent(query)}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await response.json();
                this.searchResults = data.items || [];
            } catch (error) {
                this.searchResults = [];
            } finally {
                this.searching = false;
            }
        },

        addProduct(product) {
            const unitId = Number(product.unit_id ?? product.id);
            const existing = this.items.find(item => Number(item.unit_id) === unitId);

            if (existing) {
                existing.quantity = (parseInt(existing.quantity, 10) || 0) + 1;
            } else {
                this.items.push({
                    unit_id: unitId,
                    product_id: product.product_id ?? 0,
                    product_code: product.product_code ?? '',
                    product_name: product.product_name,
                    brand_name: product.brand_name ?? null,
                    category_name: product.category_name ?? null,
                    model: product.model ?? null,
                    photo_url: product.photo_url ?? null,
                    unit: product.unit ?? 'Pcs',
                    branch_stock: product.branch_stock ?? 0,
                    availability: product.availability ?? {},
                    sources: product.sources ?? [],
                    best_source: product.best_source ?? null,
                    quantity: 1
                });
            }

            if (!this.fromLocationId && product.best_source?.location_id) {
                this.fromLocationId = String(product.best_source.location_id);
            }

            this.searchQuery = '';
            this.searchResults = [];
        },

        removeItem(index) {
            this.items.splice(index, 1);
        }
    };
}
</script>
@endsection
