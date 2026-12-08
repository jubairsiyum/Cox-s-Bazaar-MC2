@extends('layouts.app')

@section('title', $product->name . ' — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Product')

@section('content')
<div class="space-y-6">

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
                <span class="font-medium text-ink">{{ $product->name }}</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">{{ $product->name }}</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-mono font-semibold text-brand-500 ring-1 ring-brand-500/20">
                    {{ $product->product_id }}
                </span>
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">Product details, stock and every IMEI unit of this product.</p>
        </div>

        <div class="flex items-center gap-2.5 shrink-0 self-start sm:self-auto">
            <a href="{{ route('products.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                <x-svg.arrow-left class="size-4 text-muted" />
                <span>Back to Products</span>
            </a>

            @can('update', $product)
                <a href="{{ route('products.edit', $product) }}"
                   class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                    <x-svg.pencil class="size-4" />
                    <span>Edit</span>
                </a>
            @endcan
        </div>
    </div>

    <div class="grid gap-6 xl:grid-cols-5 items-start">

        {{-- Left Column: Product details, variant and stock summary --}}
        <div class="xl:col-span-2 space-y-6">

            {{-- Product Details --}}
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                <div class="flex items-center gap-3.5 border-b border-line px-6 py-5 bg-canvas/30">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                        <x-icon name="smartphone" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-ink">Product Details</h2>
                        <p class="text-xs text-muted mt-0.5">Read-only details of this product.</p>
                    </div>
                </div>

                <div class="p-6 space-y-5">
                    <dl class="grid gap-x-5 gap-y-4 sm:grid-cols-2">
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-ink">Product Name</dt>
                            <dd class="mt-1.5 text-sm text-ink break-words">{{ $product->name }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-ink">Product ID</dt>
                            <dd class="mt-1.5 font-mono text-sm text-ink">{{ $product->product_id }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-ink">Brand</dt>
                            <dd class="mt-1.5 text-sm text-ink">{{ $brand?->name ?? 'Unbranded' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-ink">Category</dt>
                            <dd class="mt-1.5 text-sm text-ink">{{ $category?->name ?? 'Uncategorized' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-ink">Model</dt>
                            <dd class="mt-1.5 text-sm text-ink">{{ $product->model ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-ink">Assigned Branch</dt>
                            <dd class="mt-1.5 text-sm text-ink">{{ $location?->name ?? (\App\Models\Location::mainWarehouse()?->name ?? \App\Models\Location::MAIN_WAREHOUSE_NAME) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-ink">Buying Price</dt>
                            <dd class="mt-1.5 text-sm font-semibold text-ink tabular-nums">{{ \App\Helpers\Money::format($product->purchase_price) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-ink">Selling Price</dt>
                            <dd class="mt-1.5 text-sm font-bold text-ink tabular-nums">{{ \App\Helpers\Money::format($product->sale_price) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-semibold uppercase tracking-wider text-ink">Status</dt>
                            <dd class="mt-1.5">
                                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $product->status === 'active' ? 'bg-success/10 text-success ring-1 ring-success/20' : 'bg-danger/10 text-danger ring-1 ring-danger/20' }}">
                                    <span class="size-1.5 rounded-full {{ $product->status === 'active' ? 'bg-success' : 'bg-danger' }}"></span>
                                    <span>{{ ucfirst($product->status) }}</span>
                                </span>
                            </dd>
                        </div>
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-semibold uppercase tracking-wider text-ink">Note</dt>
                            <dd class="mt-1.5 text-sm text-muted whitespace-pre-line break-words">{{ $product->note ?: '—' }}</dd>
                        </div>
                    </dl>
                </div>
            </div>

            {{-- Photos --}}
            @php
                $photoUrls = $product->galleryUrls();
            @endphp
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                <div class="flex items-center gap-3.5 border-b border-line px-6 py-5 bg-canvas/30">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-line">
                        <x-icon name="smartphone" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-ink">Photos</h2>
                        <p class="text-xs text-muted mt-0.5">{{ number_format(count($photoUrls)) }} {{ Str::plural('photo', count($photoUrls)) }} for this product.</p>
                    </div>
                </div>

                <div class="p-6">
                    @if($photoUrls !== [])
                        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-2">
                            @foreach($photoUrls as $photoUrl)
                                <a href="{{ $photoUrl }}" target="_blank" rel="noopener noreferrer"
                                   class="group block aspect-square overflow-hidden rounded-2xl border border-line bg-canvas/40">
                                    <img src="{{ $photoUrl }}" alt="{{ $product->name }} photo {{ $loop->iteration }}"
                                         loading="lazy"
                                         class="size-full object-contain transition-transform duration-300 group-hover:scale-105">
                                </a>
                            @endforeach
                        </div>
                    @else
                        <div class="flex flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-line py-10 text-center">
                            <x-icon name="smartphone" class="size-6 text-muted" />
                            <p class="text-xs text-muted">No photos have been added to this product yet.</p>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Variant Specifications --}}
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

                <dl class="p-6 grid gap-x-5 gap-y-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-ink">Storage</dt>
                        <dd class="mt-1.5 text-sm text-ink">{{ $product->storage ?: '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-semibold uppercase tracking-wider text-ink">Color</dt>
                        <dd class="mt-1.5 text-sm text-ink">{{ $product->color ?: '—' }}</dd>
                    </div>
                </dl>
            </div>

            {{-- Stock Summary --}}
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                <div class="flex items-center gap-3.5 border-b border-line px-6 py-5 bg-canvas/30">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                        <x-icon name="warehouse" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-ink">Stock Summary</h2>
                        <p class="text-xs text-muted mt-0.5">{{ $isBranchScoped ? 'Stock held at your branch.' : 'Stock counted from the IMEI units.' }}</p>
                    </div>
                </div>

                <div class="p-6 space-y-5">
                    <div class="rounded-2xl border border-line bg-canvas/40 p-4">
                        <span class="block text-xs font-semibold uppercase tracking-wider text-ink">{{ $isBranchScoped ? 'Stock at Your Branch' : 'Stock on Hand' }}</span>
                        <p class="mt-1.5 text-2xl font-bold tracking-tight text-brand-500 tabular-nums">
                            {{ number_format($stockQuantity) }}
                            <span class="text-sm font-semibold text-muted">{{ $stockUnit }}</span>
                        </p>
                    </div>

                    <dl class="grid grid-cols-2 gap-3">
                        @foreach(\App\Enums\ProductUnitStatus::cases() as $status)
                            <div class="rounded-2xl border border-line p-3.5">
                                <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">{{ $status->label() }}</dt>
                                <dd class="mt-1 text-lg font-bold text-ink tabular-nums">{{ number_format($statusCounts[$status->value] ?? 0) }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </div>
        </div>

        {{-- Right Column: Every IMEI unit of this product --}}
        <div class="xl:col-span-3">
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                <div class="flex items-center gap-3.5 border-b border-line px-6 py-5 bg-canvas/30">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                        <x-icon name="smartphone" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-ink">IMEI Units</h2>
                        <p class="text-xs text-muted mt-0.5">{{ number_format($productUnits->count()) }} {{ Str::plural('unit', $productUnits->count()) }} recorded for this product.</p>
                    </div>
                </div>

                <div class="table-wrap max-w-full overflow-x-auto">
                    <table class="data-table w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-line bg-canvas/40 text-xs font-semibold text-muted tracking-wider uppercase">
                                <th class="py-3 px-5 text-start font-bold text-ink">#</th>
                                <th class="py-3 px-5 text-start font-bold text-ink">IMEI 1</th>
                                <th class="py-3 px-5 text-start font-bold text-ink">IMEI 2</th>
                                <th class="py-3 px-5 text-start font-bold text-ink">Status</th>
                                <th class="py-3 px-5 text-start font-bold text-ink">Branch</th>
                                <th class="py-3 px-5 text-start font-bold text-ink">Added On</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line bg-surface">
                            @forelse($productUnits as $unit)
                                <tr class="hover:bg-soft/40 transition-colors">
                                    <td class="py-3 px-5 text-xs text-muted tabular-nums">{{ $loop->iteration }}</td>
                                    <td class="py-3 px-5 font-mono text-xs text-ink">{{ $unit->imei_1 ?? '–' }}</td>
                                    <td class="py-3 px-5 font-mono text-xs text-ink">{{ $unit->imei_2 ?? '–' }}</td>
                                    <td class="py-3 px-5 text-xs font-semibold text-ink whitespace-nowrap">{{ $unit->status->label() }}</td>
                                    <td class="py-3 px-5 text-xs text-muted">{{ $unit->location?->name ?? ($unit->status === \App\Enums\ProductUnitStatus::InTransit ? 'In Transit' : (\App\Models\Location::mainWarehouse()?->name ?? \App\Models\Location::MAIN_WAREHOUSE_NAME)) }}</td>
                                    <td class="py-3 px-5 text-xs text-muted tabular-nums whitespace-nowrap">{{ $unit->created_at?->format('d M Y, h:i A') }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="py-10 px-5 text-center text-xs text-muted">No IMEI units recorded for this product yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
