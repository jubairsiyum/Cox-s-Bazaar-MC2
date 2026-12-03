@extends('layouts.app')

@section('title', 'Representative Settlement Review — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Settlement Review')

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
                <span class="font-medium text-ink">Settlement Review</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Daily / Weekly Settlement Review</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                    {{ number_format($settlements->total()) }} {{ Str::plural('settlement', $settlements->total()) }}
                </span>
            </div>
            <p class="mt-1 text-xs sm:text-sm text-muted">Review stock, due, cash custody, deposits, physical counts, and discrepancies. Approvals never recreate sales or collections.</p>
        </div>

        <a href="{{ route('dsrs.index') }}"
           class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors shrink-0">
            <x-svg.arrow-left class="size-4 text-muted" />
            <span>Back to DSR Dashboard</span>
        </a>
    </div>

    {{-- Alerts --}}
    @if(session('success'))
        <div x-data="{ show: true }" x-show="show" class="flex items-center justify-between gap-3 rounded-2xl border border-success/30 bg-success/10 px-4 py-3.5 text-sm font-medium text-success">
            <div class="flex items-center gap-2.5"><x-icon name="check" class="size-4 shrink-0" /><span>{{ session('success') }}</span></div>
            <button type="button" @click="show = false" class="cursor-pointer" aria-label="Dismiss">&times;</button>
        </div>
    @endif

    {{-- Filter Bar --}}
    <div class="rounded-3xl border border-line bg-surface p-4 shadow-card sm:p-5">
        <form method="GET" class="grid gap-3 md:grid-cols-[1fr_200px_auto]">
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-muted">
                    <x-icon name="search" class="size-4" />
                </span>
                <input name="search" value="{{ request('search') }}" placeholder="Search representative name or ID..."
                       class="w-full rounded-xl border border-line bg-surface pl-10 pr-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>
            <div>
                <select name="status" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    <option value="">Awaiting review</option>
                    @foreach(['submitted','under_review','approved','rejected','reopened'] as $option)
                        <option value="{{ $option }}" @selected(request('status') === $option)>{{ str($option)->replace('_',' ')->title() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-center gap-2">
                <button type="submit" class="btn-scale rounded-xl bg-brand-500 px-5 py-2.5 text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">Filter</button>
                @if(request()->filled('search') || request()->filled('status'))
                    <a href="{{ route('dsrs.settlements.queue') }}" class="rounded-xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-muted hover:text-ink transition-colors">Reset</a>
                @endif
            </div>
        </form>
    </div>

    {{-- Settlements Table --}}
    <div class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-5 py-3.5">Representative</th>
                        <th class="px-4 py-3.5">Cadence / Period</th>
                        <th class="px-4 py-3.5 text-right">Sales</th>
                        <th class="px-4 py-3.5 text-right">Collections</th>
                        <th class="px-4 py-3.5 text-right">Deposits</th>
                        <th class="px-4 py-3.5 text-right">Cash Held</th>
                        <th class="px-4 py-3.5">Status</th>
                        <th class="px-5 py-3.5 text-right">Review</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse($settlements as $settlement)
                        <tr class="hover:bg-soft/40 transition-colors">
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <x-avatar :name="$settlement->dsr?->user?->name ?? 'Rep'" size="sm" />
                                    <div>
                                        <span class="font-semibold text-ink">{{ $settlement->dsr?->user?->name }}</span>
                                        <p class="text-xs text-muted">{{ $settlement->dsr?->dsr_no }} · {{ strtoupper($settlement->dsr?->representative_type ?? '') }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-4">
                                <span class="font-medium text-ink">{{ $settlement->dsr?->settlement_frequency_label }}</span>
                                <p class="text-xs text-muted tabular-nums">{{ $settlement->period_from?->format('d M Y') }} – {{ $settlement->period_to?->format('d M Y') }}</p>
                            </td>
                            <td class="px-4 py-4 text-right font-semibold text-ink tabular-nums">@bdt($settlement->sold_value)</td>
                            <td class="px-4 py-4 text-right font-semibold text-success tabular-nums">@bdt($settlement->collected_value)</td>
                            <td class="px-4 py-4 text-right font-semibold text-ink tabular-nums">@bdt($settlement->deposited_value)</td>
                            <td class="px-4 py-4 text-right font-semibold text-warning tabular-nums">@bdt($settlement->cash_held_value)</td>
                            <td class="px-4 py-4"><x-status-badge :status="$settlement->status" /></td>
                            <td class="px-5 py-4 text-right">
                                <a class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-brand-500 px-3.5 py-2 text-xs font-semibold text-on-brand hover:bg-brand-600 transition-colors"
                                   href="{{ route('dsrs.settlement', [$settlement->dsr, 'from' => $settlement->period_from?->toDateString(), 'to' => $settlement->period_to?->toDateString()]) }}">
                                    <span>Open review</span>
                                    <x-icon name="arrow-up-right" class="size-3.5" />
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-12 text-center">
                                <x-empty-state message="No settlements match these filters." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($settlements->hasPages())
            <div class="border-t border-line px-5 py-4">
                <x-pagination :paginator="$settlements" />
            </div>
        @endif
    </div>
</div>
@endsection
