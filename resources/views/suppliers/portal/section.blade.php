@extends('layouts.app')

@section('title', $sectionMeta['label'] . ' — ' . $supplier->name . ' — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', $sectionMeta['label'])

@section('content')
@php
    $isSupplierPortal = auth()->user()?->isSupplierPortalUser();
    $canRecordPayments = ! $isSupplierPortal && (auth()->user()?->can('supplier-payments.manage') || auth()->user()?->can('finance.manage'));
@endphp

<div class="space-y-6">

    {{-- Supplier Portal Header & Section Navigation --}}
    <div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div class="min-w-0">
                <nav class="flex items-center gap-1.5 text-xs text-muted mb-2.5" aria-label="Breadcrumb">
                    <a href="{{ route('suppliers.my-profile') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                        <x-icon name="dashboard" class="size-3.5" />
                        <span>Home</span>
                    </a>
                    <span class="text-muted/60">/</span>
                    <a href="{{ route('suppliers.my-profile.section', 'details') }}" class="hover:text-brand-500 transition-colors truncate max-w-[180px] sm:max-w-none">{{ $supplier->name }}</a>
                    <span class="text-muted/60">/</span>
                    <span class="font-medium text-ink">{{ $sectionMeta['label'] }}</span>
                </nav>

                <div class="flex items-center gap-3 flex-wrap">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 font-bold text-base ring-1 ring-brand-500/20 uppercase">
                        {{ mb_substr($supplier->name, 0, 2) }}
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">{{ $sectionMeta['label'] }}</h1>
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                                {{ $supplier->supplier_id }}
                            </span>
                            <x-status-badge :status="$supplier->status" />
                        </div>
                        <p class="text-xs sm:text-sm text-muted mt-1">{{ $sectionMeta['description'] }}</p>
                    </div>
                </div>
            </div>

            @if($isSupplierPortal)
                <div class="flex items-center gap-2 flex-wrap shrink-0">
                    @if($section !== 'requests')
                        <a href="{{ route('suppliers.my-profile.section', 'requests') }}"
                           class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 hover:bg-brand-600 px-4 py-2.5 text-xs font-semibold text-on-brand shadow-sm transition-colors">
                            <x-icon name="chat" class="size-4" />
                            <span>Request Payment</span>
                        </a>
                    @endif
                    @if($section !== 'orders')
                        <a href="{{ route('suppliers.my-profile.section', 'orders') }}"
                           class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface hover:bg-soft px-4 py-2.5 text-xs font-semibold text-ink transition-colors">
                            <x-icon name="truck" class="size-4 text-muted" />
                            <span>View Orders</span>
                        </a>
                    @endif
                </div>
            @endif
        </div>

        {{-- Quick Section Tab Strip --}}
        <div class="mt-5 pt-4 border-t border-line flex items-center gap-1.5 overflow-x-auto no-scrollbar" role="tablist" aria-label="Supplier portal sections">
            @foreach(\App\Services\SupplierProfileData::SECTIONS as $tabKey => $tabMeta)
                @php $isActiveTab = $section === $tabKey; @endphp
                <a href="{{ route('suppliers.my-profile.section', $tabKey) }}"
                   class="inline-flex items-center gap-2 rounded-2xl px-3.5 py-2 text-xs font-semibold whitespace-nowrap transition-all {{ $isActiveTab ? 'bg-brand-500 text-on-brand shadow-sm' : 'text-muted hover:bg-soft hover:text-ink' }}"
                   @if($isActiveTab) aria-current="page" @endif>
                    <span class="size-4 shrink-0 flex items-center justify-center">
                        {!! \App\Helpers\MenuHelper::getIconSvg('supplier-' . $tabKey) !!}
                    </span>
                    <span>{{ $tabMeta['label'] }}</span>
                </a>
            @endforeach
        </div>
    </div>

    @if($section === 'details')
        @include('suppliers.partials.summary')
    @endif

    @include('suppliers.partials.' . $sectionMeta['partial'])

    @if($section === 'details' && $isSupplierPortal)
        @include('suppliers.partials.change-password')
    @endif
</div>
@endsection
