@extends('layouts.app')
@section('title', 'Stock Return Approvals')
@section('page_title', 'Stock Return Approvals')
@section('content')
<div class="space-y-6">
    <div><nav class="mb-2 flex gap-2 text-xs text-muted"><a href="{{ route('dsrs.index') }}">Field Operations</a><span>/</span><span>Stock Return Approvals</span></nav><h1 class="text-2xl font-bold text-ink sm:text-3xl">Representative Stock Returns</h1><p class="mt-1 text-sm text-muted">Confirm physical receipt before stock returns to the Main Warehouse ledger.</p></div>
    @if(session('success'))<div class="rounded-xl border border-success/30 bg-success/10 p-4 text-sm text-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="rounded-xl border border-danger/30 bg-danger/10 p-4 text-sm text-danger">{{ session('error') }}</div>@endif
    <form method="GET" class="flex flex-wrap gap-3 rounded-2xl border border-line bg-surface p-4"><input name="search" value="{{ request('search') }}" placeholder="Return reference or representative" class="min-w-60 flex-1 rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm"><select name="status" class="rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm"><option value="">All statuses</option>@foreach(['pending','approved','rejected'] as $option)<option value="{{ $option }}" @selected($status === $option)>{{ ucfirst($option) }}</option>@endforeach</select><button class="rounded-xl bg-ink px-4 py-2.5 text-sm font-semibold text-white">Filter</button></form>
    <div class="space-y-4">
        @forelse($returns as $stockReturn)
            <article class="rounded-3xl border border-line bg-surface p-5 shadow-card">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between"><div><p class="text-xs font-semibold uppercase tracking-wide text-muted">{{ $stockReturn->return_no }} · {{ $stockReturn->requested_at?->format('d M Y H:i') }}</p><h2 class="mt-1 text-lg font-bold text-ink">{{ $stockReturn->representative?->user?->name }} <span class="text-sm font-normal text-muted">({{ strtoupper($stockReturn->representative?->representative_type ?? '') }})</span></h2><p class="text-sm text-muted">Destination: {{ $stockReturn->location?->name }} · Requested by {{ $stockReturn->requester?->name ?? 'Representative' }}</p></div><span class="rounded-full px-3 py-1 text-xs font-semibold {{ $stockReturn->status === 'pending' ? 'bg-warning/10 text-warning' : ($stockReturn->status === 'approved' ? 'bg-success/10 text-success' : 'bg-danger/10 text-danger') }}">{{ ucfirst($stockReturn->status) }}</span></div>
                <div class="mt-4 overflow-x-auto"><table class="min-w-full text-left text-sm"><thead><tr class="border-b border-line text-muted"><th class="py-2">Product / SKU</th><th>Requested</th><th>Warehouse received</th></tr></thead><tbody>@foreach($stockReturn->items as $item)<tr class="border-b border-line"><td class="py-2">{{ $item->unit?->product?->name }} #{{ $item->unit_id }}</td><td>{{ $item->quantity }}</td><td>{{ $item->approved_quantity ?? '—' }}</td></tr>@endforeach</tbody></table></div>
                @if($stockReturn->note)<p class="mt-3 text-sm text-muted">Note: {{ $stockReturn->note }}</p>@endif
                @if($stockReturn->rejection_reason)<p class="mt-3 text-sm text-danger">Rejected: {{ $stockReturn->rejection_reason }}</p>@endif
                @if($stockReturn->status === 'pending')
                    <div class="mt-4 flex flex-wrap gap-3 border-t border-line pt-4">
                        <form method="POST" action="{{ route('dsrs.stock-returns.approve', $stockReturn) }}" onsubmit="return confirm('Confirm physical receipt of these quantities into Main Warehouse stock?');">@csrf<button class="rounded-xl bg-success px-4 py-2 text-sm font-semibold text-white">Confirm receipt & return to stock</button></form>
                        <form method="POST" action="{{ route('dsrs.stock-returns.reject', $stockReturn) }}" class="flex gap-2">@csrf<input name="rejection_reason" required placeholder="Reason for rejection" class="rounded-xl border border-line px-3 py-2 text-sm"><button class="rounded-xl border border-danger/30 px-4 py-2 text-sm font-semibold text-danger">Reject request</button></form>
                    </div>
                @endif
            </article>
        @empty
            <div class="rounded-3xl border border-dashed border-line bg-surface p-12 text-center text-sm text-muted">No stock return requests match the selected filters.</div>
        @endforelse
    </div>
    {{ $returns->links() }}
</div>
@endsection
