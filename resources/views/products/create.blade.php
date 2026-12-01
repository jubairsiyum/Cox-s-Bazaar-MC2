@extends('layouts.app')

@section('title', 'Add Product — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Product')

@section('content')
@php
    $blankVariant = ['storage' => '', 'color' => '', 'imei_1' => '', 'imei_2' => ''];
    $submittedVariants = collect(old('variants', []))->map(fn ($variant) => [
        'storage' => (string) ($variant['storage'] ?? ''),
        'color' => (string) ($variant['color'] ?? ''),
        'imei_1' => (string) ($variant['imei_1'] ?? ''),
        'imei_2' => (string) ($variant['imei_2'] ?? ''),
    ])->values()->all();

    $productCreateState = [
        'details' => [
            'name' => (string) old('name', ''),
            'brandId' => (string) old('brand_id', ''),
            'categoryId' => (string) old('category_id', ''),
            'model' => (string) old('model', ''),
            'locationId' => (string) old('location_id', $mainWarehouseId ?? ''),
            'purchasePrice' => (string) old('purchase_price', ''),
            'salePrice' => (string) old('sale_price', ''),
            'status' => (string) old('status', 'active'),
            'note' => (string) old('note', ''),
        ],
        'variants' => $submittedVariants ?: [$blankVariant],
        'brands' => $brands->pluck('name', 'id'),
        'categories' => $categories->pluck('name', 'id'),
        'locations' => isset($locations) ? $locations->pluck('name', 'id') : [],
        'errors' => (object) collect($errors->getMessages())->map(fn (array $messages) => $messages[0] ?? '')->all(),
    ];
@endphp

<div x-data="productCreateForm(@js($productCreateState))" @barcode-scanned.window="receiveScan($event.detail.code)" class="space-y-6">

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
                <span class="font-medium text-ink">Add Product</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Add Product</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="plus" class="size-3.5" />
                    <span>New Catalog SKU</span>
                </span>
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">Register a new device or accessory with its pricing, variants, and IMEI units.</p>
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

    @if(request()->boolean('supplier_request'))
        <div class="flex items-start gap-3 rounded-2xl border border-brand-500/30 bg-brand-500/10 px-5 py-4 text-ink">
            <x-icon name="warehouse" class="size-5 text-brand-500 shrink-0 mt-0.5" />
            <div class="text-xs sm:text-sm">
                <p class="font-bold text-ink">New Product Request to Supplier</p>
                <p class="mt-0.5 text-muted">Enter the product details and its variant IMEI units, then click <strong>Save Product</strong>. Each unit is added to stock.</p>
            </div>
        </div>
    @endif

    {{-- Main Form + Live Product View Layout --}}
    <form method="POST" action="{{ route('products.store') }}" enctype="multipart/form-data" class="grid gap-6 xl:grid-cols-3 items-start">
        @csrf

        {{-- Left 2 Columns: Structured Form Cards --}}
        <div class="xl:col-span-2 space-y-6">
            @include('products._form-fields', [
                'cancelUrl' => request()->boolean('supplier_request') ? route('requests.index') : route('products.index'),
                'submitLabel' => 'Save Product',
            ])
        </div>

        {{-- Right Column: Live Product View --}}
        <div class="xl:col-span-1 xl:sticky xl:top-6">
            @include('products._form-preview')
        </div>
    </form>
</div>

@include('products._variants-script')
@endsection
