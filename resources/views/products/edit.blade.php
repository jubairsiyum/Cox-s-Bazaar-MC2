@extends('layouts.app')

@section('title', 'Edit Product — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Product')

@section('content')
@php
    $previewState = [
        'name' => (string) old('name', $product->name),
        'brandId' => (string) old('brand_id', $product->brand_id ?? ''),
        'brands' => $brands->pluck('name', 'id'),
        'storage' => (string) old('storage', $product->storage ?? ''),
        'color' => (string) old('color', $product->color ?? ''),
        'model' => (string) old('model', $product->model ?? ''),
        'purchasePrice' => (string) old('purchase_price', $product->purchase_price ?? ''),
        'salePrice' => (string) old('sale_price', $product->sale_price ?? ''),
        'quantity' => (string) old('quantity', $product->stockRow?->quantity ?? 0),
        'unit' => (string) old('unit', $product->stockRow?->unit ?? 'Pcs'),
        'status' => (string) old('status', $product->status ?? 'active'),
    ];
@endphp

<div x-data="productFormPreview(@js($previewState))" class="space-y-6">

    {{-- Top Breadcrumb & Executive Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <nav class="flex items-center gap-1.5 text-xs text-muted mb-2" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <span class="text-muted">Master Data</span>
                <span class="text-muted/60">/</span>
                <a href="{{ route('products.index') }}" class="hover:text-brand-500 transition-colors">Products List</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Edit Product</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Edit Product</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-mono font-semibold text-brand-500 ring-1 ring-brand-500/20">
                    {{ $product->product_id }}
                </span>
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">Update pricing and details. Stock follows the IMEI units of this product.</p>
        </div>

        <a href="{{ route('products.index') }}"
           class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors shrink-0 self-start sm:self-auto">
            <x-svg.arrow-left class="size-4 text-muted" />
            <span>Back to Products</span>
        </a>
    </div>

    {{-- Validation Alert Banner --}}
    @if ($errors->any())
        <div class="flex items-start gap-3 rounded-2xl border border-danger/30 bg-danger/10 px-5 py-4 text-danger">
            <x-icon name="alert-triangle" class="size-5 shrink-0 mt-0.5" />
            <div class="text-xs sm:text-sm">
                <p class="font-bold">Please Enter Valid Data</p>
                <p class="mt-0.5 opacity-90">Check the highlighted fields below and resolve any validation errors before saving.</p>
            </div>
        </div>
    @endif

    {{-- Main 3-Column Form + Live Preview Layout --}}
    <form method="POST" action="{{ route('products.update', $product) }}" enctype="multipart/form-data" class="grid gap-6 xl:grid-cols-3 items-start">
        @csrf
        @method('PATCH')

        {{-- Left 2 Columns: Structured Form Cards --}}
        <div class="xl:col-span-2 space-y-6">

            {{-- Section 1: Core Identity & Classification --}}
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                <div class="flex items-center gap-3.5 border-b border-line px-6 py-5 bg-canvas/30">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                        <x-icon name="smartphone" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-ink">Product Details</h2>
                        <p class="text-xs text-muted mt-0.5">Name, classification, branch, prices, and notes.</p>
                    </div>
                </div>

                <div class="p-6 grid gap-5 sm:grid-cols-2">
                    {{-- Product Name --}}
                    <div class="sm:col-span-2">
                        <label for="name" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Product Name
                        </label>
                        <input type="text"
                               id="name"
                               name="name"
                               x-model="name"
                               value="{{ old('name', $product->name) }}"
                               placeholder="Leave blank to use brand + model"
                               class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('name') border-danger @enderror">
                        @error('name')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Product Photos --}}
                    <div class="sm:col-span-2">
                        @include('products._photo-field', ['existingPhotos' => $existingPhotos ?? collect()])
                    </div>

                    {{-- Brand --}}
                    <div>
                        <label for="brand_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Brand<span class="text-danger ml-0.5">*</span>
                        </label>
                        <select id="brand_id" name="brand_id" x-model="brandId" required
                                class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('brand_id') border-danger @enderror">
                            <option value="">Select Brand</option>
                            @foreach($brands as $brand)
                                <option value="{{ $brand->id }}">{{ $brand->name }}</option>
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
                        <select id="category_id" name="category_id"
                                class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('category_id') border-danger @enderror">
                            <option value="">Select Category</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('category_id', $product->category_id) == $category->id)>{{ $category->name }}</option>
                            @endforeach
                        </select>
                        @error('category_id')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Model --}}
                    <div>
                        <label for="model" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Model<span class="text-danger ml-0.5">*</span>
                        </label>
                        <input type="text"
                               id="model"
                               name="model"
                               x-model="model"
                               required
                               value="{{ old('model', $product->model) }}"
                               placeholder="e.g. A2890, SM-S928B"
                               class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('model') border-danger @enderror">
                        @error('model')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Status Toggle --}}
                    <div>
                        <span class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Status
                        </span>
                        <input type="hidden" name="status" :value="status">
                        <button type="button"
                                @click="status = status === 'active' ? 'inactive' : 'active'"
                                :aria-pressed="status === 'active' ? 'true' : 'false'"
                                class="flex w-full items-center justify-between rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm font-semibold text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('status') border-danger @enderror">
                            <span x-text="status === 'active' ? 'Active' : 'Inactive'">{{ ucfirst($product->status) }}</span>
                            <span class="relative inline-flex h-6 w-11 shrink-0 rounded-full transition-colors"
                                  :class="status === 'active' ? 'bg-success' : 'bg-line'">
                                <span class="absolute left-0.5 top-0.5 size-5 rounded-full bg-surface shadow-sm transition-transform"
                                      :class="status === 'active' ? 'translate-x-5' : 'translate-x-0'"></span>
                            </span>
                        </button>
                        @error('status')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Assigned Branch --}}
                    <div>
                        <label for="location_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Assigned Branch
                        </label>
                        <select id="location_id" name="location_id"
                                class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('location_id') border-danger @enderror">
                            <option value="">Select Branch</option>
                            @foreach($locations as $location)
                                <option value="{{ $location->id }}" @selected(old('location_id', $product->location_id) == $location->id)>{{ $location->name }}</option>
                            @endforeach
                        </select>
                        @error('location_id')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Buying Price --}}
                    <div>
                        <label for="purchase_price" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Buying Price (৳)
                        </label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-sm font-bold text-muted">৳</span>
                            <input type="number"
                                   id="purchase_price"
                                   name="purchase_price"
                                   x-model="purchasePrice"
                                   value="{{ old('purchase_price', $product->purchase_price) }}"
                                   step="0.01"
                                   min="0"
                                   placeholder="0.00"
                                   class="w-full rounded-xl border border-line bg-surface pl-8 pr-3.5 py-2.5 text-sm text-ink placeholder:text-muted tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('purchase_price') border-danger @enderror">
                        </div>
                        @error('purchase_price')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Selling Price --}}
                    <div>
                        <label for="sale_price" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Selling Price (৳)
                        </label>
                        <div class="relative">
                            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3.5 text-sm font-bold text-muted">৳</span>
                            <input type="number"
                                   id="sale_price"
                                   name="sale_price"
                                   x-model="salePrice"
                                   value="{{ old('sale_price', $product->sale_price) }}"
                                   step="0.01"
                                   min="0"
                                   placeholder="0.00"
                                   class="w-full rounded-xl border border-line bg-surface pl-8 pr-3.5 py-2.5 text-sm text-ink placeholder:text-muted tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('sale_price') border-danger @enderror">
                        </div>
                        @error('sale_price')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Note --}}
                    <div class="sm:col-span-2">
                        <div class="flex items-center justify-between mb-2">
                            <label for="note" class="block text-xs font-semibold uppercase tracking-wider text-ink">
                                Note
                            </label>
                            <span class="text-[11px] text-muted">Optional</span>
                        </div>
                        <textarea id="note"
                                  name="note"
                                  rows="3"
                                  placeholder="Additional product details (optional)"
                                  class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all resize-y @error('note') border-danger @enderror">{{ old('note', $product->note) }}</textarea>
                        @error('note')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            {{-- Section 2: Variant Specifications --}}
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                <div class="flex items-center gap-3.5 border-b border-line px-6 py-5 bg-canvas/30">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-line">
                        <x-icon name="sparkles" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-ink">Variant Specifications</h2>
                        <p class="text-xs text-muted mt-0.5">Storage and color identify this product's variant.</p>
                    </div>
                </div>

                <div class="p-6 grid gap-5 sm:grid-cols-2">
                    {{-- Storage --}}
                    <div>
                        <label for="storage" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Storage
                        </label>
                        <input type="text"
                               id="storage"
                               name="storage"
                               x-model="storage"
                               value="{{ old('storage', $product->storage) }}"
                               placeholder="e.g. 256GB, 512GB, 8GB/256GB"
                               class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('storage') border-danger @enderror">
                        @error('storage')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Color --}}
                    <div>
                        <label for="color" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-2">
                            Color
                        </label>
                        <input type="text"
                               id="color"
                               name="color"
                               x-model="color"
                               value="{{ old('color', $product->color) }}"
                               placeholder="e.g. Black, Blue, Natural Titanium"
                               class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('color') border-danger @enderror">
                        @error('color')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            {{-- Form Footer Action Bar --}}
            <div class="rounded-3xl border border-line bg-surface shadow-card px-6 py-4 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-3">
                <a href="{{ route('products.index') }}"
                   class="btn-scale inline-flex items-center justify-center rounded-xl border border-line bg-surface px-5 py-2.5 text-sm font-semibold text-ink hover:bg-soft transition-colors">
                    Cancel
                </a>
                <button type="submit"
                        class="btn-scale inline-flex items-center justify-center gap-2 rounded-xl bg-brand-500 px-6 py-2.5 text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                    <x-icon name="check" class="size-4" />
                    <span>Save Changes</span>
                </button>
            </div>
        </div>

        {{-- Right Column: Product View --}}
        <div class="xl:sticky xl:top-6">
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                <div class="flex items-center gap-3.5 border-b border-line px-6 py-5 bg-canvas/30">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-line">
                        <x-icon name="smartphone" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-ink">Product View</h2>
                        <p class="text-xs text-muted mt-0.5">Live summary and the IMEI units of this product.</p>
                    </div>
                </div>

                <div class="p-6 space-y-5">
                    <div class="rounded-2xl border border-line bg-canvas/40 p-4 space-y-3">
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3 min-w-0">
                                @if($product->photo)
                                    <x-thumbnail :src="$product->photo_url" :alt="$product->name . ' photo'" :label="$product->name" size="size-10 rounded-xl" />
                                @elseif($product->brand)
                                    <x-brand-logo :name="$product->brand->name" size="sm" />
                                @endif
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-ink leading-snug" x-text="displayName()"></p>
                                    <p class="text-[11px] font-mono text-muted mt-0.5">
                                        {{ $product->product_id }}<span x-show="model.trim()" x-text="' · ' + model.trim()"></span>
                                    </p>
                                </div>
                            </div>
                            <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                                  :class="status === 'active' ? 'bg-success/10 text-success ring-1 ring-success/20' : 'bg-danger/10 text-danger ring-1 ring-danger/20'">
                                <span class="size-1.5 rounded-full" :class="status === 'active' ? 'bg-success' : 'bg-danger'"></span>
                                <span x-text="status === 'active' ? 'Active' : 'Inactive'">{{ ucfirst($product->status) }}</span>
                            </span>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5 pt-3 border-t border-line/70">
                            <div>
                                <span class="block text-[10px] font-semibold uppercase tracking-wider text-muted">Buying Price</span>
                                <span class="block text-sm font-bold text-ink tabular-nums mt-0.5" x-text="formatMoney(purchasePrice)">{{ \App\Helpers\Money::format($product->purchase_price) }}</span>
                            </div>
                            <div class="text-right">
                                <span class="block text-[10px] font-semibold uppercase tracking-wider text-muted">Selling Price</span>
                                <span class="block text-sm font-extrabold text-ink tabular-nums mt-0.5" x-text="formatMoney(salePrice)">{{ \App\Helpers\Money::format($product->sale_price) }}</span>
                            </div>
                            <div>
                                <span class="block text-[10px] font-semibold uppercase tracking-wider text-muted">Est. Unit Profit</span>
                                <span class="block text-sm font-bold tabular-nums mt-0.5"
                                      :class="profit() >= 0 ? 'text-success' : 'text-danger'"
                                      x-text="formatMoney(profit())">৳0.00</span>
                            </div>
                            <div class="text-right">
                                <span class="block text-[10px] font-semibold uppercase tracking-wider text-muted">Stock On Hand</span>
                                <span class="block text-sm font-bold text-brand-500 tabular-nums mt-0.5" x-text="(parseInt(quantity, 10) || 0) + ' ' + unit">{{ (int) ($product->stockRow?->quantity ?? 0) }} {{ $product->stockRow?->unit ?? 'Pcs' }}</span>
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <h3 class="text-xs font-semibold uppercase tracking-wider text-ink">IMEI Units</h3>
                            <span class="text-[11px] text-muted tabular-nums">{{ number_format($imeiUnits->count()) }} recorded</span>
                        </div>
                        <ul class="divide-y divide-line rounded-2xl border border-line max-h-[28rem] overflow-y-auto">
                            @forelse($imeiUnits as $unit)
                                <li class="px-4 py-3 space-y-1.5">
                                    <div class="flex items-center justify-between gap-2 text-xs">
                                        <span class="font-semibold text-muted tabular-nums">#{{ $loop->iteration }}</span>
                                        <span class="font-semibold text-ink">{{ $unit->status->label() }}</span>
                                    </div>
                                    <dl class="grid grid-cols-[4.5rem_1fr] gap-x-2 gap-y-1 text-[11px]">
                                        <dt class="text-muted">IMEI 1</dt>
                                        <dd class="font-mono text-ink break-all">{{ $unit->imei_1 ?? '—' }}</dd>
                                        <dt class="text-muted">IMEI 2</dt>
                                        <dd class="font-mono text-ink break-all">{{ $unit->imei_2 ?? '—' }}</dd>
                                        <dt class="text-muted">Branch</dt>
                                        <dd class="text-ink">{{ $unit->location?->name ?? ($unit->status === \App\Enums\ProductUnitStatus::InTransit ? 'In Transit' : (\App\Models\Location::mainWarehouse()?->name ?? \App\Models\Location::MAIN_WAREHOUSE_NAME)) }}</dd>
                                        <dt class="text-muted">Added On</dt>
                                        <dd class="text-ink tabular-nums">{{ $unit->created_at?->format('d M Y, h:i A') }}</dd>
                                    </dl>
                                </li>
                            @empty
                                <li class="px-4 py-8 text-center text-xs text-muted">No IMEI units recorded for this product yet.</li>
                            @endforelse
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>

@include('products._form-script')
@endsection
