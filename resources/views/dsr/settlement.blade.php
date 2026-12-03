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

    {{-- Period Filter --}}
    <div class="rounded-3xl border border-line bg-surface p-4 shadow-card sm:p-5">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-muted mb-1.5">From</label>
                <input type="date" name="from" value="{{ $from }}" class="rounded-xl border border-line bg-surface px-3.5 py-2 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-muted mb-1.5">To</label>
                <input type="date" name="to" value="{{ $to }}" class="rounded-xl border border-line bg-surface px-3.5 py-2 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>
            <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-xl bg-brand-500 px-4 py-2.5 text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                <x-icon name="search" class="size-4" />
                <span>Recalculate settlement</span>
            </button>
        </form>
    </div>

    {{-- Financial & Stock KPI Strip --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @php
            $settlementCards = [
                'issued_value' => ['label' => 'Products Issued', 'icon' => 'truck', 'tone' => 'text-brand-500 bg-brand-500/10 ring-brand-500/20'],
                'sold_value' => ['label' => 'Sales Value', 'icon' => 'cart', 'tone' => 'text-brand-500 bg-brand-500/10 ring-brand-500/20'],
                'collected_value' => ['label' => 'Retailer Collections', 'icon' => 'payments', 'tone' => 'text-success bg-success/10 ring-success/20'],
                'deposited_value' => ['label' => 'Approved Office Deposits', 'icon' => 'check', 'tone' => 'text-success bg-success/10 ring-success/20'],
                'cash_reported_value' => ['label' => 'Cash Reported by Rep', 'icon' => 'wallet', 'tone' => 'text-ink bg-soft ring-line'],
                'cash_currently_held' => ['label' => 'Cash Currently Held', 'icon' => 'wallet', 'tone' => 'text-warning bg-warning/10 ring-warning/20'],
                'opening_stock_value' => ['label' => 'Opening Stock Value', 'icon' => 'box', 'tone' => 'text-muted bg-soft ring-line'],
                'unsold_stock_value' => ['label' => 'Expected Unsold Stock', 'icon' => 'box', 'tone' => 'text-brand-500 bg-soft ring-brand-500/20'],
                'total_retailer_due' => ['label' => 'Outstanding Retailer Due', 'icon' => 'alert-triangle', 'tone' => 'text-danger bg-danger/10 ring-danger/20'],
            ];
        @endphp
        @foreach($settlementCards as $field => $meta)
            <div class="rounded-3xl border border-line bg-surface p-4 sm:p-5 shadow-card flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">{{ $meta['label'] }}</span>
                    <strong class="mt-1.5 block text-xl font-bold text-ink tabular-nums">
                        @bdt($metrics[$field] ?? $settlement->{$field})
                    </strong>
                </div>
                <span class="flex size-10 shrink-0 items-center justify-center rounded-2xl ring-1 {{ $meta['tone'] }}">
                    <x-icon :name="$meta['icon']" class="size-4.5" />
                </span>
            </div>
        @endforeach
    </div>

    {{-- Status & Variance Banner --}}
    <div class="rounded-3xl border p-5 shadow-card {{ $hasVariance ? 'border-danger/30 bg-danger/10' : 'border-brand-500/25 bg-surface' }}">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div class="space-y-1 text-sm">
                <div class="flex items-center gap-2 flex-wrap">
                    <strong class="text-ink">Settlement status:</strong>
                    <span class="font-bold text-ink">{{ str($settlement->status)->replace('_', ' ')->title() }}</span>
                </div>
                <p class="text-xs sm:text-sm text-muted">
                    Uses recorded stock issues, posted invoices, collections, and approved deposits. It does not reset retailer dues or hand stock.
                </p>
                @if($settlement->note)
                    <p class="text-xs font-medium text-ink">Note: {{ $settlement->note }}</p>
                @endif
            </div>
            <div class="flex flex-wrap gap-2 shrink-0 text-xs font-semibold">
                <span class="inline-flex items-center rounded-full px-3 py-1.5 {{ $metrics['stock_variance_count'] > 0 ? 'bg-danger/15 text-danger' : 'bg-success/15 text-success' }} tabular-nums">
                    Stock discrepancies: {{ $metrics['stock_variance_count'] }}
                </span>
                <span class="inline-flex items-center rounded-full px-3 py-1.5 {{ $metrics['cash_variance'] !== null && (float) $metrics['cash_variance'] !== 0.0 ? 'bg-danger/15 text-danger' : 'bg-soft text-ink border border-line' }} tabular-nums">
                    Cash variance: {{ $metrics['cash_variance'] === null ? 'Not reported' : number_format((float) $metrics['cash_variance'], 2) }}
                </span>
            </div>
        </div>
    </div>

    {{-- Stock Reconciliation Table --}}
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
    </section>

    {{-- Workflow Actions Card --}}
    <section class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6">
        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-base font-bold text-ink">Settlement Workflow Actions</h2>
                <p class="text-xs text-muted">Submit completed reconciliation for office review or approve/reopen as finance control.</p>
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
