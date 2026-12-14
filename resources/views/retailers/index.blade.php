@extends('layouts.app')

@section('title', 'Retailer Directory — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Retailer Directory')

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
                <span class="text-muted">Parties</span>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Retailer Directory</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Retailer Directory</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                    <span class="size-1.5 rounded-full bg-brand-500"></span>
                    {{ number_format($retailers->total()) }} {{ Str::plural('retailer', $retailers->total()) }}
                </span>
            </div>
            <p class="mt-1 text-xs sm:text-sm text-muted">Field-facing route identities backed by the accounting customer master. Assignments are guidance, not sales restrictions.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            @if(request()->filled('search') || request()->filled('type') || request()->filled('status'))
                <a href="{{ route('retailers.index') }}"
                   class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-line bg-surface px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-muted hover:text-ink hover:bg-soft transition-colors">
                    Reset
                </a>
            @endif
            <a href="{{ route('retailers.ledger.export', array_filter(request()->only(['search', 'type', 'status']))) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:border-brand-500/40 hover:text-brand-500 hover:bg-soft transition-colors">
                <svg class="size-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                </svg>
                <span>Export All Ledgers CSV</span>
            </a>
            @can('create', App\Models\Customer::class)
                <a href="{{ route('retailers.create') }}"
                   class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                    <x-icon name="plus" class="size-4" />
                    <span>New Retailer</span>
                </a>
            @endcan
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

    {{-- Search & Filters --}}
    <div class="rounded-3xl border border-line bg-surface p-4 shadow-card sm:p-5">
        <form class="grid gap-3 md:grid-cols-[1fr_180px_160px_auto]" method="GET">
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-muted">
                    <x-icon name="search" class="size-4" />
                </span>
                <input name="search" value="{{ request('search') }}" placeholder="Search shop, code, mobile or location..."
                       class="w-full rounded-xl border border-line bg-surface pl-10 pr-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>
            <div>
                <select name="type" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    <option value="">All retailer types</option>
                    <option value="verified" @selected(request('type') === 'verified')>Verified</option>
                    <option value="provisional" @selected(request('type') === 'provisional')>Provisional</option>
                </select>
            </div>
            <div>
                <select name="status" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    <option value="">All statuses</option>
                    <option value="active" @selected(request('status') === 'active')>Active</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-scale rounded-xl bg-brand-500 px-5 py-2.5 text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">Filter</button>
        </form>
    </div>

    {{-- Retailers Table --}}
    <div class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-5 py-3.5">Retailer</th>
                        <th class="px-4 py-3.5">Contact</th>
                        <th class="px-4 py-3.5">Location</th>
                        <th class="px-4 py-3.5">Status</th>
                        <th class="px-4 py-3.5 text-right">Routes</th>
                        <th class="px-5 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse($retailers as $retailer)
                        <tr class="hover:bg-soft/40 transition-colors">
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <x-avatar :name="$retailer->customer?->name ?? $retailer->retailer_code" size="md" />
                                    <div class="min-w-0">
                                        <a href="{{ route('retailers.show', $retailer) }}" class="block truncate font-semibold text-ink hover:text-brand-500 transition-colors">
                                            {{ $retailer->customer?->name }}
                                        </a>
                                        <p class="text-xs text-muted tabular-nums">{{ $retailer->retailer_code }}</p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-4 text-muted tabular-nums">{{ $retailer->customer?->mobile ?: '—' }}</td>
                            <td class="px-4 py-4 text-muted">{{ $retailer->customer?->city ?: ($retailer->customer?->address ?: '—') }}</td>
                            <td class="px-4 py-4">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <x-status-badge :status="$retailer->status" />
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $retailer->customer?->is_provisional ? 'bg-warning/15 text-warning' : 'bg-brand-500/10 text-brand-500' }}">
                                        {{ $retailer->customer?->is_provisional ? 'Provisional' : 'Verified' }}
                                    </span>
                                </div>
                            </td>
                            <td class="px-4 py-4 text-right font-semibold text-ink tabular-nums">{{ $retailer->active_route_count }} active</td>
                            <td class="px-5 py-4 text-right">
                                <div class="inline-flex flex-wrap items-center justify-end gap-2">
                                    <a href="{{ route('retailers.ledger', $retailer) }}" class="rounded-xl border border-line bg-surface px-2.5 py-1.5 text-xs font-semibold text-ink hover:bg-soft transition-colors">Ledger</a>
                                    <a href="{{ route('retailers.show', $retailer) }}" class="rounded-xl border border-line bg-surface px-2.5 py-1.5 text-xs font-semibold text-ink hover:bg-soft transition-colors">View</a>
                                    @can('update', $retailer)
                                        <a href="{{ route('retailers.edit', $retailer) }}" class="rounded-xl bg-brand-500/10 px-2.5 py-1.5 text-xs font-semibold text-brand-500 hover:bg-brand-500/20 transition-colors">Edit</a>
                                        <form method="POST" action="{{ route('retailers.toggle-status', $retailer) }}" class="inline-block">
                                            @csrf
                                            <button type="submit" class="rounded-xl border border-line bg-surface px-2.5 py-1.5 text-xs font-semibold text-muted hover:text-ink hover:bg-soft transition-colors cursor-pointer">
                                                {{ $retailer->status === 'active' ? 'Deactivate' : 'Activate' }}
                                            </button>
                                        </form>
                                    @endcan
                                    @if($retailer->active_route_count === 0)
                                        @can('delete', $retailer)
                                            <form method="POST" action="{{ route('retailers.destroy', $retailer) }}" onsubmit="return confirm('Delete this retailer profile? The accounting customer will remain.');" class="inline-block">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="rounded-xl bg-danger/10 px-2.5 py-1.5 text-xs font-semibold text-danger hover:bg-danger/20 transition-colors cursor-pointer">Delete</button>
                                            </form>
                                        @endcan
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-12 text-center">
                                <x-empty-state message="No retailers match your filters." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($retailers->hasPages())
            <div class="border-t border-line px-5 py-4">
                <x-pagination :paginator="$retailers" />
            </div>
        @endif
    </div>
</div>
@endsection
