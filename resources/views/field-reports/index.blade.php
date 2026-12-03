@extends('layouts.app')

@section('title', $reportLabel . ' — Field Reports')
@section('page_title', 'Field Operations Reports')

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
                <span class="text-muted">Reports</span>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Field Operations</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Field Operations Reports</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                    {{ number_format($records->total()) }} {{ Str::plural('record', $records->total()) }}
                </span>
            </div>
            <p class="mt-1 text-xs sm:text-sm text-muted">SR/DSR sales, brand breakdown, collections, stock movements, retailer due, aging, settlements, and office deposits.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a href="{{ route('field-reports.index', array_merge(request()->query(), ['export' => 'csv'])) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                <x-svg.upload class="size-4 rotate-180" />
                <span>Export CSV</span>
            </a>
        </div>
    </div>

    {{-- Report Type Quick Switcher --}}
    <div class="flex flex-wrap gap-2 rounded-3xl border border-line bg-surface p-2.5 shadow-card" aria-label="Report types">
        @foreach($reports as $key => $label)
            @php $active = $report === $key; @endphp
            <a href="{{ route('field-reports.index', array_merge(request()->except('page'), ['report' => $key])) }}"
               class="rounded-2xl px-3.5 py-2 text-xs font-semibold transition-colors {{ $active ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:bg-soft hover:text-ink' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    {{-- Filters --}}
    <form method="GET" class="grid gap-4 rounded-3xl border border-line bg-surface p-5 shadow-card sm:grid-cols-2 lg:grid-cols-8">
        <div class="lg:col-span-2">
            <label class="block text-xs font-semibold uppercase tracking-wider text-muted mb-1.5">Report</label>
            <select name="report" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                @foreach($reports as $key => $label)
                    <option value="{{ $key }}" @selected($report === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div class="lg:col-span-2">
            <label class="block text-xs font-semibold uppercase tracking-wider text-muted mb-1.5">Representative</label>
            <select name="representative_id" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                <option value="">All accessible representatives</option>
                @foreach($representatives as $representative)
                    <option value="{{ $representative->id }}" @selected((int) request('representative_id') === $representative->id)>
                        {{ $representative->user?->name }} · {{ strtoupper($representative->representative_type) }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-muted mb-1.5">Territory</label>
            <select name="territory" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                <option value="">All territories</option>
                @foreach($territories as $territory)
                    <option value="{{ $territory }}" @selected(request('territory') === $territory)>{{ $territory }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-muted mb-1.5">Brand</label>
            <select name="brand_id" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                <option value="">All brands</option>
                @foreach($brands as $brand)
                    <option value="{{ $brand->id }}" @selected((int) request('brand_id') === $brand->id)>{{ $brand->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-muted mb-1.5">From</label>
            <input type="date" name="from" value="{{ $from }}" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
        </div>

        <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-muted mb-1.5">To</label>
            <input type="date" name="to" value="{{ $to }}" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
        </div>

        <div class="sm:col-span-2 lg:col-span-6">
            <label class="block text-xs font-semibold uppercase tracking-wider text-muted mb-1.5">Search</label>
            <div class="relative">
                <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-muted">
                    <x-icon name="search" class="size-4" />
                </span>
                <input name="search" value="{{ request('search') }}" placeholder="Invoice, retailer, product, or payment reference..."
                       class="w-full rounded-xl border border-line bg-surface pl-10 pr-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>
        </div>

        <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-2">
            <button type="submit" class="btn-scale flex-1 rounded-xl bg-brand-500 px-4 py-2.5 text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                Apply filters
            </button>
            <a href="{{ route('field-reports.index', ['report' => $report]) }}" class="rounded-xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-muted hover:text-ink transition-colors">
                Reset
            </a>
        </div>
    </form>

    {{-- Report Results --}}
    <section class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
        <div class="flex flex-col gap-2 border-b border-line p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">{{ $reportLabel }}</h2>
                <p class="mt-0.5 text-xs text-muted tabular-nums">{{ number_format($records->total()) }} records · {{ $from }} to {{ $to }}</p>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                    <tr>
                        @foreach($headings as $heading)
                            <th class="whitespace-nowrap px-4 py-3.5">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse($rows as $row)
                        <tr class="hover:bg-soft/40 transition-colors">
                            @foreach($row as $value)
                                <td class="whitespace-nowrap px-4 py-3.5 text-ink tabular-nums">{{ $value ?? '—' }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($headings) }}" class="px-5 py-12 text-center">
                                <x-empty-state message="No records match these filters." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($records->hasPages())
            <div class="border-t border-line px-5 py-4">
                <x-pagination :paginator="$records" />
            </div>
        @endif
    </section>
</div>
@endsection
