@extends('layouts.app')

@section('title', 'DSR Finance Ledger — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'DSR Finance Ledger')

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
                <a href="{{ route('dsrs.index') }}" class="hover:text-brand-500 transition-colors">Field Operations</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">DSR Finance</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">DSR Finance Ledger</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                    {{ number_format($rows->count()) }} {{ Str::plural('representative', $rows->count()) }}
                </span>
            </div>
            <p class="mt-1 text-xs sm:text-sm text-muted">
                Collections, cash custody, deposits, representative due, retailer due, and product accountability in one auditable view.
            </p>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap shrink-0">
            <a href="{{ route('dsrs.finance.export', array_filter(['from' => $from, 'to' => $to])) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:border-brand-500/40 hover:text-brand-500 hover:bg-soft transition-colors">
                <svg class="size-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                </svg>
                <span>Export CSV</span>
            </a>
            <a href="{{ route('dsrs.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors shrink-0">
                <x-svg.arrow-left class="size-4 text-muted" />
                <span>Back to DSR Operations</span>
            </a>
        </div>
    </div>

    {{-- Date Filter --}}
    <div class="rounded-3xl border border-line bg-surface p-4 shadow-card sm:p-5">
        <form method="GET" action="{{ route('dsrs.finance.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[200px_200px_auto]">
            <div>
                <label for="from" class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wider text-muted">From date</label>
                <input type="date" id="from" name="from" value="{{ $from }}"
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>
            <div>
                <label for="to" class="mb-1.5 block text-[11px] font-semibold uppercase tracking-wider text-muted">To date</label>
                <input type="date" id="to" name="to" value="{{ $to }}"
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="btn-scale rounded-xl bg-brand-500 px-5 py-2.5 text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">Apply</button>
                @if(filled($from) || filled($to))
                    <a href="{{ route('dsrs.finance.index') }}" class="rounded-xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-muted hover:text-ink transition-colors">Reset</a>
                @endif
            </div>
        </form>
    </div>

    {{-- KPI Cards --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Total Collected</span>
            <p class="mt-1.5 text-2xl font-bold tracking-tight text-ink tabular-nums">@bdt($totals['collected_total'])</p>
            <p class="mt-2 text-xs text-muted">Cash field collections</p>
        </div>
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Approved Deposits</span>
            <p class="mt-1.5 text-2xl font-bold tracking-tight text-success tabular-nums">@bdt($totals['deposited_total'])</p>
            <p class="mt-2 text-xs text-muted">
                Pending: <strong class="text-warning tabular-nums">@bdt($totals['deposited_pending'])</strong>
            </p>
        </div>
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Cash in Hand</span>
            <p class="mt-1.5 text-2xl font-bold tracking-tight text-ink tabular-nums">@bdt($totals['cash_in_hand'])</p>
            <p class="mt-2 text-xs text-muted">Representative custody ledger</p>
        </div>
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">DSR Due</span>
            <p class="mt-1.5 text-2xl font-bold tracking-tight {{ (float) $totals['due_balance'] > 0 ? 'text-danger' : 'text-ink' }} tabular-nums">@bdt($totals['due_balance'])</p>
            <p class="mt-2 text-xs text-muted">Owed to the office</p>
        </div>
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Retailer Due</span>
            <p class="mt-1.5 text-2xl font-bold tracking-tight {{ (float) $totals['retailer_due'] > 0 ? 'text-warning' : 'text-ink' }} tabular-nums">@bdt($totals['retailer_due'])</p>
            <p class="mt-2 text-xs text-muted">From posted field invoices</p>
        </div>
    </div>

    {{-- Representatives Table --}}
    <div class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
        <div class="flex flex-col gap-2 border-b border-line px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-sm sm:text-base font-bold text-ink">Representative Finance Overview</h2>
                <p class="text-xs text-muted">Cash, due, deposit, and product balances per SR / DSR.</p>
            </div>
            <div class="flex items-center gap-3 text-xs font-semibold text-muted">
                <span>Sales: <strong class="text-ink tabular-nums">@bdt($totals['sales_total'])</strong></span>
                <span>Sold: <strong class="text-ink tabular-nums">{{ number_format($totals['products_sold_units']) }} units</strong></span>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-5 py-3.5">Representative</th>
                        <th class="px-4 py-3.5">Territory</th>
                        <th class="px-4 py-3.5 text-right">Collected</th>
                        <th class="px-4 py-3.5 text-right">Deposited</th>
                        <th class="px-4 py-3.5 text-right">Cash in Hand</th>
                        <th class="px-4 py-3.5 text-right">DSR Due</th>
                        <th class="px-4 py-3.5 text-right">Retailer Due</th>
                        <th class="px-4 py-3.5 text-right">Products Sold</th>
                        <th class="px-4 py-3.5 text-right">Products Held</th>
                        <th class="px-5 py-3.5 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse($rows as $row)
                        <tr class="hover:bg-soft/40 transition-colors">
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <x-avatar :name="$row['name']" size="sm" />
                                    <div class="min-w-0">
                                        <a href="{{ route('dsrs.finance.show', $row['profile']) }}" class="font-semibold text-ink hover:text-brand-500 transition-colors">
                                            {{ $row['name'] }}
                                        </a>
                                        <p class="text-xs text-muted">
                                            {{ $row['dsr_no'] }} · {{ strtoupper($row['representative_type']) }}
                                            <span class="ml-1 inline-flex items-center rounded-full bg-soft px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-muted">{{ $row['status'] }}</span>
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-4 text-muted">{{ $row['territory'] ?: '—' }}</td>
                            <td class="px-4 py-4 text-right font-semibold text-ink tabular-nums">
                                @bdt($row['collected_total'])
                                <p class="text-[11px] font-normal text-muted">{{ number_format($row['collected_count']) }} entries</p>
                            </td>
                            <td class="px-4 py-4 text-right font-semibold text-success tabular-nums">
                                @bdt($row['deposited_total'])
                                @if((float) $row['deposited_pending'] > 0)
                                    <p class="text-[11px] font-normal text-warning">+@bdt($row['deposited_pending']) pending</p>
                                @endif
                            </td>
                            <td class="px-4 py-4 text-right font-semibold text-ink tabular-nums">@bdt($row['cash_in_hand'])</td>
                            <td class="px-4 py-4 text-right font-semibold {{ (float) $row['due_balance'] > 0 ? 'text-danger' : 'text-ink' }} tabular-nums">@bdt($row['due_balance'])</td>
                            <td class="px-4 py-4 text-right font-semibold {{ (float) $row['retailer_due'] > 0 ? 'text-warning' : 'text-ink' }} tabular-nums">@bdt($row['retailer_due'])</td>
                            <td class="px-4 py-4 text-right text-ink tabular-nums">{{ number_format($row['products_sold_units']) }} <span class="text-xs text-muted">units</span></td>
                            <td class="px-4 py-4 text-right text-ink tabular-nums">
                                {{ number_format($row['products_held_units']) }} <span class="text-xs text-muted">units</span>
                                <p class="text-[11px] text-muted">@bdt($row['products_held_value'])</p>
                            </td>
                            <td class="px-5 py-4 text-right">
                                <a href="{{ route('dsrs.finance.show', $row['profile']) }}"
                                   class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3.5 py-2 text-xs font-semibold text-ink shadow-2xs hover:bg-soft hover:border-brand-500/40 transition-colors">
                                    <span>Open ledger</span>
                                    <x-icon name="arrow-up-right" class="size-3.5 text-muted" />
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-5 py-12 text-center">
                                <x-empty-state message="No representatives match these filters." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
