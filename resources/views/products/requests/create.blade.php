@extends('layouts.app')

@section('title', 'New Product Request — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Product Requests')

@section('content')
@php
    $brandMap = $brands->pluck('name', 'id')->all();
    $categoryMap = $categories->pluck('name', 'id')->all();

    $initialState = [
        'name' => (string) old('name', ''),
        'brandId' => (string) old('brand_id', ''),
        'categoryId' => (string) old('category_id', ''),
        'model' => (string) old('model', ''),
        'storage' => (string) old('storage', ''),
        'color' => (string) old('color', ''),
        'quantity' => max(0, (int) old('quantity', 1)),
        'unit' => (string) old('unit', 'Pcs'),
        'note' => (string) old('note', ''),
        'brands' => $brandMap,
        'categories' => $categoryMap,
        'suggestionsUrl' => route('products.requests.suggestions'),
    ];
@endphp

<div x-data="productRequestPage(@js($initialState))" class="space-y-6">

    {{-- Top Breadcrumb & Executive Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <nav class="flex items-center gap-1.5 text-xs text-muted mb-2" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <a href="{{ route('products.index') }}" class="hover:text-brand-500 transition-colors">Products List</a>
                <span class="text-muted/60">/</span>
                <a href="{{ route('products.requests.index') }}" class="hover:text-brand-500 transition-colors">Product Requests</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">New Request</span>
            </nav>

            <div class="flex items-center gap-2.5 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">New Product Request</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20">
                    {{ $branchName }}
                </span>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-warning/10 px-3 py-1 text-xs font-semibold text-warning ring-1 ring-warning/20">
                    <x-icon name="check" class="size-3.5" />
                    <span>Needs Super Admin Approval</span>
                </span>
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">
                Need a product that isn't in the catalog yet? Submit only the product details and quantity you need — pricing and barcodes are handled on approval.
            </p>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap shrink-0 self-start lg:self-auto">
            @if($canRequestStock)
                <a href="{{ route('stock-transfers.requests.create') }}"
                   class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-brand-500/30 bg-brand-500/10 px-4 py-2.5 text-xs sm:text-sm font-semibold text-brand-500 hover:bg-brand-500 hover:text-on-brand transition-colors">
                    <x-icon name="truck" class="size-4" />
                    <span>Request Existing Stock</span>
                </a>
            @endif
            <a href="{{ route('products.requests.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                <x-svg.arrow-left class="size-4 text-muted" />
                <span>Back to Requests</span>
            </a>
        </div>
    </div>

    {{-- Low Stock Product Suggestions (Quick Restock) --}}
    <section class="rounded-3xl border {{ $lowStockSuggestions->isNotEmpty() ? 'border-warning/30' : 'border-line' }} bg-surface p-5 sm:p-6 shadow-card">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start sm:items-center gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl {{ $lowStockSuggestions->isNotEmpty() ? 'bg-warning/15 text-warning ring-1 ring-warning/25' : 'bg-soft text-brand-500 ring-1 ring-line' }}">
                    <x-icon name="alert-triangle" class="size-5" />
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h2 class="text-sm sm:text-base font-bold text-ink">Low Stock Suggestions</h2>
                        @if($lowStockSuggestions->isNotEmpty())
                            <span class="inline-flex items-center rounded-full bg-warning/15 px-2.5 py-0.5 text-[11px] font-bold text-warning tabular-nums">
                                {{ $lowStockSuggestions->count() }} {{ Str::plural('item', $lowStockSuggestions->count()) }} &le; {{ $lowStockThreshold }}
                            </span>
                        @endif
                    </div>
                    <p class="text-xs text-muted mt-0.5">
                        @if($lowStockSuggestions->isNotEmpty())
                            These catalog products are running low{{ auth()->user()->branch ? ' at ' . $branchName : '' }}. Request stock directly instead of submitting a new product request.
                        @else
                            No low-stock alerts right now. If you need stock of an existing catalog product, use Request Existing Stock.
                        @endif
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                @can('inventory.view')
                    <a href="{{ route('stocks.index', ['stock_status' => 'low']) }}"
                       class="inline-flex items-center gap-1 text-xs font-semibold text-brand-500 hover:underline">
                        <span>View Stock Alerts</span>
                        <x-icon name="arrow-up-right" class="size-3.5" />
                    </a>
                @endcan
            </div>
        </div>

        @if($lowStockSuggestions->isNotEmpty())
            <div class="mt-4 grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                @foreach($lowStockSuggestions as $suggestion)
                    <div class="group flex flex-col justify-between gap-3 rounded-2xl border border-line bg-canvas/40 p-4 transition-all hover:border-brand-500/40 hover:bg-surface">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3 min-w-0">
                                @if($suggestion['photo_url'])
                                    <x-thumbnail :src="$suggestion['photo_url']" :alt="$suggestion['product_name']" :label="$suggestion['product_name']" size="size-10 rounded-xl" />
                                @elseif($suggestion['brand_name'])
                                    <x-brand-logo :name="$suggestion['brand_name']" size="default" />
                                @else
                                    <div class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-soft text-muted border border-line">
                                        <x-icon name="smartphone" class="size-5" />
                                    </div>
                                @endif

                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-ink truncate" title="{{ $suggestion['product_name'] }}">
                                        {{ $suggestion['product_name'] }}
                                    </p>
                                    <p class="text-[11px] text-muted truncate mt-0.5">
                                        <span class="font-mono">{{ $suggestion['product_code'] }}</span>
                                        @if($suggestion['brand_name']) · {{ $suggestion['brand_name'] }} @endif
                                    </p>
                                </div>
                            </div>

                            <span class="shrink-0 inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold tabular-nums {{ $suggestion['is_out_of_stock'] ? 'bg-danger/10 text-danger ring-1 ring-danger/20' : 'bg-warning/10 text-warning ring-1 ring-warning/20' }}">
                                {{ number_format($suggestion['current_stock']) }} {{ $suggestion['unit'] }}
                            </span>
                        </div>

                        <div class="flex items-center justify-between gap-2 pt-2.5 border-t border-line/70">
                            <div class="min-w-0 text-[11px] text-muted truncate">
                                @if($suggestion['best_source'])
                                    <span>Available at <strong class="text-ink">{{ $suggestion['best_source']['location_name'] }}</strong> ({{ number_format($suggestion['best_source']['quantity']) }})</span>
                                @elseif($suggestion['has_pending_request'])
                                    <span class="text-brand-500 font-semibold">Pending stock request sent</span>
                                @else
                                    <span>No branch surplus available</span>
                                @endif
                            </div>

                            @if($canRequestStock)
                                <a href="{{ route('stock-transfers.requests.create', array_filter(['product' => $suggestion['product_id'], 'from' => $suggestion['best_source']['location_id'] ?? null])) }}"
                                   class="btn-scale shrink-0 inline-flex items-center gap-1.5 rounded-xl bg-brand-500/10 px-3 py-1.5 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/25 hover:bg-brand-500 hover:text-on-brand transition-colors">
                                    <x-icon name="truck" class="size-3.5" />
                                    <span>Request Stock</span>
                                </a>
                            @elseif(auth()->user()->can('create', App\Models\StockTransfer::class))
                                <a href="{{ route('stock-transfers.create') }}"
                                   class="btn-scale shrink-0 inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors">
                                    <span>Transfer</span>
                                </a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    {{-- Validation Alert Banner --}}
    @if ($errors->any())
        <div class="flex items-start gap-3 rounded-2xl border border-danger/30 bg-danger/10 px-5 py-4 text-danger">
            <x-icon name="alert-triangle" class="size-5 shrink-0 mt-0.5" />
            <div class="text-xs sm:text-sm">
                <p class="font-bold">Please Check the Request Details</p>
                <ul class="mt-1 list-disc list-inside space-y-0.5 text-xs text-ink/90">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    {{-- Main 3-Column Form + Live Request Summary --}}
    <form method="POST" action="{{ route('products.requests.store') }}" enctype="multipart/form-data" class="grid gap-6 xl:grid-cols-3 items-start">
        @csrf

        {{-- Left 2 Columns: Streamlined Product Request Fields --}}
        <div class="xl:col-span-2 space-y-6">

            {{-- Section 1: Product Identity & Variant --}}
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                <div class="flex items-center gap-3.5 border-b border-line px-6 py-5 bg-canvas/30">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                        <x-icon name="smartphone" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-ink">Product Details</h2>
                        <p class="text-xs text-muted mt-0.5">Tell the Super Admin which product and variant your branch needs.</p>
                    </div>
                </div>

                <div class="p-6 grid gap-5 sm:grid-cols-2">
                    {{-- Product Name + Live Catalog Match --}}
                    <div class="sm:col-span-2">
                        <label for="name" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Product Name<span class="text-danger ml-0.5">*</span>
                        </label>
                        <div class="relative">
                            <input type="text"
                                   id="name"
                                   name="name"
                                   x-model="name"
                                   @input.debounce.300ms="lookupCatalog()"
                                   required
                                   placeholder="e.g. iPhone 16 Pro Max, Galaxy A55, Anker 20W Charger"
                                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('name') border-danger @enderror">
                            <span x-show="checkingCatalog" x-cloak class="absolute inset-y-0 right-3 flex items-center">
                                <span class="size-4 rounded-full border-2 border-brand-500 border-t-transparent animate-spin"></span>
                            </span>
                        </div>
                        @error('name')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror

                        {{-- Live Catalog Match Banner --}}
                        <div x-show="catalogMatches.length > 0" x-cloak
                             class="mt-3 rounded-2xl border border-brand-500/25 bg-brand-500/5 p-3.5 space-y-2.5">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-xs font-bold text-brand-500">
                                    Similar products already exist in the catalog
                                </p>
                                <span class="text-[11px] text-muted">Request stock instead of creating a duplicate</span>
                            </div>
                            <div class="space-y-2">
                                <template x-for="match in catalogMatches" :key="match.product_id">
                                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 rounded-xl border border-line bg-surface px-3 py-2">
                                        <div class="min-w-0">
                                            <p class="text-xs font-bold text-ink truncate" x-text="match.display_name"></p>
                                            <p class="text-[11px] text-muted">
                                                <span class="font-mono" x-text="match.product_code"></span>
                                                <span x-show="match.brand_name" x-text="' · ' + match.brand_name"></span>
                                                <span> · Your branch: <strong class="text-ink" x-text="match.branch_stock + ' ' + match.unit"></strong></span>
                                                <template x-if="match.best_source">
                                                    <span x-text="` · ${match.best_source.location_name}: ${match.best_source.quantity}`"></span>
                                                </template>
                                            </p>
                                        </div>
                                        <template x-if="match.request_stock_url">
                                            <a :href="match.request_stock_url"
                                               class="btn-scale shrink-0 inline-flex items-center gap-1 rounded-lg bg-brand-500 px-2.5 py-1.5 text-[11px] font-semibold text-on-brand hover:bg-brand-600 transition-colors">
                                                <x-icon name="truck" class="size-3.5" />
                                                <span>Request Stock</span>
                                            </a>
                                        </template>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- Brand --}}
                    <div>
                        <label for="brand_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Brand
                        </label>
                        <select id="brand_id" name="brand_id" x-model="brandId"
                                class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('brand_id') border-danger @enderror">
                            <option value="">Select Brand</option>
                            @foreach($brands as $brand)
                                <option value="{{ $brand->id }}" @selected(old('brand_id') == $brand->id)>{{ $brand->name }}</option>
                            @endforeach
                        </select>
                        @error('brand_id')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Category --}}
                    <div>
                        <label for="category_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Category
                        </label>
                        <select id="category_id" name="category_id" x-model="categoryId"
                                class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('category_id') border-danger @enderror">
                            <option value="">Select Category</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('category_id') == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('category_id')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Variant Specs Row: Model / Storage / Color --}}
                    <div class="sm:col-span-2 grid gap-4 sm:grid-cols-3">
                        <div>
                            <label for="model" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                                Model
                            </label>
                            <input type="text"
                                   id="model"
                                   name="model"
                                   x-model="model"
                                   value="{{ old('model') }}"
                                   placeholder="e.g. A3296, SM-S928B"
                                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('model') border-danger @enderror">
                            @error('model')
                                <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="storage" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                                Storage / Spec
                            </label>
                            <input type="text"
                                   id="storage"
                                   name="storage"
                                   x-model="storage"
                                   value="{{ old('storage') }}"
                                   placeholder="e.g. 256GB, 8GB/256GB"
                                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('storage') border-danger @enderror">
                            @error('storage')
                                <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="color" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                                Color
                            </label>
                            <input type="text"
                                   id="color"
                                   name="color"
                                   x-model="color"
                                   value="{{ old('color') }}"
                                   placeholder="e.g. Black, Titanium"
                                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('color') border-danger @enderror">
                            @error('color')
                                <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                </div>
            </div>

            {{-- Section 2: Quantity, Photo & Reason --}}
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                <div class="flex items-center gap-3.5 border-b border-line px-6 py-5 bg-canvas/30">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-line">
                        <x-icon name="box" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-ink">Requested Quantity &amp; Notes</h2>
                        <p class="text-xs text-muted mt-0.5">Specify how many units your branch needs and why.</p>
                    </div>
                </div>

                <div class="p-6 space-y-5">
                    <div class="grid gap-5 sm:grid-cols-2">
                        {{-- Requested Quantity with Stepper & Quick Presets --}}
                        <div>
                            <label for="quantity" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                                Requested Quantity
                            </label>
                            <div class="flex items-center gap-2">
                                <button type="button"
                                        @click="stepQuantity(-1)"
                                        class="btn-scale flex size-10 shrink-0 items-center justify-center rounded-xl border border-line bg-surface text-base font-bold text-ink hover:bg-soft transition-colors cursor-pointer"
                                        aria-label="Decrease quantity">
                                    −
                                </button>
                                <input type="number"
                                       id="quantity"
                                       name="quantity"
                                       x-model.number="quantity"
                                       step="1"
                                       min="0"
                                       placeholder="1"
                                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2 text-center text-sm font-bold text-ink tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('quantity') border-danger @enderror">
                                <button type="button"
                                        @click="stepQuantity(1)"
                                        class="btn-scale flex size-10 shrink-0 items-center justify-center rounded-xl border border-line bg-surface text-base font-bold text-ink hover:bg-soft transition-colors cursor-pointer"
                                        aria-label="Increase quantity">
                                    +
                                </button>
                            </div>
                            <div class="mt-2 flex items-center gap-1.5 flex-wrap">
                                @foreach([1, 5, 10, 20] as $preset)
                                    <button type="button"
                                            @click="quantity = {{ $preset }}"
                                            :class="Number(quantity) === {{ $preset }} ? 'bg-brand-500 text-on-brand border-brand-500' : 'bg-soft text-muted border-line hover:text-ink'"
                                            class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold tabular-nums transition-colors cursor-pointer">
                                        {{ $preset }}
                                    </button>
                                @endforeach
                            </div>
                            @error('quantity')
                                <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Unit --}}
                        <div>
                            <label for="unit" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                                Unit
                            </label>
                            <select id="unit" name="unit" x-model="unit"
                                    class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('unit') border-danger @enderror">
                                @foreach(\App\Models\Unit::UNITS as $unitOption)
                                    <option value="{{ $unitOption }}" @selected(old('unit', 'Pcs') === $unitOption)>{{ $unitOption }}</option>
                                @endforeach
                            </select>
                            @error('unit')
                                <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    {{-- Reference Photo (Optional) --}}
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label for="photo" class="block text-xs font-semibold uppercase tracking-wider text-ink">
                                Reference Photo
                            </label>
                            <span class="text-[11px] text-muted">Optional — JPG, PNG, WEBP or SVG, max 2 MB</span>
                        </div>
                        <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                            <input type="file"
                                   id="photo"
                                   name="photo"
                                   x-ref="photoInput"
                                   @change="handlePhotoChange($event)"
                                   accept=".jpg,.jpeg,.png,.webp,.svg"
                                   class="flex-1 rounded-xl border border-line bg-surface px-3.5 py-2 text-xs sm:text-sm text-ink file:mr-3 file:rounded-lg file:border-0 file:bg-soft file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-ink hover:file:bg-line cursor-pointer shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('photo') border-danger @enderror">
                            <button type="button"
                                    x-show="photoPreview"
                                    x-cloak
                                    @click="clearPhoto()"
                                    class="inline-flex items-center gap-1 rounded-xl border border-line bg-surface px-3 py-2 text-xs font-semibold text-danger hover:bg-danger/10 transition-colors cursor-pointer shrink-0">
                                <x-svg.x class="size-3.5" />
                                <span>Remove</span>
                            </button>
                        </div>
                        @error('photo')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Note / Reason --}}
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <label for="note" class="block text-xs font-semibold uppercase tracking-wider text-ink">
                                Reason / Note
                            </label>
                            <span class="text-[11px] text-muted">Optional</span>
                        </div>
                        <textarea id="note"
                                  name="note"
                                  x-model="note"
                                  rows="3"
                                  placeholder="Why does your branch need this product? Mention customer requests, expected demand, or supplier info..."
                                  class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all resize-y @error('note') border-danger @enderror">{{ old('note') }}</textarea>
                        <div class="mt-2 flex items-center gap-1.5 flex-wrap">
                            @foreach(['Customer demand', 'New market launch', 'Requested by repeat buyers'] as $quickNote)
                                <button type="button"
                                        @click="applyQuickNote(@js($quickNote))"
                                        class="rounded-lg border border-line bg-soft/70 px-2.5 py-1 text-[11px] font-medium text-muted hover:text-ink hover:bg-soft transition-colors cursor-pointer">
                                    + {{ $quickNote }}
                                </button>
                            @endforeach
                        </div>
                        @error('note')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                {{-- Form Footer Action Bar --}}
                <div class="border-t border-line px-6 py-4 bg-canvas/30 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-3">
                    <a href="{{ route('products.requests.index') }}"
                       class="btn-scale inline-flex items-center justify-center rounded-xl border border-line bg-surface px-5 py-2.5 text-sm font-semibold text-ink hover:bg-soft transition-colors">
                        Cancel
                    </a>
                    <button type="submit"
                            class="btn-scale inline-flex items-center justify-center gap-2 rounded-xl bg-brand-500 px-6 py-2.5 text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                        <x-icon name="check" class="size-4" />
                        <span>Submit Request</span>
                    </button>
                </div>
            </div>
        </div>

        {{-- Right Sticky Column: Live Request Summary & Flow --}}
        <div class="space-y-5 xl:sticky xl:top-6">
            <div class="rounded-3xl border border-line bg-surface p-6 shadow-card space-y-4">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Request Summary</span>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-warning/10 px-2.5 py-0.5 text-[11px] font-semibold text-warning ring-1 ring-warning/20">
                        <span class="size-1.5 rounded-full bg-warning"></span>
                        <span>Pending Review</span>
                    </span>
                </div>

                <div class="rounded-2xl border border-line bg-canvas/40 p-4 space-y-3">
                    <div class="flex items-start gap-3">
                        <template x-if="photoPreview">
                            <img :src="photoPreview" alt="Product preview" class="size-12 rounded-xl object-contain bg-surface border border-line p-0.5 shrink-0">
                        </template>
                        <template x-if="!photoPreview">
                            <div class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-soft text-brand-500 border border-line">
                                <x-icon name="smartphone" class="size-5" />
                            </div>
                        </template>
                        <div class="min-w-0">
                            <p class="text-sm font-bold text-ink leading-snug break-words" x-text="displayName()"></p>
                            <p class="text-[11px] text-muted mt-0.5" x-text="classificationLine()"></p>
                            <p x-show="model.trim()" x-cloak class="text-[11px] font-mono text-muted mt-0.5" x-text="'Model: ' + model.trim()"></p>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3 pt-3 border-t border-line/70">
                        <div>
                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-muted">Branch</span>
                            <span class="block text-xs font-bold text-ink mt-0.5 truncate">{{ $branchName }}</span>
                        </div>
                        <div class="text-right">
                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-muted">Requested Qty</span>
                            <span class="block text-sm font-extrabold text-brand-500 tabular-nums mt-0.5" x-text="(parseInt(quantity, 10) || 0) + ' ' + unit">1 Pcs</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Guidance Card --}}
            <div class="rounded-3xl border border-line bg-surface p-6 shadow-card space-y-3.5">
                <div class="flex items-center gap-2.5">
                    <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-soft text-brand-500 ring-1 ring-line">
                        <x-icon name="sparkles" class="size-4" />
                    </div>
                    <h3 class="text-sm font-bold text-ink">How Requests Work</h3>
                </div>
                <ol class="space-y-2.5 text-xs text-muted leading-relaxed">
                    <li class="flex items-start gap-2.5">
                        <span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-brand-500/10 text-[10px] font-bold text-brand-500">1</span>
                        <span>Submit the product name, specs, and quantity needed for your branch.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-brand-500/10 text-[10px] font-bold text-brand-500">2</span>
                        <span>The <strong class="text-ink">Super Admin</strong> reviews it and adds it to the catalog with official pricing.</span>
                    </li>
                    <li class="flex items-start gap-2.5">
                        <span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-brand-500/10 text-[10px] font-bold text-brand-500">3</span>
                        <span>Once approved, confirm receipt when stock arrives at <strong class="text-ink">{{ $branchName }}</strong>.</span>
                    </li>
                </ol>
            </div>
        </div>
    </form>
