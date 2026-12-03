@extends('layouts.app')

@section('title', $retailer->retailer_code . ' — Retailer')
@section('page_title', 'Retailer Details')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <nav class="mb-2 flex items-center gap-1.5 text-xs text-muted" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <a href="{{ route('retailers.index') }}" class="hover:text-brand-500 transition-colors">Retailer Directory</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">{{ $retailer->retailer_code }}</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <x-avatar :name="$retailer->customer?->name ?? $retailer->retailer_code" size="md" />
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">{{ $retailer->customer?->name }}</h1>
                <x-status-badge :status="$retailer->status" />
                <span class="inline-flex items-center rounded-full px-2.5 py-1 text-xs font-semibold {{ $retailer->customer?->is_provisional ? 'bg-warning/15 text-warning' : 'bg-brand-500/10 text-brand-500' }}">
                    {{ $retailer->customer?->is_provisional ? 'Provisional' : 'Verified' }}
                </span>
            </div>
            <p class="mt-1.5 text-xs sm:text-sm text-muted">
                {{ $retailer->retailer_code }} · Linked customer account <strong class="text-ink">{{ $retailer->customer?->customer_id }}</strong>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a href="{{ route('retailers.ledger', $retailer) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors">
                <x-icon name="taxes" class="size-4 text-brand-500" />
                <span>Retailer Due Ledger</span>
            </a>
            @can('update', $retailer)
                <a href="{{ route('retailers.edit', $retailer) }}"
                   class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                    <span>Edit retailer</span>
                </a>
            @endcan
            <a href="{{ route('retailers.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors">
                <x-svg.arrow-left class="size-4 text-muted" />
                <span>Back</span>
            </a>
        </div>
    </div>

    {{-- Alerts --}}
    @if(session('success'))
        <div x-data="{ show: true }" x-show="show" class="flex items-center justify-between gap-3 rounded-2xl border border-success/30 bg-success/10 px-4 py-3.5 text-sm font-medium text-success">
            <div class="flex items-center gap-2.5"><x-icon name="check" class="size-4 shrink-0" /><span>{{ session('success') }}</span></div>
            <button type="button" @click="show = false" class="cursor-pointer" aria-label="Dismiss">&times;</button>
        </div>
    @endif

    {{-- Profile & Accounting Link --}}
    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-3xl border border-line bg-surface p-6 shadow-card lg:col-span-2">
            <div class="flex items-center gap-3 border-b border-line pb-4">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="store" class="size-5" />
                </div>
                <div>
                    <h2 class="text-base font-bold text-ink">Retailer profile</h2>
                    <p class="text-xs text-muted">Contact details, territory notes, and operational state.</p>
                </div>
            </div>

            <dl class="mt-5 grid gap-5 sm:grid-cols-2 text-sm">
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Mobile</dt>
                    <dd class="mt-1 font-semibold text-ink tabular-nums">{{ $retailer->customer?->mobile ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Email</dt>
                    <dd class="mt-1 font-semibold text-ink">{{ $retailer->customer?->email ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Location / City</dt>
                    <dd class="mt-1 font-semibold text-ink">{{ $retailer->customer?->city ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Status</dt>
                    <dd class="mt-1 font-semibold text-ink">{{ ucfirst($retailer->status) }}</dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Address</dt>
                    <dd class="mt-1 font-semibold text-ink">{{ $retailer->customer?->address ?: '—' }}</dd>
                </div>
                <div class="sm:col-span-2">
                    <dt class="text-xs font-semibold uppercase tracking-wider text-muted">Route note</dt>
                    <dd class="mt-1 font-semibold text-ink">{{ $retailer->route_note ?: '—' }}</dd>
                </div>
            </dl>
        </section>

        <section class="flex flex-col justify-between rounded-3xl border border-line bg-surface p-6 shadow-card">
            <div>
                <div class="flex items-center gap-3 border-b border-line pb-4">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                        <x-icon name="wallet" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-ink">Accounting link</h2>
                        <p class="text-xs text-muted">Customer master reference</p>
                    </div>
                </div>

                <p class="mt-4 text-sm text-muted">Invoices, collections, and outstanding balances remain on the linked accounting customer record.</p>
                @if($retailer->customer)
                    <div class="mt-4 rounded-2xl border border-line bg-soft/35 p-4 text-xs space-y-1">
                        <p class="text-muted">Customer Code</p>
                        <p class="text-sm font-bold text-ink tabular-nums">{{ $retailer->customer->customer_id }}</p>
                    </div>
                @endif
            </div>

            <div class="mt-5 flex flex-col gap-2">
                <a href="{{ route('retailers.ledger', $retailer) }}"
                   class="btn-scale inline-flex items-center justify-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs font-semibold text-on-brand hover:bg-brand-600 transition-colors">
                    <span>View Due Ledger</span>
                    <x-icon name="arrow-up-right" class="size-3.5" />
                </a>
                @if($retailer->customer && auth()->user()->can('customers.manage'))
                    <a href="{{ route('customers.edit', $retailer->customer) }}"
                       class="btn-scale inline-flex items-center justify-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs font-semibold text-ink hover:bg-soft transition-colors">
                        <span>Open customer account</span>
                        <x-icon name="arrow-up-right" class="size-3.5" />
                    </a>
                @endif
            </div>
        </section>
    </div>

    {{-- Route Assignments --}}
    <section class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
        <div class="border-b border-line p-5 sm:p-6">
            <h2 class="text-base sm:text-lg font-bold text-ink">Route assignments</h2>
            <p class="text-xs text-muted">Field representatives assigned to visit this retailer.</p>
        </div>

        <div class="divide-y divide-line">
            @forelse($retailer->assignments as $assignment)
                <div class="flex flex-col gap-2 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="flex items-center gap-3">
                        <x-avatar :name="$assignment->dsr?->user?->name ?? 'Rep'" size="sm" />
                        <div>
                            <p class="text-sm font-semibold text-ink">{{ $assignment->dsr?->user?->name ?? 'Representative' }}</p>
                            <p class="text-xs text-muted">{{ $assignment->dsr?->dsr_no }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2.5 text-xs">
                        <x-status-badge :status="$assignment->active ? 'active' : 'inactive'" />
                        <span class="text-muted tabular-nums">Assigned {{ $assignment->assigned_from?->format('d M Y') }}</span>
                    </div>
                </div>
            @empty
                <div class="p-8 text-center">
                    <x-empty-state message="No route assignments yet." />
                </div>
            @endforelse
        </div>
    </section>
</div>
@endsection
