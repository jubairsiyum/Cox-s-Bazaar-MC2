@extends('layouts.app')

@section('title', ($dsr->user?->name ?? $dsr->dsr_no) . ' — Settlement')
@section('page_title', 'Settlement')

@section('content')
@php
    $hasVariance = $metrics['stock_variance_count'] > 0 || ($metrics['cash_variance'] !== null && (float) $metrics['cash_variance'] !== 0.0);
    $isEditable = in_array($settlement->status, ['draft', 'rejected', 'reopened'], true);
@endphp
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
                <span class="font-medium text-ink">Settlement</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <x-avatar :name="$dsr->user?->name ?? 'Rep'" size="md" />
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">
                    {{ $dsr->user?->name }} — Settlement
                </h1>
                <x-status-badge :status="$settlement->status" />
                <span class="inline-flex items-center rounded-full bg-soft px-3 py-1 text-xs font-semibold text-muted ring-1 ring-line">
                    {{ $dsr->settlement_frequency_label }} cadence
                </span>
            </div>
            <p class="mt-1.5 text-xs sm:text-sm text-muted">
                Period: <strong class="text-ink">{{ $from }}</strong> to <strong class="text-ink">{{ $to }}</strong> · Reconciliation only; stock and retailer dues are not reset.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a href="{{ route('dsrs.ledger', $dsr) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors">
                <x-svg.arrow-left class="size-4 text-muted" />
                <span>Back to workspace</span>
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
    @if(session('error'))
        <div x-data="{ show: true }" x-show="show" class="flex items-center justify-between gap-3 rounded-2xl border border-danger/30 bg-danger/10 px-4 py-3.5 text-sm font-medium text-danger">
            <div class="flex items-center gap-2.5"><x-icon name="alert-triangle" class="size-4 shrink-0" /><span>{{ session('error') }}</span></div>
            <button type="button" @click="show = false" class="cursor-pointer" aria-label="Dismiss">&times;</button>
        </div>
    @endif
    @if($errors->any())
        <div class="rounded-2xl border border-danger/30 bg-danger/10 p-4 text-sm text-danger">
            <ul class="list-disc list-inside space-y-0.5 text-xs sm:text-sm">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Single Consolidated Summary & Period Card --}}
    <section class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6 space-y-5">
        <div class="flex flex-col gap-3 border-b border-line pb-4 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">Settlement summary</h2>
                <p class="text-xs text-muted">Uses recorded stock issues, posted invoices, collections, and approved deposits.</p>
            </div>

            <form method="GET" class="flex flex-wrap items-end gap-2.5">
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-muted mb-1">From</label>
                    <input type="date" name="from" value="{{ $from }}" class="rounded-xl border border-line bg-surface px-3 py-1.5 text-xs sm:text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-muted mb-1">To</label>
                    <input type="date" name="to" value="{{ $to }}" class="rounded-xl border border-line bg-surface px-3 py-1.5 text-xs sm:text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                </div>
                <button type="submit" class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-brand-500 px-3.5 py-2 text-xs sm:text-sm font-semibold text-on-brand shadow-2xs hover:bg-brand-600 transition-colors cursor-pointer">
                    <x-icon name="search" class="size-3.5" />
                    <span>Recalculate settlement</span>
                </button>
            </form>
        </div>

        @php
            $settlementCards = [
                'issued_value' => 'Products Issued',
                'sold_value' => 'Sales Value',
                'collected_value' => 'Retailer Collections',
                'deposited_value' => 'Approved Deposits',
                'cash_reported_value' => 'Cash Reported',
                'cash_currently_held' => 'Cash Held',
                'opening_stock_value' => 'Opening Stock',
                'unsold_stock_value' => 'Expected Unsold',
                'total_retailer_due' => 'Retailer Due',
            ];
        @endphp
        <div class="grid gap-4 grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 text-sm">
            @foreach($settlementCards as $field => $label)
                <div class="rounded-2xl border border-line/70 bg-soft/30 px-3.5 py-3">
                    <span class="block text-[11px] font-semibold uppercase tracking-wider text-muted">{{ $label }}</span>
                    <strong class="mt-1 block text-base font-bold text-ink tabular-nums">
                        @bdt($metrics[$field] ?? $settlement->{$field})
                    </strong>
                </div>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border px-4 py-3 text-xs {{ $hasVariance ? 'border-danger/30 bg-danger/10' : 'border-line bg-soft/40' }}">
            <div class="flex flex-wrap items-center gap-3">
                <span>Status: <strong class="text-ink">{{ str($settlement->status)->replace('_', ' ')->title() }}</strong></span>
                @if($settlement->note)
                    <span class="text-muted">· Note: <strong class="text-ink">{{ $settlement->note }}</strong></span>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-2 font-semibold">
                <span class="inline-flex items-center rounded-full px-2.5 py-1 {{ $metrics['stock_variance_count'] > 0 ? 'bg-danger/15 text-danger' : 'bg-success/15 text-success' }} tabular-nums">
                    Stock discrepancies: {{ $metrics['stock_variance_count'] }}
                </span>
                <span class="inline-flex items-center rounded-full px-2.5 py-1 {{ $metrics['cash_variance'] !== null && (float) $metrics['cash_variance'] !== 0.0 ? 'bg-danger/15 text-danger' : 'bg-surface text-ink border border-line' }} tabular-nums">
                    Cash variance: {{ $metrics['cash_variance'] === null ? 'Not reported' : number_format((float) $metrics['cash_variance'], 2) }}
                </span>
            </div>
        </div>
    </section>

    {{-- Stock & Cash Reconciliation Card (with Workflow Actions) --}}
    <section class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
        <div class="border-b border-line p-5 sm:p-6">
            <h2 class="text-base sm:text-lg font-bold text-ink">Stock reconciliation by product</h2>
            <p class="mt-1 text-xs text-muted">Expected closing = opening + received − sold − returned to warehouse + customer returns − damaged.</p>
        </div>

        <form method="POST" action="{{ route('dsrs.settlement.reconcile', [$dsr, $settlement]) }}">
            @csrf
            <div class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                        <tr>
                            <th class="px-5 py-3.5">Product / SKU</th>
                            <th class="px-3 py-3.5 text-right">Opening</th>
                            <th class="px-3 py-3.5 text-right">Received</th>
                            <th class="px-3 py-3.5 text-right">Sold</th>
                            <th class="px-3 py-3.5 text-right">Returned</th>
                            <th class="px-3 py-3.5 text-right">Damage</th>
                            <th class="px-3 py-3.5 text-right">Expected</th>
                            <th class="px-4 py-3.5">Physical count</th>
                            <th class="px-5 py-3.5 text-right">Difference</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse($settlement->items as $item)
                            @php
                                $diff = $item->physical_quantity === null ? null : $item->physical_quantity - $item->expected_closing_quantity;
                            @endphp
                            <tr class="hover:bg-soft/40 transition-colors">
                                <td class="px-5 py-3.5 font-semibold text-ink">
                                    {{ $item->unit?->product?->name }}
                                    <span class="text-xs font-normal text-muted tabular-nums">#{{ $item->unit_id }}</span>
                                </td>
                                <td class="px-3 py-3.5 text-right tabular-nums text-muted">{{ $item->opening_quantity }}</td>
                                <td class="px-3 py-3.5 text-right tabular-nums text-muted">{{ $item->received_quantity }}</td>
                                <td class="px-3 py-3.5 text-right tabular-nums text-muted">{{ $item->sold_quantity }}</td>
                                <td class="px-3 py-3.5 text-right tabular-nums text-muted">{{ $item->returned_quantity }}</td>
                                <td class="px-3 py-3.5 text-right tabular-nums text-muted">{{ $item->damaged_quantity }}</td>
                                <td class="px-3 py-3.5 text-right font-bold tabular-nums text-ink">{{ $item->expected_closing_quantity }}</td>
                                <td class="px-4 py-3.5">
                                    <input type="number" min="0"
                                           name="physical[{{ $item->id }}]"
                                           value="{{ old('physical.'.$item->id, $item->physical_quantity) }}"
                                           @disabled(!$isEditable)
                                           class="w-24 rounded-xl border border-line bg-surface px-3 py-1.5 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 disabled:opacity-60">
                                </td>
                                <td class="px-5 py-3.5 text-right font-bold tabular-nums {{ $diff !== null && $diff !== 0 ? 'text-danger' : ($diff === 0 ? 'text-success' : 'text-muted') }}">
                                    {{ $diff === null ? '—' : ($diff > 0 ? '+' . $diff : $diff) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="px-5 py-10 text-center">
                                    <x-empty-state message="No stock movements in this settlement period." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($isEditable)
                <div class="flex flex-col gap-4 border-t border-line bg-soft/25 p-5 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                            Cash counted at settlement (৳)
                        </label>
                        <input type="number" name="cash_reported" min="0" step="0.01"
                               value="{{ old('cash_reported', $settlement->cash_reported_value) }}"
                               placeholder="0.00"
                               class="w-52 rounded-xl border border-line bg-surface px-3.5 py-2 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    </div>
                    <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-5 py-2.5 text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors cursor-pointer">
                        <x-icon name="check" class="size-4 text-brand-500" />
                        <span>Save physical count and cash reconciliation</span>
                    </button>
                </div>
            @endif
        </form>

        {{-- Workflow Actions Inline Footer --}}
        <div class="flex flex-col gap-4 border-t border-line p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
            <div>
                <h3 class="text-sm font-bold text-ink">Settlement workflow</h3>
                <p class="text-xs text-muted">Submit completed reconciliation for office review.</p>
            </div>

            <div class="flex flex-wrap items-center gap-3">
                @if(in_array($settlement->status, ['draft', 'rejected', 'reopened'], true) && (auth()->user()->isSuperAdmin() || auth()->user()->can('dsr.manage') || auth()->user()->can('dsr-settlements.manage') || auth()->id() === $dsr->user_id))
                    <form method="POST" action="{{ route('dsrs.settlement.submit', [$dsr, $settlement]) }}">
                        @csrf
                        <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                            <x-icon name="check" class="size-4" />
                            <span>Submit settlement for review</span>
                        </button>
                    </form>
                @endif

                @can('dsr-settlements.manage')
                    @if(in_array($settlement->status, ['submitted', 'under_review'], true))
                        @if($settlement->status === 'submitted')
                            <form method="POST" action="{{ route('dsrs.settlements.review', $settlement) }}">
                                @csrf
                                <input type="hidden" name="decision" value="under_review">
                                <button type="submit" class="btn-scale rounded-2xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors cursor-pointer">Mark under review</button>
                            </form>
                        @endif

                        <form method="POST" action="{{ route('dsrs.settlements.review', $settlement) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input type="hidden" name="decision" value="rejected">
                            <input type="text" name="note" placeholder="Reason for rejection" class="rounded-xl border border-line bg-surface px-3.5 py-2 text-sm text-ink shadow-2xs focus:border-danger focus:outline-hidden">
                            <button type="submit" class="btn-scale rounded-2xl border border-danger/30 bg-danger/10 px-4 py-2.5 text-sm font-semibold text-danger hover:bg-danger/20 transition-colors cursor-pointer">Reject</button>
                        </form>

                        <form method="POST" action="{{ route('dsrs.settlements.approve', $settlement) }}">
                            @csrf
                            <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-success px-5 py-2.5 text-sm font-semibold text-white shadow-sm hover:opacity-90 transition-opacity cursor-pointer">
                                <x-icon name="check" class="size-4" />
                                <span>Approve settlement</span>
                            </button>
                        </form>
                    @elseif($settlement->status === 'approved')
                        <form method="POST" action="{{ route('dsrs.settlements.reopen', $settlement) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input name="note" required placeholder="Reason to reopen" class="rounded-xl border border-line bg-surface px-3.5 py-2 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden">
                            <button type="submit" class="btn-scale rounded-2xl border border-warning/40 bg-warning/10 px-4 py-2.5 text-sm font-semibold text-warning hover:bg-warning/20 transition-colors cursor-pointer">Reopen for correction</button>
                        </form>
                    @endif
                @endcan
            </div>
        </div>
    </section>
</div>
@endsection
