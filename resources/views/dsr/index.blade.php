@extends('layouts.app')

@section('content')
<div class="p-6 space-y-6">
    <div class="flex items-center justify-between"><div><h1 class="text-2xl font-semibold">Field Sales Portal</h1><p class="text-sm text-muted">Daily sales, retailer collections, hand stock, deposits, and settlement control.</p></div>
    @can('dsr.manage')<a class="btn btn-primary" href="{{ route('users.create') }}">Create SR / DSR User</a>@endcan
    </div>
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach(['sales_today'=>'Sales today','collections_today'=>'Collections today','pending_deposits'=>'Pending deposits','stock_value'=>'Hand-stock value'] as $field => $label)<div class="rounded-lg border p-4"><div class="text-sm text-muted">{{ $label }}</div><div class="mt-1 text-xl font-semibold">@bdt($metrics[$field])</div></div>@endforeach
    </div>
    <div class="overflow-x-auto rounded-lg border">
        <table class="min-w-full text-sm">
            <thead><tr class="border-b text-left"><th class="p-3">Representative</th><th class="p-3">Type</th><th class="p-3">Settlement</th><th class="p-3">Route suggestions</th><th class="p-3">Hand-stock units</th><th class="p-3">Actions</th></tr></thead>
            <tbody>
            @forelse ($profiles as $profile)
                <tr class="border-b"><td class="p-3"><a href="{{ route('dsrs.ledger', $profile) }}" class="text-brand-600">{{ $profile->user?->name }} ({{ $profile->dsr_no }})</a></td><td class="p-3">{{ strtoupper($profile->representative_type ?? 'dsr') }}</td><td class="p-3">{{ $profile->settlement_frequency_label }}</td><td class="p-3">{{ $profile->retailers_count }}</td><td class="p-3">{{ $profile->stock_movements_sum_quantity ?? 0 }}</td><td class="p-3"><a class="btn btn-sm" href="{{ route('dsrs.ledger', $profile) }}">Open portal</a></td></tr>
            @empty
                <tr><td colspan="6" class="p-6 text-center">No field representatives found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $profiles->links() }}
</div>
@endsection
