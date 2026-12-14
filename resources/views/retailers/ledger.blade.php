@extends('layouts.app')

@section('title', 'Retailer Due Ledger — ' . $retailer->retailer_code)
@section('page_title', 'Retailer Due Ledger')

@section('content')
<div class="space-y-6">
    {{-- Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <nav class="mb-2 flex items-center gap-1.5 text-xs text-muted print:hidden" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <a href="{{ route('retailers.index') }}" class="hover:text-brand-500 transition-colors">Retailer Directory</a>
                <span class="text-muted/60">/</span>
                <a href="{{ route('retailers.show', $retailer) }}" class="hover:text-brand-500 transition-colors">{{ $retailer->retailer_code }}</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Due Ledger</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <x-avatar :name="$retailer->customer?->name ?? $retailer->retailer_code" size="md" />
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">{{ $retailer->customer?->name }} — Due Ledger</h1>
            </div>
            <p class="mt-1.5 text-xs sm:text-sm text-muted">{{ $retailer->retailer_code }} · Statement period {{ $from }} to {{ $to }}</p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 print:hidden shrink-0">
            <a href="{{ route('retailers.ledger.single-export', ['retailer' => $retailer, 'from' => $from, 'to' => $to]) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:border-brand-500/40 hover:text-brand-500 hover:bg-soft transition-colors">
                <svg class="size-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                </svg>
                <span>Export CSV</span>
            </a>
            <a href="{{ route('retailers.ledger.export', ['from' => $from, 'to' => $to]) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-brand-500/30 bg-brand-500/10 px-4 py-2.5 text-xs sm:text-sm font-semibold text-brand-600 hover:bg-brand-500 hover:text-on-brand transition-colors">
                <svg class="size-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                </svg>
                <span>All Retailers Ledger CSV</span>
            </a>
            <button type="button" onclick="window.print()"
                    class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors cursor-pointer">
                <span>Print Statement</span>
            </button>
            <a href="{{ route('retailers.show', $retailer) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                <span>Retailer details</span>
            </a>
        </div>
    </div>

    {{-- Date Filter --}}
    <div class="rounded-3xl border border-line bg-surface p-4 shadow-card sm:p-5 print:hidden">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-muted mb-1.5">From</label>
                <input type="date" name="from" value="{{ $from }}" class="rounded-xl border border-line bg-surface px-3.5 py-2 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-muted mb-1.5">To</label>
                <input type="date" name="to" value="{{ $to }}" class="rounded-xl border border-line bg-surface px-3.5 py-2 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>
            <button type="submit" class="btn-scale rounded-xl bg-brand-500 px-5 py-2.5 text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">Apply</button>
        </form>
    </div>

    {{-- Summary Strip --}}
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card flex items-start justify-between gap-3">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wider text-muted">Opening due</p>
                <strong class="mt-1.5 block text-2xl font-bold text-ink tabular-nums">@bdt($openingDue)</strong>
            </div>
            <span class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-soft text-muted ring-1 ring-line">
                <x-icon name="wallet" class="size-5" />
            </span>
        </div>

        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card flex items-start justify-between gap-3">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wider text-muted">Closing due</p>
                <strong class="mt-1.5 block text-2xl font-bold tabular-nums {{ (float) $balance > 0 ? 'text-danger' : 'text-success' }}">@bdt($balance)</strong>
            </div>
            <span class="flex size-10 shrink-0 items-center justify-center rounded-2xl ring-1 {{ (float) $balance > 0 ? 'bg-danger/10 text-danger ring-danger/20' : 'bg-success/10 text-success ring-success/20' }}">
                <x-icon name="taxes" class="size-5" />
            </span>
        </div>

        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card flex items-start justify-between gap-3">
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wider text-muted">Statement period</p>
                <strong class="mt-1.5 block text-base font-bold text-ink tabular-nums">{{ $from }} — {{ $to }}</strong>
                <p class="mt-1 text-xs text-muted">{{ $transactions->count() }} {{ Str::plural('entry', $transactions->count()) }}</p>
            </div>
            <span class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                <x-icon name="trend-up" class="size-5" />
            </span>
        </div>
    </div>

    {{-- Ledger Table --}}
    <div class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-5 py-3.5">Date</th>
                        <th class="px-4 py-3.5">Type</th>
                        <th class="px-4 py-3.5">Reference</th>
                        <th class="px-4 py-3.5">Representative</th>
                        <th class="px-4 py-3.5 text-right">Debit</th>
                        <th class="px-4 py-3.5 text-right">Credit</th>
                        <th class="px-5 py-3.5 text-right">Balance</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    <tr class="bg-soft/30">
                        <td class="px-5 py-3.5 text-muted tabular-nums">{{ $from }}</td>
                        <td class="px-4 py-3.5"><span class="inline-flex rounded-full bg-soft px-2.5 py-0.5 text-xs font-semibold text-ink">Opening</span></td>
                        <td class="px-4 py-3.5 text-muted">—</td>
                        <td class="px-4 py-3.5 text-muted">—</td>
                        <td class="px-4 py-3.5 text-right text-muted">—</td>
                        <td class="px-4 py-3.5 text-right text-muted">—</td>
                        <td class="px-5 py-3.5 text-right font-bold text-ink tabular-nums">@bdt($openingDue)</td>
                    </tr>
                    @forelse($transactions as $transaction)
                        <tr class="hover:bg-soft/40 transition-colors">
                            <td class="whitespace-nowrap px-5 py-3.5 text-muted tabular-nums">{{ $transaction['date']?->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-3.5">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $transaction['type'] === 'Sale' ? 'bg-brand-500/10 text-brand-500' : 'bg-success/10 text-success' }}">
                                    {{ $transaction['type'] }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 font-semibold text-ink tabular-nums">{{ $transaction['reference'] }}</td>
                            <td class="px-4 py-3.5 text-muted">{{ $transaction['representative'] ?: '—' }}</td>
                            <td class="px-4 py-3.5 text-right font-medium text-ink tabular-nums">@bdt($transaction['debit'])</td>
                            <td class="px-4 py-3.5 text-right font-medium text-success tabular-nums">@bdt($transaction['credit'])</td>
                            <td class="px-5 py-3.5 text-right font-bold text-ink tabular-nums">@bdt($transaction['balance'])</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center">
                                <x-empty-state message="No ledger activity in this date range." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                <tfoot class="border-t border-line bg-soft/30 font-bold">
                    <tr>
                        <td colspan="6" class="px-5 py-3.5 text-right text-ink">Closing due</td>
                        <td class="px-5 py-3.5 text-right tabular-nums {{ (float) $balance > 0 ? 'text-danger' : 'text-success' }}">@bdt($balance)</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>
@endsection
