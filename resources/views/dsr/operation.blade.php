@extends('layouts.app')

@section('content')
<div class="mx-auto max-w-6xl space-y-6 p-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="text-sm font-semibold uppercase tracking-wider text-brand-600">Field operations</p>
            <h1 class="text-2xl font-semibold">{{ $dsr->user?->name }} — {{ match ($section) { 'sales' => 'Record Sale', 'collections' => 'Record Collection', 'retailer' => 'New Retailer', 'stock' => 'Hand Stock', 'deposit' => 'Cash Deposit', default => 'Operation' } }}</h1>
            <p class="text-sm text-muted">{{ $dsr->dsr_no }} · {{ strtoupper($dsr->representative_type ?? 'dsr') }}</p>
        </div>
        <div class="flex flex-wrap gap-2"><a class="btn" href="{{ route('dsrs.index') }}">Dashboard</a><a class="btn" href="{{ route('dsrs.ledger', $dsr) }}">Full workspace</a></div>
    </div>

    @if(session('success'))<div class="rounded-xl border border-success/30 bg-success/10 p-4 text-sm text-success">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="rounded-xl border border-danger/30 bg-danger/10 p-4 text-sm text-danger">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="rounded-xl border border-danger/30 bg-danger/10 p-4 text-sm text-danger"><strong>Please correct the operation:</strong><ul class="mt-1 list-disc pl-5">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    @if($section === 'sales')
        @include('dsr.partials.sale-form')
    @elseif($section === 'collections')
        @include('dsr.partials.collection-form')
    @elseif($section === 'retailer')
        @include('dsr.partials.retailer-form')
    @elseif($section === 'stock')
        @include('dsr.partials.stock-form')
    @elseif($section === 'deposit')
        @include('dsr.partials.deposit-form')
    @endif
</div>
@endsection
