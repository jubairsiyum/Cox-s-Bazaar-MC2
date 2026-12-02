@extends('layouts.app')

@section('content')
<div class="p-6 space-y-6">
    @if(session('success'))<div class="rounded-xl border border-success/30 bg-success/10 p-4 text-sm text-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="rounded-xl border border-danger/30 bg-danger/10 p-4 text-sm text-danger">{{ session('error') }}</div>@endif
    @if(!$hasRepresentativeProfile && !auth()->user()->can('dsr.manage'))<div class="rounded-xl border border-warning/30 bg-warning/10 p-4 text-sm"><strong>Representative setup is incomplete.</strong><p class="mt-1">Your user account has DSR/SR access, but no representative profile is linked yet. Ask an administrator to enable the DSR/SR profile from Users.</p></div>@endif
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between"><div><p class="text-sm font-semibold uppercase tracking-wider text-brand-600">Field operations</p><h1 class="text-2xl font-semibold">DSR / SR Dashboard</h1><p class="text-sm text-muted">Start today’s visit, sale, collection, stock, deposit, or settlement workflow.</p></div>
    @can('dsr.manage')<a class="btn btn-primary" href="{{ route('users.create') }}">Create SR / DSR User</a>@endcan
    </div>
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach(['total_srs'=>'SRs','total_dsrs'=>'DSRs','active_representatives'=>'Active representatives','sales_today'=>'Sales today','sales_month'=>'Sales this month','collections_today'=>'Collections today','retailer_due'=>'Retailer due','cash_held'=>'Cash held by representatives','pending_deposits'=>'Pending office deposits','pending_settlements'=>'Settlements awaiting review','stock_value'=>'Net assigned stock value'] as $field => $label)
            <div class="rounded-2xl border border-line bg-surface p-4 shadow-card"><div class="text-xs font-semibold uppercase tracking-wide text-muted">{{ $label }}</div><div class="mt-2 text-xl font-bold tabular-nums">@if($field === 'pending_settlements'){{ number_format($metrics[$field]) }}@else @bdt($metrics[$field]) @endif</div></div>
        @endforeach
    </div>
    @if($profiles->count() === 1 && ($profile = $profiles->first()))
    <section class="rounded-2xl border border-brand-500/20 bg-brand-500/5 p-4"><div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><h2 class="font-semibold">{{ $profile->user?->name }} <span class="text-sm font-normal text-muted">({{ strtoupper($profile->representative_type ?? 'dsr') }})</span></h2><p class="text-sm text-muted">{{ $profile->dsr_no }} · {{ $profile->settlement_frequency_label }}</p></div><a class="btn btn-primary" href="{{ route('dsrs.ledger', $profile) }}">Open field workspace</a></div></section>
    @endif
    <section><div class="mb-3 flex items-center justify-between"><div><h2 class="text-lg font-semibold">Daily actions</h2><p class="text-sm text-muted">Use the field workspace for transaction entry and operational history.</p></div></div><div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">@if($profiles->count() === 1 && ($profile = $profiles->first()))<a class="rounded-xl border p-4 transition hover:border-brand-500 hover:bg-soft" href="{{ route('dsrs.ledger', $profile) }}"><strong>Visit retailer</strong><p class="mt-1 text-xs text-muted">Search a retailer and record a sale or collection.</p></a><a class="rounded-xl border p-4 transition hover:border-brand-500 hover:bg-soft" href="{{ route('dsrs.ledger', $profile) }}#retailer-onboarding"><strong>New retailer</strong><p class="mt-1 text-xs text-muted">Create a provisional retailer safely in the field.</p></a>@if($profile->isDsr())<a class="rounded-xl border p-4 transition hover:border-brand-500 hover:bg-soft" href="{{ route('dsrs.ledger', $profile) }}#stock-actions"><strong>Manage hand stock</strong><p class="mt-1 text-xs text-muted">Review stock and request an issue from warehouse.</p></a><a class="rounded-xl border p-4 transition hover:border-brand-500 hover:bg-soft" href="{{ route('dsrs.ledger', $profile) }}#cash-actions"><strong>Submit deposit</strong><p class="mt-1 text-xs text-muted">Submit held field cash for office approval.</p></a>@endif @endif</div></section>
    <div class="overflow-x-auto rounded-lg border">
        <table class="min-w-full text-sm">
            <thead><tr class="border-b text-left"><th class="p-3">Representative</th><th class="p-3">Type</th><th class="p-3">Settlement</th><th class="p-3">Assigned retailers</th><th class="p-3">Hand-stock units</th><th class="p-3">Sales</th><th class="p-3">Collections</th><th class="p-3">Actions</th></tr></thead>
            <tbody>
            @forelse ($profiles as $profile)
                <tr class="border-b"><td class="p-3"><a href="{{ route('dsrs.ledger', $profile) }}" class="text-brand-600">{{ $profile->user?->name }} ({{ $profile->dsr_no }})</a></td><td class="p-3">{{ strtoupper($profile->representative_type ?? 'dsr') }}</td><td class="p-3">{{ $profile->settlement_frequency_label }}</td><td class="p-3">{{ $profile->retailers_count }}</td><td class="p-3">{{ $profile->stock_movements_sum_quantity ?? 0 }}</td><td class="p-3">@bdt($profile->posted_sales_total ?? 0)</td><td class="p-3">@bdt($profile->collections_sum_amount ?? 0)</td><td class="p-3"><a class="btn btn-sm" href="{{ route('dsrs.ledger', $profile) }}">Open portal</a></td></tr>
            @empty
                <tr><td colspan="8" class="p-6 text-center">No field representatives found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $profiles->links() }}
</div>
@endsection
