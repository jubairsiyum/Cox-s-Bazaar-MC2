@extends('layouts.app')

@php
    $sectionMeta = match ($section) {
        'sales' => ['title' => 'Record Sale', 'subtitle' => 'Select a retailer, add products sold, and post a field invoice.', 'icon' => 'cart'],
        'collections' => ['title' => 'Record Collection', 'subtitle' => 'Allocate retailer payments across outstanding field invoices.', 'icon' => 'payments'],
        'retailer' => ['title' => 'New Retailer', 'subtitle' => 'Onboard a provisional retailer encountered during today’s route.', 'icon' => 'store'],
        'stock' => ['title' => 'Hand Stock', 'subtitle' => 'Inspect held inventory, record warehouse issues, or request stock returns.', 'icon' => 'box'],
        'deposit' => ['title' => 'Cash Deposit', 'subtitle' => 'Transfer collected cash custody to an active office cash or bank account.', 'icon' => 'wallet'],
        default => ['title' => 'Operation', 'subtitle' => 'Field representative operation.', 'icon' => 'drivers'],
    };

    $tabs = array_values(array_filter([
        auth()->user()->can('dsr-sales.manage') ? ['key' => 'sales', 'label' => 'Record Sale', 'route' => route('dsrs.sales', $dsr), 'icon' => 'cart'] : null,
        auth()->user()->can('dsr-sales.manage') ? ['key' => 'collections', 'label' => 'Collection', 'route' => route('dsrs.collections', $dsr), 'icon' => 'payments'] : null,
        auth()->user()->can('dsr-sales.manage') ? ['key' => 'retailer', 'label' => 'New Retailer', 'route' => route('dsrs.retailers.create', $dsr), 'icon' => 'store'] : null,
        ($dsr->isDsr() || $dsr->isSr()) && (auth()->user()->can('inventory.view') || auth()->user()->can('dsr.view')) ? ['key' => 'stock', 'label' => 'Hand Stock', 'route' => route('dsrs.stock', $dsr), 'icon' => 'box'] : null,
        ($dsr->isDsr() || $dsr->isSr()) && (auth()->user()->can('dsr-deposits.submit') || auth()->user()->can('dsr-settlements.manage')) ? ['key' => 'deposit', 'label' => 'Cash Deposit', 'route' => route('dsrs.deposits', $dsr), 'icon' => 'wallet'] : null,
    ]));
@endphp

@section('title', $sectionMeta['title'] . ' — ' . ($dsr->user?->name ?? $dsr->dsr_no))
@section('page_title', $sectionMeta['title'])

@section('content')
<div class="mx-auto max-w-6xl space-y-6">
    {{-- Header --}}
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
                <a href="{{ route('dsrs.ledger', $dsr) }}" class="hover:text-brand-500 transition-colors">{{ $dsr->dsr_no }}</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">{{ $sectionMeta['title'] }}</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <x-avatar :name="$dsr->user?->name ?? 'Rep'" size="md" />
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">
                    {{ $dsr->user?->name }} — {{ $sectionMeta['title'] }}
                </h1>
                <span class="inline-flex items-center rounded-full bg-brand-500/10 px-3 py-1 text-xs font-bold uppercase tracking-wider text-brand-500 ring-1 ring-brand-500/20">
                    {{ strtoupper($dsr->representative_type ?? 'dsr') }} · {{ $dsr->dsr_no }}
                </span>
            </div>
            <p class="mt-1.5 text-xs sm:text-sm text-muted">{{ $sectionMeta['subtitle'] }}</p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a href="{{ route('dsrs.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors">
                <x-svg.arrow-left class="size-4 text-muted" />
                <span>Dashboard</span>
            </a>
            <a href="{{ route('dsrs.settlement', $dsr) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors">
                <x-icon name="taxes" class="size-4 text-muted" />
                <span>Settlement</span>
            </a>
            <a href="{{ route('dsrs.ledger', $dsr) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                <span>Full workspace</span>
                <x-icon name="arrow-up-right" class="size-4" />
            </a>
        </div>
    </div>

    {{-- Operation Switcher Pills --}}
    @if(count($tabs) > 1)
        <nav class="flex flex-wrap items-center gap-2 rounded-2xl border border-line bg-surface p-2 shadow-2xs" aria-label="Field operation sections">
            @foreach($tabs as $tab)
                @php $isCurrent = $section === $tab['key']; @endphp
                <a href="{{ $tab['route'] }}"
                   class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors {{ $isCurrent ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:bg-soft hover:text-ink' }}">
                    <x-icon :name="$tab['icon']" class="size-4" />
                    <span>{{ $tab['label'] }}</span>
                </a>
            @endforeach
        </nav>
    @endif

    {{-- Flash & Validation Alerts --}}
    @if(session('success'))
        <div x-data="{ show: true }" x-show="show" class="flex items-center justify-between gap-3 rounded-2xl border border-success/30 bg-success/10 px-4 py-3.5 text-sm font-medium text-success">
            <div class="flex items-center gap-2.5">
                <x-icon name="check" class="size-4 shrink-0" />
                <span>{{ session('success') }}</span>
            </div>
            <button type="button" @click="show = false" class="text-success/80 hover:text-success cursor-pointer" aria-label="Dismiss">&times;</button>
        </div>
    @endif
    @if(session('error'))
        <div x-data="{ show: true }" x-show="show" class="flex items-center justify-between gap-3 rounded-2xl border border-danger/30 bg-danger/10 px-4 py-3.5 text-sm font-medium text-danger">
            <div class="flex items-center gap-2.5">
                <x-icon name="alert-triangle" class="size-4 shrink-0" />
                <span>{{ session('error') }}</span>
            </div>
            <button type="button" @click="show = false" class="text-danger/80 hover:text-danger cursor-pointer" aria-label="Dismiss">&times;</button>
        </div>
    @endif
    @if($errors->any())
        <div class="rounded-2xl border border-danger/30 bg-danger/10 p-4 text-sm text-danger">
            <div class="flex items-start gap-3">
                <x-icon name="alert-triangle" class="size-5 shrink-0 mt-0.5" />
                <div>
                    <strong class="font-bold">Please correct the operation:</strong>
                    <ul class="mt-1 list-disc list-inside space-y-0.5 text-xs sm:text-sm">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    {{-- Active Operation View --}}
    @if($section === 'sales')
        @include('dsr.partials.sale-form')
    @elseif($section === 'collections')
        @include('dsr.partials.collection-form')
    @elseif($section === 'retailer')
        @include('dsr.partials.retailer-form')
    @elseif($section === 'stock')
        @include('dsr.partials.stock-form')
    @elseif($section === 'deposit')
        @include('dsr.partials.deposit-form')
    @endif
</div>
@endsection
