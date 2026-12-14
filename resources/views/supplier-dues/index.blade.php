@extends('layouts.app')

@section('title', 'Supplier Dues — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Supplier Dues')

@section('content')
@php
    $canManageDues = auth()->user()?->can('supplier-dues.manage') || auth()->user()?->can('finance.manage');
    $hasActiveFilters = request()->hasAny(['search', 'supplier_id', 'payment_status', 'date_from', 'date_to', 'location_id']);
    $inputClasses = 'w-full rounded-xl border border-line bg-surface py-2 px-2.5 text-xs font-semibold text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20';
@endphp

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <nav class="flex items-center gap-1.5 text-xs text-muted mb-2" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <span class="text-muted">Finance</span>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Supplier Dues</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Supplier Dues</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                    <span class="size-1.5 rounded-full bg-brand-500"></span>
                    {{ number_format($invoices->total()) }} {{ Str::plural('invoice', $invoices->total()) }}
                </span>
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">Supplier invoices generated from products received from a supplier on a chosen date, with their paid and outstanding amounts.</p>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap shrink-0">
            @if($hasActiveFilters)
                <a href="{{ route('supplier-dues.index') }}"
                   class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-line bg-surface px-3.5 py-2 text-xs font-semibold text-muted hover:text-ink hover:bg-soft transition-colors shadow-2xs"
                   title="Reset filters">
                    <x-svg.x class="size-3.5" />
                    <span>Reset</span>
                </a>
            @endif

            <a href="{{ route('supplier-dues.export', array_filter(request()->only(['search', 'supplier_id', 'location_id', 'payment_status', 'date_from', 'date_to']))) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:border-brand-500/40 hover:text-brand-500 hover:bg-soft transition-colors">
                <svg class="size-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                </svg>
                <span>Export CSV</span>
            </a>

            @if($canManageDues)
                <a href="{{ route('supplier-dues.create') }}"
                   class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                    <x-icon name="plus" class="size-4" />
                    <span>New Supplier Due</span>
                </a>
            @endif
        </div>
    </div>

    {{-- KPI Strip --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card lift flex flex-col justify-between">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Total Invoiced</span>
                    <p class="text-2xl sm:text-3xl font-bold tracking-tight text-ink mt-1.5 tabular-nums truncate">{{ \App\Helpers\Money::format($totals['total']) }}</p>
                </div>
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="taka" class="size-5" />
                </div>
            </div>
            <div class="mt-3 text-xs text-muted">Grand total of the filtered supplier invoices</div>
        </div>

        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card lift flex flex-col justify-between">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Total Paid</span>
                    <p class="text-2xl sm:text-3xl font-bold tracking-tight text-success mt-1.5 tabular-nums truncate">{{ \App\Helpers\Money::format($totals['paid']) }}</p>
                </div>
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                    <x-icon name="payments" class="size-5" />
                </div>
            </div>
            <div class="mt-3 text-xs text-muted">Paid against the filtered supplier invoices</div>
        </div>

        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card lift flex flex-col justify-between">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Outstanding Due</span>
                    <p class="text-2xl sm:text-3xl font-bold tracking-tight mt-1.5 tabular-nums truncate {{ $totals['due'] > 0 ? 'text-danger' : 'text-success' }}">{{ \App\Helpers\Money::format($totals['due']) }}</p>
                </div>
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl {{ $totals['due'] > 0 ? 'bg-danger/10 text-danger ring-1 ring-danger/20' : 'bg-success/10 text-success ring-1 ring-success/20' }}">
                    <x-icon name="wallet" class="size-5" />
                </div>
            </div>
            <div class="mt-3 text-xs text-muted">Still payable on the filtered supplier invoices</div>
        </div>

        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card lift flex flex-col justify-between">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Invoices</span>
                    <p class="text-2xl sm:text-3xl font-bold tracking-tight text-ink mt-1.5 tabular-nums">{{ number_format($invoices->total()) }}</p>
                </div>
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-line">
                    <x-icon name="enquiries" class="size-5" />
                </div>
            </div>
            <div class="mt-3 text-xs text-muted">Supplier invoices matching the current filters</div>
        </div>
    </div>

    {{-- Invoice Register --}}
    <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between border-b border-line px-5 sm:px-6 py-4 sm:py-5 bg-surface">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">Supplier Invoices</h2>
                <p class="text-xs text-muted mt-0.5">
                    @if($invoices->total() > 0)
                        Showing <span class="font-semibold text-ink tabular-nums">{{ $invoices->firstItem() }}–{{ $invoices->lastItem() }}</span> of <span class="font-semibold text-ink tabular-nums">{{ number_format($invoices->total()) }}</span> invoices
                    @else
                        No supplier invoices match the current filters
                    @endif
                </p>
            </div>
        </div>

        {{-- Filter Toolbar --}}
        <div class="px-5 sm:px-6 py-4 border-b border-line bg-canvas/40">
            <form method="GET" action="{{ route('supplier-dues.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-6 gap-3 items-end">
                <div>
                    <label for="search" class="block text-[11px] font-semibold text-muted uppercase tracking-wider mb-1.5">Search</label>
                    <div class="relative flex items-center">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-muted">
                            <x-icon name="search" class="size-4" />
                        </span>
                        <input type="text" id="search" name="search" value="{{ request('search') }}"
                               placeholder="Invoice no, supplier, notes..."
                               class="w-full rounded-xl border border-line bg-surface pl-10 pr-3 py-2 text-xs font-normal text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20 transition-colors">
                    </div>
                </div>

                <div>
                    <label for="supplier_id" class="block text-[11px] font-semibold text-muted uppercase tracking-wider mb-1.5">Supplier</label>
                    <select id="supplier_id" name="supplier_id" class="{{ $inputClasses }} cursor-pointer">
                        <option value="">All suppliers</option>
                        @foreach($suppliers as $supplier)
                            <option value="{{ $supplier->id }}" @selected(request('supplier_id') == $supplier->id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="payment_status" class="block text-[11px] font-semibold text-muted uppercase tracking-wider mb-1.5">Status</label>
                    <select id="payment_status" name="payment_status" class="{{ $inputClasses }} cursor-pointer">
                        <option value="">All statuses</option>
                        @foreach(\App\Enums\PaymentStatus::cases() as $status)
                            <option value="{{ $status->value }}" @selected(request('payment_status') === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>

                @if($canFilterBranch && isset($locations))
                    <div>
                        <label for="location_id" class="block text-[11px] font-semibold text-muted uppercase tracking-wider mb-1.5">Branch</label>
                        <select id="location_id" name="location_id" class="{{ $inputClasses }} cursor-pointer">
                            <option value="">All branches</option>
                            @foreach($locations as $location)
                                <option value="{{ $location->id }}" @selected(request('location_id') == $location->id)>{{ $location->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div>
                    <label for="date_from" class="block text-[11px] font-semibold text-muted uppercase tracking-wider mb-1.5">From</label>
                    <input type="date" id="date_from" name="date_from" value="{{ request('date_from') }}" class="{{ $inputClasses }}">
                </div>

                <div class="flex items-center gap-2">
                    <div class="flex-1">
                        <label for="date_to" class="block text-[11px] font-semibold text-muted uppercase tracking-wider mb-1.5">To</label>
                        <input type="date" id="date_to" name="date_to" value="{{ request('date_to') }}" class="{{ $inputClasses }}">
                    </div>
                    <button type="submit"
                            class="btn-scale rounded-xl bg-brand-500 px-3.5 py-2 text-xs font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                        Filter
                    </button>
                </div>
            </form>
        </div>

        {{-- Data Table --}}
        <div class="table-wrap max-w-full overflow-x-auto">
            <table class="data-table w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-line bg-canvas/40 text-xs font-semibold text-muted tracking-wider uppercase">
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink whitespace-nowrap">Invoice</th>
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink whitespace-nowrap">Supplier</th>
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink whitespace-nowrap">Date</th>
                        <th scope="col" class="py-3.5 px-5 text-center font-bold text-ink whitespace-nowrap">Items</th>
                        <th scope="col" class="py-3.5 px-5 text-end font-bold text-ink whitespace-nowrap">Total</th>
                        <th scope="col" class="py-3.5 px-5 text-end font-bold text-ink whitespace-nowrap">Paid</th>
                        <th scope="col" class="py-3.5 px-5 text-end font-bold text-ink whitespace-nowrap">Due</th>
                        <th scope="col" class="py-3.5 px-5 text-center font-bold text-ink whitespace-nowrap">Status</th>
                        <th scope="col" class="py-3.5 px-5 text-end font-bold text-ink whitespace-nowrap">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-surface">
                    @forelse($invoices as $invoice)
                        <tr class="hover:bg-soft/40 transition-colors duration-150 group">
                            <td class="py-4 px-5 text-start whitespace-nowrap">
                                <a href="{{ route('supplier-dues.show', $invoice) }}" class="text-sm font-bold text-brand-500 hover:underline tabular-nums">{{ $invoice->invoice_no }}</a>
                                <span class="block text-[11px] text-muted">by {{ $invoice->creator?->name ?? 'Unknown' }}</span>
                            </td>
                            <td class="py-4 px-5 text-start">
                                <span class="block text-sm font-semibold text-ink">{{ $invoice->supplier?->name ?? '—' }}</span>
                                <span class="block text-xs text-muted">{{ $invoice->location?->name ?? '—' }}</span>
                            </td>
                            <td class="py-4 px-5 text-start text-sm text-ink tabular-nums whitespace-nowrap">
                                {{ $invoice->invoice_date->format('d M Y') }}
                            </td>
                            <td class="py-4 px-5 text-center text-sm text-muted tabular-nums">{{ number_format($invoice->items_count) }}</td>
                            <td class="py-4 px-5 text-end text-sm font-semibold tabular-nums whitespace-nowrap text-ink">{{ \App\Helpers\Money::format($invoice->total_amount) }}</td>
                            <td class="py-4 px-5 text-end text-sm tabular-nums whitespace-nowrap text-ink">{{ \App\Helpers\Money::format($invoice->paid_amount) }}</td>
                            <td class="py-4 px-5 text-end text-sm font-bold tabular-nums whitespace-nowrap {{ $invoice->due_amount > 0 ? 'text-danger' : 'text-success' }}">{{ \App\Helpers\Money::format($invoice->due_amount) }}</td>
                            <td class="py-4 px-5 text-center">
                                <x-status-badge :status="$invoice->payment_status->value" :label="$invoice->payment_status->label()" />
                            </td>
                            <td class="py-4 px-5 text-end whitespace-nowrap">
                                <a href="{{ route('supplier-dues.show', $invoice) }}"
                                   class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors">
                                    <x-svg.eye class="size-3.5 text-muted" />
                                    <span>View</span>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-8 px-6 text-center">
                                <x-empty-state message="No supplier invoices found." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination Footer --}}
        <div class="border-t border-line px-5 sm:px-6 py-4 bg-surface">
            {{ $invoices->links() }}
        </div>
    </div>
</div>
@endsection
