<div>
    <!-- We must ship. - Taylor Otwell -->
</div>
@extends('layouts.app')

@section('title', 'Incoming Stock Transfers — '.($dsr->user?->name ?? $dsr->dsr_no))
@section('page_title', 'Incoming Stock Transfers')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <nav class="mb-2 flex items-center gap-1.5 text-xs text-muted" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <a href="{{ route('dsrs.index') }}" class="hover:text-brand-500 transition-colors">Field Operations</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Incoming Stock</span>
            </nav>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-2xl font-bold tracking-tight text-ink sm:text-3xl">Incoming Stock Transfers</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-warning/10 px-3 py-1 text-xs font-bold text-warning ring-1 ring-warning/20 tabular-nums">
                    <span class="size-1.5 rounded-full bg-warning"></span>
                    {{ number_format($transfers->total()) }} awaiting approval
                </span>
            </div>
            <p class="mt-1 text-xs text-muted sm:text-sm">
                Confirm the quantity and model received from the Main Warehouse before stock is added to your field inventory.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5">
            <a href="{{ route('dsrs.stock', $dsr) }}" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors sm:text-sm">
                <x-icon name="box" class="size-4" />
                <span>Hand Stock</span>
                @if(isset($heldStock) && $heldStock->sum('quantity') > 0)
                    <span class="rounded-full bg-surface/20 px-2 py-0.5 text-[11px] font-bold tabular-nums">{{ number_format((int) $heldStock->sum('quantity')) }}</span>
                @endif
            </a>
            <a href="{{ route('dsrs.ledger', $dsr) }}#hand-stock" class="inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs font-semibold text-ink shadow-2xs hover:bg-soft transition-colors sm:text-sm">
                <x-icon name="drivers" class="size-4 text-muted" />
                <span>Field workspace</span>
            </a>
            <a href="{{ route('dsrs.index') }}" class="inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs font-semibold text-muted shadow-2xs hover:bg-soft hover:text-ink transition-colors sm:text-sm">
                <x-svg.arrow-left class="size-4" />
                <span>Back</span>
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="flex items-center gap-2.5 rounded-2xl border border-success/30 bg-success/10 px-4 py-3.5 text-sm font-medium text-success">
            <x-icon name="check" class="size-4 shrink-0" />
            <span>{{ session('success') }}</span>
        </div>
    @endif

    @if(session('error'))
        <div class="flex items-center gap-2.5 rounded-2xl border border-danger/30 bg-danger/10 px-4 py-3.5 text-sm font-medium text-danger">
            <x-icon name="alert-triangle" class="size-4 shrink-0" />
            <span>{{ session('error') }}</span>
        </div>
    @endif

    @if($transfers->isEmpty())
        <section class="rounded-3xl border border-dashed border-line bg-surface p-8 text-center shadow-card sm:p-12">
            <div class="mx-auto flex size-14 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                <x-icon name="check" class="size-7" />
            </div>
            <h2 class="mt-4 text-lg font-bold text-ink">No stock transfers awaiting approval</h2>
            <p class="mx-auto mt-1 max-w-md text-sm text-muted">New shipments addressed to {{ $dsr->user?->name ?? $dsr->dsr_no }} will appear here after the warehouse sends them.</p>
            <div class="mt-5 flex flex-wrap items-center justify-center gap-2.5">
                <a href="{{ route('dsrs.stock', $dsr) }}" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors sm:text-sm">
                    <x-icon name="box" class="size-4" />
                    <span>View Hand Stock ({{ number_format((int) ($heldStock ?? collect())->sum('quantity')) }} units)</span>
                </a>
                <a href="{{ route('dsrs.ledger', $dsr) }}#hand-stock" class="inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs font-semibold text-ink shadow-2xs hover:bg-soft transition-colors sm:text-sm">
                    <span>Open My Workspace</span>
                </a>
            </div>
        </section>
    @else
        <section class="grid gap-4 xl:grid-cols-2">
            @foreach($transfers as $transfer)
                @php
                    $status = $transfer->displayStatusFor(auth()->user());
                    $totalUnits = $transfer->items->sum(fn ($item) => $item->dispatchedQty() > 0 ? $item->dispatchedQty() : (int) $item->quantity);
                    $hasImei = $transfer->items->contains(fn ($item) => $item->productUnits->isNotEmpty());
                @endphp
                <article class="group rounded-3xl border border-line bg-surface p-5 shadow-card transition-all hover:border-brand-500/40 hover:shadow-lg sm:p-6">
                    <div class="flex items-start justify-between gap-4">
                        <div class="flex min-w-0 items-start gap-3">
                            <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-warning/10 text-warning ring-1 ring-warning/20">
                                <x-icon name="truck" class="size-5" />
                            </div>
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="truncate text-base font-bold text-ink">{{ $transfer->reference_no }}</h2>
                                    <x-status-badge :status="$status['value']" :label="$status['label']" />
                                </div>
                                <p class="mt-1 text-xs text-muted">
                                    From <strong class="font-semibold text-ink">{{ $transfer->fromLocation?->name ?? 'Main Warehouse' }}</strong>
                                    <span class="mx-1 text-muted/60">·</span>
                                    {{ $transfer->transfer_date->format('d M Y, h:i A') }}
                                </p>
                            </div>
                        </div>
                        <span class="shrink-0 rounded-full bg-soft px-2.5 py-1 text-[11px] font-bold text-muted tabular-nums">
                            {{ number_format($totalUnits) }} {{ Str::plural('unit', $totalUnits) }}
                        </span>
                    </div>

                    <div class="mt-5 rounded-2xl border border-line bg-canvas/40 p-3.5">
                        <div class="mb-2 flex items-center justify-between gap-3">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-muted">Products included</span>
                            <span class="text-[11px] font-semibold text-muted">{{ $hasImei ? 'IMEI tracked' : 'Quantity stock' }}</span>
                        </div>
                        <div class="space-y-2">
                            @foreach($transfer->items->take(4) as $item)
                                @php
                                    $itemQuantity = $item->dispatchedQty() > 0 ? $item->dispatchedQty() : (int) $item->quantity;
                                @endphp
                                <div class="flex items-center justify-between gap-3 text-sm">
                                    <span class="min-w-0 truncate font-semibold text-ink">{{ $item->unit?->product?->displayName() ?? 'Product' }}</span>
                                    <span class="shrink-0 rounded-lg bg-surface px-2 py-1 text-xs font-bold text-ink tabular-nums">{{ number_format($itemQuantity) }} {{ $item->unit?->unit ?? 'Pcs' }}</span>
                                </div>
                            @endforeach
                            @if($transfer->items_count > 4)
                                <p class="pt-1 text-xs font-medium text-muted">+ {{ $transfer->items_count - 4 }} more product lines</p>
                            @endif
                        </div>
                    </div>

                    <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
                        <p class="text-xs text-muted">Review actual received quantities before acceptance.</p>
                        <div class="flex flex-wrap items-center gap-2">
                            @can('view', $transfer)
                                <a href="{{ route('stock-transfers.print', $transfer) }}" target="_blank" rel="noopener"
                                   class="inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs font-semibold text-muted transition-colors hover:text-brand-500 sm:text-sm">
                                    <span>Print invoice</span>
                                </a>
                            @endcan
                            @can('approve', $transfer)
                                <a href="{{ route('stock-transfers.show', $transfer) }}" class="inline-flex items-center gap-2 rounded-2xl bg-success px-4 py-2.5 text-xs font-bold text-on-brand shadow-sm transition-colors hover:opacity-95 sm:text-sm">
                                    <x-icon name="check" class="size-4" />
                                    <span>Review &amp; accept</span>
                                </a>
                            @endcan
                        </div>
                    </div>
                </article>
            @endforeach
        </section>

        <div>
            {{ $transfers->links() }}
        </div>
    @endif

    {{-- Unified Hand Stock & Recently Accepted Transfers Card --}}
    <section class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
        <div class="grid lg:grid-cols-12 divide-y lg:divide-y-0 lg:divide-x divide-line">
            <div class="lg:col-span-5 p-5 sm:p-6">
                <div class="flex items-center justify-between gap-3 border-b border-line pb-4">
                    <div>
                        <h2 class="text-base font-bold text-ink">{{ $dsr->isDsr() ? 'Current Hand Stock' : 'Current Assigned Stock' }}</h2>
                        <p class="text-xs text-muted">Products currently in your possession</p>
                    </div>
                    <span class="inline-flex items-center rounded-full bg-brand-500/10 px-3 py-1 text-xs font-bold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                        {{ number_format((int) ($heldStock ?? collect())->sum('quantity')) }} units
                    </span>
                </div>

                <div class="mt-4 divide-y divide-line text-sm">
                    @forelse(($heldStock ?? collect()) as $row)
                        <div class="py-3 space-y-1">
                            <div class="flex items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate font-semibold text-ink">{{ $row->unit?->displayName() ?? $row->unit?->product?->name ?? 'Product' }}</p>
                                    <p class="text-xs text-muted tabular-nums">Stock Value: @bdt((float) ($row->value ?? 0))</p>
                                </div>
                                <span class="shrink-0 inline-flex items-center rounded-xl bg-soft px-3 py-1 text-xs font-bold text-ink tabular-nums">
                                    {{ number_format((int) $row->quantity) }} {{ $row->unit?->unit ?? 'Pcs' }}
                                </span>
                            </div>
                            @if(($row->held_imeis ?? collect())->isNotEmpty())
                                <p class="text-[11px] text-muted tabular-nums">
                                    IMEIs: {{ $row->held_imeis->map(fn ($pu) => $pu->imei_1 ?: $pu->imei_2)->filter()->implode(', ') }}
                                </p>
                            @endif
                        </div>
                    @empty
                        <p class="py-6 text-center text-xs text-muted">No products currently in hand stock.</p>
                    @endforelse
                </div>

                <div class="mt-4 border-t border-line pt-3 flex items-center justify-between gap-2">
                    <a href="{{ route('dsrs.stock', $dsr) }}" class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-500 hover:text-brand-600">
                        <span>Open full Hand Stock &amp; movements</span>
                        <x-icon name="arrow-up-right" class="size-3.5" />
                    </a>
                    <a href="{{ route('dsrs.sales', $dsr) }}" class="text-xs font-semibold text-success hover:underline">
                        Record Sale &rarr;
                    </a>
                </div>
            </div>

            <div class="lg:col-span-7 p-5 sm:p-6">
                <div class="flex items-center justify-between gap-3 border-b border-line pb-4">
                    <div>
                        <h2 class="text-base font-bold text-ink">Recently Accepted Transfers</h2>
                        <p class="text-xs text-muted">Approved shipments posted to your hand stock</p>
                    </div>
                    <span class="text-xs font-semibold text-muted tabular-nums">
                        Last {{ ($receivedTransfers ?? collect())->count() }}
                    </span>
                </div>

                <div class="mt-4 divide-y divide-line">
                    @forelse(($receivedTransfers ?? collect()) as $accepted)
                        <div class="py-3.5 first:pt-0 last:pb-0 space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <a href="{{ route('stock-transfers.show', $accepted) }}" class="font-bold text-sm text-brand-500 hover:underline tabular-nums">{{ $accepted->reference_no }}</a>
                                    <x-status-badge status="received" label="Received" />
                                    @can('view', $accepted)
                                        <a href="{{ route('stock-transfers.print', $accepted) }}" target="_blank" rel="noopener"
                                           class="text-xs font-semibold text-muted hover:text-brand-500 hover:underline">
                                            Print invoice
                                        </a>
                                    @endcan
                                </div>
                                <span class="text-xs text-muted tabular-nums">
                                    {{ ($accepted->approved_at ?? $accepted->transfer_date)?->format('d M Y, h:i A') }}
                                </span>
                            </div>
                            <p class="text-xs text-muted">
                                From <strong class="text-ink">{{ $accepted->fromLocation?->name ?? 'Main Warehouse' }}</strong>
                                @if($accepted->approver)
                                    <span class="mx-1">·</span> Accepted by <strong class="text-ink">{{ $accepted->approver->name }}</strong>
                                @endif
                            </p>
                            <div class="divide-y divide-line/60 rounded-xl border border-line bg-soft/30 px-3">
                                @foreach($accepted->items as $acceptedItem)
                                    <div class="py-2 flex items-center justify-between gap-3 text-xs">
                                        <div class="min-w-0">
                                            <p class="font-semibold text-ink truncate">{{ $acceptedItem->unit?->displayName() ?? $acceptedItem->unit?->product?->name ?? 'Product' }}</p>
                                            @if($acceptedItem->productUnits->isNotEmpty())
                                                <p class="text-[11px] text-muted tabular-nums">
                                                    IMEIs: {{ $acceptedItem->productUnits->map(fn ($pu) => $pu->imei_1 ?: $pu->imei_2)->filter()->implode(', ') }}
                                                </p>
                                            @endif
                                        </div>
                                        <span class="shrink-0 font-bold text-success tabular-nums">
                                            {{ number_format($acceptedItem->receivedQty()) }} / {{ number_format($acceptedItem->dispatchedQty() > 0 ? $acceptedItem->dispatchedQty() : (int) $acceptedItem->quantity) }} {{ $acceptedItem->unit?->unit ?? 'Pcs' }}
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @empty
                        <p class="py-6 text-center text-xs text-muted">No accepted transfers recorded yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </section>
</div>
@endsection
