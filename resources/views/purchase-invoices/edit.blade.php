@extends('layouts.app')

@section('title', 'Edit Purchase Receipt ' . $order->reference_no . ' — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Purchase Invoices')

@section('content')
<div class="space-y-6">
    {{-- Executive Breadcrumb Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <nav class="flex items-center gap-1.5 text-xs text-muted mb-2" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <span class="text-muted">Purchasing</span>
                <span class="text-muted/60">/</span>
                <a href="{{ route('purchase-invoices.index') }}" class="hover:text-brand-500 transition-colors">Purchase Invoices</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Edit {{ $order->reference_no }}</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Edit Purchase Receipt</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-bold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                    {{ $order->reference_no }}
                </span>
                @include('purchase-invoices.partials.consolidated-status', ['order' => $order])
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">
                Update the receipt details, tax, or attached document. Products are locked once a receipt has been saved.
            </p>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap shrink-0">
            <a href="{{ route('purchase-invoices.show', $order) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                <x-svg.eye class="size-4" />
                <span>View Invoice</span>
            </a>
            <a href="{{ route('purchase-invoices.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-muted shadow-2xs hover:bg-soft hover:text-ink transition-colors">
                <x-svg.arrow-left class="size-4" />
                <span>Back to Purchase Invoices</span>
            </a>
        </div>
    </div>

    <form method="POST" action="{{ route('purchase-invoices.update', $order) }}" enctype="multipart/form-data">
        @csrf
        @method('PATCH')

        @include('purchase-orders._form', [
            'order' => $order,
            'suppliers' => $suppliers,
            'locations' => $locations,
            'items' => $items,
            'brands' => $brands,
            'itemsEditable' => false,
        ])
    </form>
</div>
@endsection
