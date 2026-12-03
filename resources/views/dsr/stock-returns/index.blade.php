@extends('layouts.app')

@section('title', 'Stock Return Approvals — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Stock Return Approvals')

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
                <span class="font-medium text-ink">Stock Return Approvals</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Representative Stock Returns</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                    {{ number_format($returns->total()) }} {{ Str::plural('request', $returns->total()) }}
                </span>
            </div>
            <p class="mt-1 text-xs sm:text-sm text-muted">Confirm physical receipt before returned quantities restore Main Warehouse inventory.</p>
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
                <input name="search" value="{{ request('search') }}" placeholder="Search return reference or representative..."
                       class="w-full rounded-xl border border-line bg-surface pl-10 pr-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>
            <div>
                <select name="status" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    <option value="">All statuses</option>
                    @foreach(['pending','approved','rejected'] as $option)
                        <option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-center gap-2">
                <button type="submit" class="btn-scale rounded-xl bg-brand-500 px-5 py-2.5 text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">Filter</button>
                @if(request()->filled('search') || request()->filled('status'))
                    <a href="{{ route('dsrs.stock-returns.index') }}" class="rounded-xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-muted hover:text-ink transition-colors">Reset</a>
                @endif
            </div>
        </form>
    </div>

    {{-- Stock Return Cards --}}
    <div class="space-y-4">
        @forelse($returns as $stockReturn)
            <article class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6">
                <div class="flex flex-col gap-3 border-b border-line pb-4 sm:flex-row sm:items-start sm:justify-between">
                    <div class="flex items-start gap-3">
                        <x-avatar :name="$stockReturn->representative?->user?->name ?? 'Rep'" size="md" />
                        <div>
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="text-xs font-bold uppercase tracking-wider text-brand-500 tabular-nums">{{ $stockReturn->return_no }}</span>
                                <span class="text-xs text-muted">· {{ $stockReturn->requested_at?->format('d M Y H:i') }}</span>
                            </div>
                            <h2 class="mt-0.5 text-base sm:text-lg font-bold text-ink">
                                {{ $stockReturn->representative?->user?->name }}
                                <span class="text-xs font-semibold uppercase text-muted">({{ strtoupper($stockReturn->representative?->representative_type ?? '') }})</span>
                            </h2>
                            <p class="text-xs sm:text-sm text-muted">
                                Destination: <strong class="text-ink">{{ $stockReturn->location?->name ?? 'Main Warehouse' }}</strong> · Requested by {{ $stockReturn->requester?->name ?? 'Representative' }}
                            </p>
                        </div>
                    </div>

                    <x-status-badge :status="$stockReturn->status" />
                </div>

                <div class="mt-4 overflow-x-auto rounded-2xl border border-line">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted border-b border-line">
                            <tr>
                                <th class="px-4 py-2.5">Product / SKU</th>
                                <th class="px-4 py-2.5 text-right">Requested</th>
                                <th class="px-4 py-2.5 text-right">Warehouse Received</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach($stockReturn->items as $item)
                                <tr>
                                    <td class="px-4 py-2.5 font-medium text-ink">{{ $item->unit?->product?->name }} <span class="text-xs text-muted">#{{ $item->unit_id }}</span></td>
                                    <td class="px-4 py-2.5 text-right font-semibold text-ink tabular-nums">{{ $item->quantity }}</td>
                                    <td class="px-4 py-2.5 text-right font-semibold tabular-nums {{ $item->approved_quantity !== null ? 'text-success' : 'text-muted' }}">{{ $item->approved_quantity ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($stockReturn->note)
                    <p class="mt-3 text-xs sm:text-sm text-muted"><strong class="text-ink">Note:</strong> {{ $stockReturn->note }}</p>
                @endif
                @if($stockReturn->rejection_reason)
                    <p class="mt-2 rounded-xl border border-danger/20 bg-danger/10 px-3 py-2 text-xs sm:text-sm text-danger"><strong>Rejected:</strong> {{ $stockReturn->rejection_reason }}</p>
                @endif

                @if($stockReturn->status === 'pending')
                    <div class="mt-4 flex flex-col gap-3 border-t border-line pt-4 sm:flex-row sm:items-center sm:justify-between">
                        <form method="POST" action="{{ route('dsrs.stock-returns.approve', $stockReturn) }}" onsubmit="return confirm('Confirm physical receipt of these quantities into Main Warehouse stock?');">
                            @csrf
                            <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-success px-4 py-2.5 text-xs sm:text-sm font-semibold text-white shadow-2xs hover:opacity-90 transition-opacity cursor-pointer">
                                <x-icon name="check" class="size-4" />
                                <span>Confirm receipt &amp; return to stock</span>
                            </button>
                        </form>

                        <form method="POST" action="{{ route('dsrs.stock-returns.reject', $stockReturn) }}" class="flex flex-wrap items-center gap-2">
                            @csrf
                            <input name="rejection_reason" required placeholder="Reason for rejection" class="rounded-xl border border-line bg-surface px-3.5 py-2 text-sm text-ink shadow-2xs focus:border-danger focus:outline-hidden">
                            <button type="submit" class="btn-scale rounded-2xl border border-danger/30 bg-danger/10 px-4 py-2 text-xs sm:text-sm font-semibold text-danger hover:bg-danger/20 transition-colors cursor-pointer">Reject request</button>
                        </form>
                    </div>
                @endif
            </article>
        @empty
            <div class="rounded-3xl border border-line bg-surface p-12 text-center shadow-card">
                <x-empty-state message="No stock return requests match the selected filters." />
            </div>
        @endforelse
    </div>

    @if($returns->hasPages())
        <div class="rounded-3xl border border-line bg-surface px-5 py-4 shadow-card">
            <x-pagination :paginator="$returns" />
        </div>
    @endif
</div>
@endsection
