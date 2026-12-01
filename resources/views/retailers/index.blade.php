@extends('layouts.app')

@section('title', 'Retailer Directory — '.config('app.name'))
@section('page_title', 'Retailer Directory')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <nav class="mb-2 flex items-center gap-1.5 text-xs text-muted" aria-label="Breadcrumb"><a href="{{ route('dashboard') }}" class="hover:text-brand-500">Home</a><span>/</span><span>Field Sales</span><span>/</span><span class="font-medium text-ink">Retailer Directory</span></nav>
            <div class="flex flex-wrap items-center gap-3"><h1 class="text-2xl font-bold tracking-tight text-ink sm:text-3xl">Retailer Directory</h1><span class="rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500">{{ number_format($retailers->total()) }} retailers</span></div>
            <p class="mt-1 text-sm text-muted">Field-facing route identities backed by the accounting customer master. Assignments are suggestions, not sales restrictions.</p>
        </div>
        <a href="{{ route('customers.create') }}" class="btn-scale inline-flex items-center justify-center rounded-2xl bg-brand-500 px-4 py-2.5 text-sm font-semibold text-on-brand">+ New accounting party</a>
    </div>

    <div class="rounded-3xl border border-line bg-surface p-4 shadow-card sm:p-5">
        <form class="grid gap-3 md:grid-cols-[1fr_180px_auto]" method="GET"><input name="search" value="{{ request('search') }}" placeholder="Search shop, code, mobile or location" class="rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm"><select name="type" class="rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm"><option value="">All retailer types</option><option value="verified" @selected(request('type') === 'verified')>Verified</option><option value="provisional" @selected(request('type') === 'provisional')>Provisional</option></select><button class="rounded-xl bg-ink px-4 py-2.5 text-sm font-semibold text-white">Filter</button></form>
    </div>

    <div class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card"><div class="overflow-x-auto"><table class="min-w-full text-left text-sm"><thead class="border-b border-line bg-soft/60 text-[11px] uppercase tracking-wider text-muted"><tr><th class="px-5 py-3">Retailer</th><th class="px-5 py-3">Contact</th><th class="px-5 py-3">Location</th><th class="px-5 py-3">Status</th><th class="px-5 py-3">Route assignments</th></tr></thead><tbody class="divide-y divide-line">@forelse($retailers as $retailer)<tr class="hover:bg-soft/40"><td class="px-5 py-4"><p class="font-semibold text-ink">{{ $retailer->customer?->name }}</p><p class="text-xs text-muted">{{ $retailer->retailer_code }}</p></td><td class="px-5 py-4 text-muted">{{ $retailer->customer?->mobile ?: '—' }}</td><td class="px-5 py-4 text-muted">{{ $retailer->customer?->city ?: ($retailer->customer?->address ?: '—') }}</td><td class="px-5 py-4"><span class="rounded-full px-2.5 py-1 text-[11px] font-semibold {{ $retailer->customer?->is_provisional ? 'bg-warning/10 text-warning' : 'bg-success/10 text-success' }}">{{ $retailer->customer?->is_provisional ? 'Provisional' : 'Verified' }}</span></td><td class="px-5 py-4 text-muted">{{ $retailer->active_route_count }} active {{ Str::plural('route', $retailer->active_route_count) }}</td></tr>@empty<tr><td colspan="5" class="px-5 py-12 text-center text-sm text-muted">No active retailers match your filters.</td></tr>@endforelse</tbody></table></div><div class="border-t border-line px-5 py-4">{{ $retailers->links() }}</div></div>
</div>
@endsection