</div>

<script>
function productRequestPage(initial) {
    return {
        name: initial.name || '',
        brandId: initial.brandId || '',
        categoryId: initial.categoryId || '',
        model: initial.model || '',
        storage: initial.storage || '',
        color: initial.color || '',
        quantity: Number.isFinite(Number(initial.quantity)) ? Number(initial.quantity) : 1,
        unit: initial.unit || 'Pcs',
        note: initial.note || '',
        brands: initial.brands || {},
        categories: initial.categories || {},
        suggestionsUrl: initial.suggestionsUrl,
        photoPreview: null,
        catalogMatches: [],
        checkingCatalog: false,

        displayName() {
            const base = this.name.trim() || 'New Product Name';
            const parts = [this.storage.trim(), this.color.trim()].filter(Boolean);
            return parts.length ? `${base} (${parts.join(' / ')})` : base;
        },

        classificationLine() {
            const brand = this.brandId && this.brands[this.brandId] ? this.brands[this.brandId] : 'Unbranded';
            const category = this.categoryId && this.categories[this.categoryId] ? this.categories[this.categoryId] : 'Uncategorized';
            return `${brand} · ${category}`;
        },

        stepQuantity(delta) {
            const next = (parseInt(this.quantity, 10) || 0) + delta;
            this.quantity = Math.max(0, next);
        },

        applyQuickNote(text) {
            const current = this.note.trim();
            if (!current) {
                this.note = text;
                return;
            }
            if (!current.toLowerCase().includes(text.toLowerCase())) {
                this.note = `${current} — ${text}`;
            }
        },

        handlePhotoChange(event) {
            const file = event.target.files?.[0];
            if (this.photoPreview) {
                URL.revokeObjectURL(this.photoPreview);
                this.photoPreview = null;
            }
            if (file) {
                this.photoPreview = URL.createObjectURL(file);
            }
        },

        clearPhoto() {
            if (this.photoPreview) {
                URL.revokeObjectURL(this.photoPreview);
                this.photoPreview = null;
            }
            if (this.$refs.photoInput) {
                this.$refs.photoInput.value = '';
            }
        },

        async lookupCatalog() {
            const q = this.name.trim();
            if (q.length < 2) {
                this.catalogMatches = [];
                return;
            }

            this.checkingCatalog = true;
            try {
                const response = await fetch(`${this.suggestionsUrl}?q=${encodeURIComponent(q)}`, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await response.json();
                this.catalogMatches = data.items || [];
            } catch (e) {
                this.catalogMatches = [];
            } finally {
                this.checkingCatalog = false;
            }
        }
    };
}
</script>
@endsection
