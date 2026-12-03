@extends('layouts.app')

@section('title', 'Representative Deposit Approvals — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Deposit Approvals')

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
                <span class="font-medium text-ink">Deposit Approvals</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Representative Office Deposits</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                    {{ number_format($deposits->total()) }} {{ Str::plural('deposit', $deposits->total()) }}
                </span>
            </div>
            <p class="mt-1 text-xs sm:text-sm text-muted">Approving a deposit transfers cash custody into the selected office account; it is not recorded as income.</p>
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
    @if(session('error'))
        <div x-data="{ show: true }" x-show="show" class="flex items-center justify-between gap-3 rounded-2xl border border-danger/30 bg-danger/10 px-4 py-3.5 text-sm font-medium text-danger">
            <div class="flex items-center gap-2.5"><x-icon name="alert-triangle" class="size-4 shrink-0" /><span>{{ session('error') }}</span></div>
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
                <input name="search" value="{{ request('search') }}" placeholder="Search deposit reference or representative..."
                       class="w-full rounded-xl border border-line bg-surface pl-10 pr-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>
            <div>
                <select name="status" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    <option value="">Pending approvals</option>
                    @foreach(['pending','approved','rejected'] as $option)
                        <option value="{{ $option }}" @selected(request('status') === $option)>{{ ucfirst($option) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-center gap-2">
                <button type="submit" class="btn-scale rounded-xl bg-brand-500 px-5 py-2.5 text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">Filter</button>
                @if(request()->filled('search') || request()->filled('status'))
                    <a href="{{ route('dsrs.deposits.queue') }}" class="rounded-xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-muted hover:text-ink transition-colors">Reset</a>
                @endif
            </div>
        </form>
    </div>

    {{-- Deposits Table --}}
    <div class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-5 py-3.5">Date / Reference</th>
                        <th class="px-4 py-3.5">Representative</th>
                        <th class="px-4 py-3.5">Destination Account</th>
                        <th class="px-4 py-3.5 text-right">Amount</th>
                        <th class="px-4 py-3.5">Status</th>
                        <th class="px-5 py-3.5 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse($deposits as $deposit)
                        <tr class="hover:bg-soft/40 transition-colors">
                            <td class="px-5 py-4">
                                <span class="font-semibold text-ink tabular-nums">{{ $deposit->reference_no }}</span>
                                <p class="text-xs text-muted tabular-nums">{{ $deposit->deposit_date?->format('d M Y H:i') }}</p>
                            </td>
                            <td class="px-4 py-4">
                                <div class="flex items-center gap-3">
                                    <x-avatar :name="$deposit->dsr?->user?->name ?? 'Rep'" size="sm" />
                                    <div>
                                        <a href="{{ $deposit->dsr ? route('dsrs.ledger', $deposit->dsr) : '#' }}" class="font-semibold text-ink hover:text-brand-500 transition-colors">
                                            {{ $deposit->dsr?->user?->name }}
                                        </a>
                                        <p class="text-xs text-muted">{{ $deposit->dsr?->dsr_no }} · {{ strtoupper($deposit->dsr?->representative_type ?? '') }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-4 font-medium text-ink">{{ $deposit->account?->name }}</td>
                            <td class="px-4 py-4 text-right font-bold text-ink tabular-nums">@bdt($deposit->amount)</td>
                            <td class="px-4 py-4"><x-status-badge :status="$deposit->status" /></td>
                            <td class="px-5 py-4 text-right">
                                @if($deposit->status === 'pending')
                                    <form method="POST" action="{{ route('dsrs.deposits.approve', $deposit) }}" onsubmit="return confirm('Approve this custody transfer into the office account?');" class="inline-block">
                                        @csrf
                                        <button type="submit" class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-success px-3.5 py-2 text-xs font-semibold text-white shadow-2xs hover:opacity-90 transition-opacity cursor-pointer">
                                            <x-icon name="check" class="size-3.5" />
                                            <span>Approve deposit</span>
                                        </button>
                                    </form>
                                @else
                                    <span class="text-xs text-muted">{{ $deposit->approved_by ? 'Approved' : '—' }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center">
                                <x-empty-state message="No representative deposits match these filters." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($deposits->hasPages())
            <div class="border-t border-line px-5 py-4">
                <x-pagination :paginator="$deposits" />
            </div>
        @endif
    </div>
</div>
@endsection
