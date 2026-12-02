@extends('layouts.app')
@section('title', $reportLabel.' — Field Reports')
@section('page_title', 'Field Operations Reports')
@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <nav class="mb-2 flex items-center gap-1.5 text-xs text-muted" aria-label="Breadcrumb"><a href="{{ route('dashboard') }}" class="hover:text-brand-500">Home</a><span>/</span><span>Reports</span><span>/</span><span class="font-medium text-ink">Field Operations</span></nav>
            <h1 class="text-2xl font-bold tracking-tight text-ink sm:text-3xl">Field Operations Reports</h1>
            <p class="mt-1 text-sm text-muted">SR/DSR sales, collections, stock movements, retailer due, settlements and office deposits.</p>
        </div>
        <a href="{{ route('field-reports.index', array_merge(request()->query(), ['export' => 'csv'])) }}" class="rounded-xl bg-brand-500 px-4 py-2.5 text-sm font-semibold text-white">Export CSV</a>
    </div>

    <form method="GET" class="grid gap-3 rounded-3xl border border-line bg-surface p-5 shadow-card sm:grid-cols-2 lg:grid-cols-8">
        <label class="text-xs font-semibold text-muted lg:col-span-2">Report<select name="report" class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm">@foreach($reports as $key => $label)<option value="{{ $key }}" @selected($report === $key)>{{ $label }}</option>@endforeach</select></label>
        <label class="text-xs font-semibold text-muted lg:col-span-2">Representative<select name="representative_id" class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm"><option value="">All accessible representatives</option>@foreach($representatives as $representative)<option value="{{ $representative->id }}" @selected((int) request('representative_id') === $representative->id)>{{ $representative->user?->name }} · {{ strtoupper($representative->representative_type) }}</option>@endforeach</select></label>
        <label class="text-xs font-semibold text-muted">Territory<select name="territory" class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm"><option value="">All territories</option>@foreach($territories as $territory)<option value="{{ $territory }}" @selected(request('territory') === $territory)>{{ $territory }}</option>@endforeach</select></label>
        <label class="text-xs font-semibold text-muted">Brand<select name="brand_id" class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm"><option value="">All brands</option>@foreach($brands as $brand)<option value="{{ $brand->id }}" @selected((int) request('brand_id') === $brand->id)>{{ $brand->name }}</option>@endforeach</select></label>
        <label class="text-xs font-semibold text-muted">From<input type="date" name="from" value="{{ $from }}" class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm"></label>
        <label class="text-xs font-semibold text-muted">To<input type="date" name="to" value="{{ $to }}" class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm"></label>
        <label class="text-xs font-semibold text-muted sm:col-span-2 lg:col-span-5">Search<input name="search" value="{{ request('search') }}" placeholder="Invoice, retailer, product, or payment reference" class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm"></label>
        <button class="self-end rounded-xl bg-ink px-4 py-2.5 text-sm font-semibold text-white">Apply filters</button>
    </form>

    <section class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
        <div class="border-b border-line p-5"><h2 class="font-bold text-ink">{{ $reportLabel }}</h2><p class="mt-1 text-xs text-muted">{{ number_format($records->total()) }} records · {{ $from }} to {{ $to }}</p></div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="bg-soft/60 text-[11px] uppercase tracking-wider text-muted"><tr>@foreach($headings as $heading)<th class="whitespace-nowrap px-4 py-3">{{ $heading }}</th>@endforeach</tr></thead>
                <tbody class="divide-y divide-line">
                    @forelse($rows as $row)
                        <tr>@foreach($row as $value)<td class="whitespace-nowrap px-4 py-3">{{ $value ?? '—' }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ count($headings) }}" class="px-4 py-12 text-center text-muted">No records match these filters.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-line px-5 py-4">{{ $records->links() }}</div>
    </section>
</div>
@endsection
