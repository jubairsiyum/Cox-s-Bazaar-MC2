@extends('layouts.app')

@section('content')
<div class="p-6 space-y-6">
    <h1 class="text-2xl font-semibold">DSR Accounts</h1>
    <div class="overflow-x-auto rounded-lg border">
        <table class="min-w-full text-sm">
            <thead><tr class="border-b text-left"><th class="p-3">DSR</th><th class="p-3">Representative</th><th class="p-3">Retailers</th><th class="p-3">Hand-stock units</th></tr></thead>
            <tbody>
            @forelse ($profiles as $profile)
                <tr class="border-b"><td class="p-3">{{ $profile->dsr_no }}</td><td class="p-3">{{ $profile->user?->name }}</td><td class="p-3">{{ $profile->retailers_count }}</td><td class="p-3">{{ $profile->stock_movements_sum_quantity ?? 0 }}</td></tr>
            @empty
                <tr><td colspan="4" class="p-6 text-center">No DSR accounts found.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $profiles->links() }}
</div>
@endsection
