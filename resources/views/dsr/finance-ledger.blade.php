@extends('layouts.app')

@section('title', 'Finance Ledger — ' . ($dsr->dsr_no ?? 'Representative'))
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
                <a href="{{ route('dsrs.finance.index') }}" class="hover:text-brand-500 transition-colors">DSR Finance</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">{{ $dsr->dsr_no }}</span>
            </nav>

            <div class="flex items-center gap-3">
                <x-avatar :name="$dsr->user?->name ?? 'Representative'" size="md" />
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">{{ $dsr->user?->name ?? 'Representative' }}</h1>
                        <span class="inline-flex items-center rounded-full bg-brand-500/10 px-2.5 py-0.5 text-xs font-bold uppercase tracking-wider text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                            {{ strtoupper($dsr->representative_type ?? 'dsr') }} · {{ $dsr->dsr_no }}
                        </span>
                        <x-status-badge :status="$dsr->status" />
                    </div>
                    <p class="mt-1 text-xs sm:text-sm text-muted">
                        @if($dsr->territory)
                            Territory: <strong class="text-ink">{{ $dsr->territory }}</strong> ·
                        @endif
                        {{ $dsr->settlement_frequency_label }} settlement
                    </p>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a href="{{ route('dsrs.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors">
                <x-svg.arrow-left class="size-4 text-muted" />
                <span>DSR Operations</span>
            </a>
            <a href="{{ route('dsrs.ledger', $dsr) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors">
                <span>Workspace</span>
            </a>
            <a href="{{ route('dsrs.settlement', $dsr) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                <span>Settlement</span>
                <x-icon name="arrow-up-right" class="size-4" />
            </a>
        </div>
    </div>

    {{-- Date Filter --}}
    <div class="rounded-3xl border border-line bg-surface p-4 shadow-card sm:p-5">
        <form method="GET" action="{{ route('dsrs.finance.show', $dsr) }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[200px_200px_auto]">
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
                    <a href="{{ route('dsrs.finance.show', $dsr) }}" class="rounded-xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-muted hover:text-ink transition-colors">Reset</a>
                @endif
            </div>
        </form>
    </div>

    {{-- KPI Cards --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Collected</span>
            <p class="mt-1.5 text-2xl font-bold tracking-tight text-ink tabular-nums">@bdt($summary['collected_total'])</p>
            <p class="mt-2 text-xs text-muted">{{ number_format($summary['collected_count']) }} collections · cash @bdt($summary['cash_collected'])</p>
        </div>
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Cash Deposited</span>
            <p class="mt-1.5 text-2xl font-bold tracking-tight text-success tabular-nums">@bdt($summary['deposited_total'])</p>
            <p class="mt-2 text-xs text-muted">Pending: <strong class="text-warning tabular-nums">@bdt($summary['deposited_pending'])</strong></p>
        </div>
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Cash in Hand</span>
            <p class="mt-1.5 text-2xl font-bold tracking-tight text-ink tabular-nums">@bdt($summary['cash_in_hand'])</p>
            <p class="mt-2 text-xs text-muted">Available: <strong class="text-ink tabular-nums">@bdt($summary['available_cash'])</strong></p>
        </div>
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">DSR Due</span>
            <p class="mt-1.5 text-2xl font-bold tracking-tight {{ (float) $summary['due_balance'] > 0 ? 'text-danger' : 'text-ink' }} tabular-nums">@bdt($summary['due_balance'])</p>
            <p class="mt-2 text-xs text-muted">Owed to the office</p>
        </div>
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Retailer Due</span>
            <p class="mt-1.5 text-2xl font-bold tracking-tight {{ (float) $summary['retailer_due'] > 0 ? 'text-warning' : 'text-ink' }} tabular-nums">@bdt($summary['retailer_due'])</p>
            <p class="mt-2 text-xs text-muted">From posted field invoices</p>
        </div>
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Sales Value</span>
            <p class="mt-1.5 text-2xl font-bold tracking-tight text-ink tabular-nums">@bdt($summary['sales_total'])</p>
            <p class="mt-2 text-xs text-muted">{{ number_format($summary['sales_count']) }} posted invoices</p>
        </div>
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Products Sold</span>
            <p class="mt-1.5 text-2xl font-bold tracking-tight text-ink tabular-nums">{{ number_format($summary['products_sold_units']) }} <span class="text-sm font-semibold text-muted">units</span></p>
            <p class="mt-2 text-xs text-muted">Received: {{ number_format($summary['stock_received_units']) }} units</p>
        </div>
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Products Held</span>
            <p class="mt-1.5 text-2xl font-bold tracking-tight text-ink tabular-nums">{{ number_format($summary['products_held_units']) }} <span class="text-sm font-semibold text-muted">units</span></p>
            <p class="mt-2 text-xs text-muted">Stock value: <strong class="text-ink tabular-nums">@bdt($summary['products_held_value'])</strong></p>
        </div>
    </div>

    {{-- Money & Activity Ledger --}}
    <div class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
        <div class="flex flex-col gap-2 border-b border-line px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h2 class="text-sm sm:text-base font-bold text-ink">Money &amp; Activity Ledger</h2>
                <p class="text-xs text-muted">Newest first. Collections, deposits, due movements, field sales, and stock movements in one timeline.</p>
            </div>
            <span class="inline-flex items-center rounded-full bg-soft px-3 py-1 text-xs font-semibold text-muted tabular-nums">
                {{ number_format(count($rows)) }} {{ Str::plural('entry', count($rows)) }}
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-5 py-3.5">Date</th>
                        <th class="px-4 py-3.5">Type</th>
                        <th class="px-4 py-3.5">Reference</th>
                        <th class="px-4 py-3.5">Description</th>
                        <th class="px-4 py-3.5 text-right">Cash In</th>
                        <th class="px-4 py-3.5 text-right">Cash Out</th>
                        <th class="px-4 py-3.5 text-right">Due Change</th>
                        <th class="px-4 py-3.5 text-right">Running Cash</th>
                        <th class="px-4 py-3.5 text-right">Running Due</th>
                        <th class="px-5 py-3.5 text-right">Qty / Value</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse($rows as $row)
                        @php
                            $tone = match ($row['type']) {
                                'collection', 'due_settlement' => 'badge-success',
                                'deposit' => 'badge-info',
                                'due_carry_forward', 'due_adjustment' => 'badge-warning',
                                'sale' => 'badge-info',
                                default => 'badge-neutral',
                            };
                        @endphp
                        <tr class="hover:bg-soft/40 transition-colors">
                            <td class="px-5 py-4 whitespace-nowrap">
                                <span class="font-semibold text-ink tabular-nums">{{ $row['date']?->format('d M Y') ?? '—' }}</span>
                                <p class="text-xs text-muted tabular-nums">{{ $row['date']?->format('H:i') ?? '' }}</p>
                            </td>
                            <td class="px-4 py-4 whitespace-nowrap">
                                <span class="badge {{ $tone }}">{{ $row['type_label'] }}</span>
                            </td>
                            <td class="px-4 py-4">
                                @if($row['reference'])
                                    @if($row['url'])
                                        <a href="{{ $row['url'] }}" class="font-semibold text-brand-500 hover:underline tabular-nums">{{ $row['reference'] }}</a>
                                    @else
                                        <span class="font-semibold text-ink tabular-nums">{{ $row['reference'] }}</span>
                                    @endif
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-4 text-muted">{{ $row['description'] }}</td>
                            <td class="px-4 py-4 text-right font-semibold tabular-nums {{ (float) $row['debit'] > 0 ? 'text-success' : 'text-muted' }}">
                                {{ (float) $row['debit'] > 0 ? \App\Helpers\Money::format($row['debit']) : '—' }}
                            </td>
                            <td class="px-4 py-4 text-right font-semibold text-muted tabular-nums">
                                {{ (float) $row['credit'] > 0 ? \App\Helpers\Money::format($row['credit']) : '—' }}
                            </td>
                            <td class="px-4 py-4 text-right font-semibold tabular-nums {{ (float) $row['due_change'] > 0 ? 'text-danger' : ((float) $row['due_change'] < 0 ? 'text-success' : 'text-muted') }}">
                                {{ (float) $row['due_change'] !== 0.0 ? ((float) $row['due_change'] > 0 ? '+' : '').\App\Helpers\Money::format($row['due_change']) : '—' }}
                            </td>
                            <td class="px-4 py-4 text-right font-semibold text-ink tabular-nums">@bdt($row['running_cash'])</td>
                            <td class="px-4 py-4 text-right font-semibold tabular-nums {{ (float) $row['running_due'] > 0 ? 'text-danger' : 'text-muted' }}">@bdt($row['running_due'])</td>
                            <td class="px-5 py-4 text-right">
                                @if($row['quantity'] !== null)
                                    <span class="font-semibold text-ink tabular-nums">{{ number_format($row['quantity']) }} units</span>
                                    @if($row['value'] !== null)
                                        <p class="text-[11px] text-muted tabular-nums">@bdt($row['value'])</p>
                                    @endif
                                @elseif($row['value'] !== null)
                                    <span class="font-semibold text-ink tabular-nums">@bdt($row['value'])</span>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-5 py-12 text-center">
                                <x-empty-state message="No ledger entries match this representative or date range." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Legend --}}
    <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
        <h2 class="text-sm font-bold text-ink">How to read this ledger</h2>
        <ul class="mt-2 grid gap-1.5 text-xs text-muted sm:grid-cols-2">
            <li>Collections increase cash in hand (cash in).</li>
            <li>Approved deposits reduce cash in hand and settle any representative due; pending deposits are shown but not yet deducted from cash.</li>
            <li>Undeposited cash on a partial deposit is carried forward to representative due automatically.</li>
            <li>Running cash and due balances accumulate across the selected date window, newest entries first.</li>
        </ul>
    </div>
</div>
@endsection
