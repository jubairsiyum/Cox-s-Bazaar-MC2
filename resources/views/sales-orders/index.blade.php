@extends('layouts.app')

@section('title', 'Sales Orders — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Sales Orders')

@section('content')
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
                <span class="text-muted">Sales</span>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Sales Orders</span>
            </nav>
            <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Sales Orders</h1>
            <p class="text-xs sm:text-sm text-muted mt-1">Order capture, down payments, and instant invoice generation across branches.</p>
        </div>

        @can('create', \App\Models\SalesOrder::class)
            <a href="{{ route('sales-orders.create') }}"
               class="btn-scale self-end lg:self-auto inline-flex items-center gap-2 whitespace-nowrap shrink-0 rounded-2xl bg-brand-500 hover:bg-brand-600 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm transition-colors">
                <x-icon name="plus" class="size-4 shrink-0" />
                <span>Create Order</span>
            </a>
        @endcan
    </div>

    {{-- Summary Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <div class="flex items-center gap-3">
                <div class="flex size-10 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="cart" class="size-5" />
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted">Orders</p>
                    <p class="text-xl font-extrabold text-ink tabular-nums">{{ $totals['total'] }}</p>
                </div>
            </div>
            <p class="mt-3 text-[11px] text-muted">Awaiting Payment {{ $totals['draft'] }} · Confirmed {{ $totals['confirmed'] }}</p>
        </div>
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <p class="text-xs font-semibold uppercase tracking-wider text-muted">Invoiced</p>
            <p class="mt-1 text-xl font-extrabold text-ink tabular-nums">{{ $totals['invoiced'] }}</p>
            <p class="mt-3 text-[11px] text-muted">Paid orders with a generated invoice</p>
        </div>
        <div class="rounded-3xl border border-danger/20 bg-danger/5 p-5 shadow-card">
            <p class="text-xs font-semibold uppercase tracking-wider text-muted">Cancelled</p>
            <p class="mt-1 text-xl font-extrabold text-danger tabular-nums">{{ $totals['cancelled'] }}</p>
            <p class="mt-3 text-[11px] text-muted">No longer active</p>
        </div>
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <p class="text-xs font-semibold uppercase tracking-wider text-muted">Order Value</p>
            <p class="mt-1 text-xl font-extrabold text-ink tabular-nums">{{ \App\Helpers\Money::format($totals['grand_total']) }}</p>
            <p class="mt-3 text-[11px] text-muted">Across the filtered range</p>
        </div>
    </div>

    {{-- Filters --}}
    <form method="GET" action="{{ route('sales-orders.index') }}" class="rounded-3xl border border-line bg-surface p-5 shadow-card">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-8 gap-3.5 items-end">
            <div class="sm:col-span-2 2xl:col-span-2">
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Search</label>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Order no, product, customer..."
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Customer</label>
                <select name="customer_id" onchange="this.form.submit()" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                    <option value="">All</option>
                    <option value="walkin" @selected(request('customer_id') === 'walkin')>Walk-in Customer</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" @selected((string) request('customer_id') === (string) $customer->id)>{{ $customer->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Status</label>
                <select name="status" onchange="this.form.submit()" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                    <option value="">All</option>
                    @foreach($statusOptions as $value => $label)
                        <option value="{{ $value }}" @selected(request('status') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            @if(! \App\Services\SalesScope::isRestricted(auth()->user()))
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Branch</label>
                    <select name="location_id" onchange="this.form.submit()" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                        <option value="">All</option>
                        @foreach($locations as $location)
                            <option value="{{ $location->id }}" @selected((string) request('location_id') === (string) $location->id)>{{ $location->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">From</label>
                <input type="date" name="date_from" value="{{ request('date_from') }}"
                       class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">To</label>
                <input type="date" name="date_to" value="{{ request('date_to') }}"
                       class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
            </div>
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Rows</label>
                <select name="per_page" onchange="this.form.submit()" class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                    @foreach([10, 25, 50, 100] as $size)
                        <option value="{{ $size }}" @selected(($perPage ?? 25) === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </div>
            <div class="flex items-end gap-2 sm:col-span-2 lg:col-span-2 xl:col-span-2">
                <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 hover:bg-brand-600 px-5 py-2.5 text-xs font-semibold text-on-brand transition-colors cursor-pointer">
                    <x-icon name="search" class="size-4" />
                    Filter
                </button>
                <a href="{{ route('sales-orders.index') }}" class="btn-scale inline-flex items-center rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs font-semibold text-ink hover:bg-soft transition-colors">
                    Reset
                </a>
            </div>
        </div>
    </form>

    {{-- Register Table --}}
    <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
        <div class="max-w-full overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-line bg-canvas/40 text-xs font-semibold uppercase tracking-wider text-muted">
                        <th class="py-3.5 px-5">Order No</th>
                        <th class="py-3.5 px-5">Date</th>
                        <th class="py-3.5 px-5">Customer</th>
                        <th class="py-3.5 px-5">Expected</th>
                        <th class="py-3.5 px-5">Branch</th>
                        <th class="py-3.5 px-5">Status</th>
                        <th class="py-3.5 px-5 text-right">Total</th>
                        <th class="py-3.5 px-5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-surface">
                    @forelse($orders as $order)
                        @php
                            $primaryInvoice = $order->invoices->first();
                            $hasDue = $primaryInvoice
                                && $primaryInvoice->status === \App\Enums\SalesInvoiceStatus::Posted
                                && (float) $primaryInvoice->payment_due > 0
                                && $primaryInvoice->customer_id !== null
                                && (auth()->user()?->canAny(['customer-collections.manage', 'sales-invoices.manage']) ?? false);
                        @endphp
                        <tr class="hover:bg-soft/40 transition-colors">
                            <td class="py-3.5 px-5 whitespace-nowrap">
                                <a href="{{ route('sales-orders.show', $order) }}" class="text-sm font-bold text-brand-500 hover:underline tabular-nums whitespace-nowrap">
                                    {{ $order->order_no }}
                                </a>
                            </td>
                            <td class="py-3.5 px-5 text-sm text-ink tabular-nums whitespace-nowrap">{{ $order->order_date->format('d/m/Y H:i') }}</td>
                            <td class="py-3.5 px-5 text-sm text-ink">{{ $order->customer?->name ?? '—' }}</td>
                            <td class="py-3.5 px-5 text-sm text-muted tabular-nums whitespace-nowrap">{{ $order->expected_date?->format('d/m/Y') ?? '—' }}</td>
                            <td class="py-3.5 px-5 text-sm text-muted">{{ $order->location?->name ?? '—' }}</td>
                            <td class="py-3.5 px-5 whitespace-nowrap">
                                <x-status-badge :status="$order->status->value" :label="$order->status->label()" />
                                @if($primaryInvoice && $primaryInvoice->status === \App\Enums\SalesInvoiceStatus::Posted && (float) $primaryInvoice->payment_due > 0)
                                    <span class="block mt-1 text-[10px] font-semibold text-danger tabular-nums">Due {{ \App\Helpers\Money::format($primaryInvoice->payment_due) }}</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-5 text-right text-sm font-semibold text-ink tabular-nums whitespace-nowrap">{{ \App\Helpers\Money::format($order->grand_total) }}</td>
                            <td class="py-3.5 px-5 text-end whitespace-nowrap">
                                <x-table.action-menu :label="'Actions for ' . $order->order_no">
                                    <a href="{{ route('sales-orders.show', $order) }}" class="rounded-lg border border-line bg-soft px-2.5 py-1 text-[11px] font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors">View</a>
                                    @if($hasDue)
                                        <button type="button"
                                                @click="$dispatch('open-collect-due', @js([
                                                    'invoiceId' => $primaryInvoice->id,
                                                    'invoiceNo' => $primaryInvoice->invoice_no,
                                                    'customerId' => $primaryInvoice->customer_id,
                                                    'customerName' => $order->customer?->name ?? 'Walk-in',
                                                    'customerMobile' => $order->customer?->mobile ?? '',
                                                    'locationId' => $primaryInvoice->location_id ?? $order->location_id,
                                                    'locationName' => $order->location?->name ?? 'Assigned Branch',
                                                    'grandTotal' => (float) $primaryInvoice->grand_total,
                                                    'paidAmount' => (float) $primaryInvoice->paid_amount,
                                                    'dueAmount' => (float) $primaryInvoice->payment_due,
                                                ]))"
                                                class="rounded-lg border border-warning/30 bg-warning/10 px-2.5 py-1 text-[11px] font-semibold text-warning hover:bg-warning/15 transition-colors cursor-pointer">
                                            Collect Due
                                        </button>
                                    @endif
                                    @if($primaryInvoice)
                                        @can('view', $primaryInvoice)
                                            <a href="{{ route('sales-invoices.print', $primaryInvoice) }}" target="_blank" class="rounded-lg border border-line bg-soft px-2.5 py-1 text-[11px] font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors">Print</a>
                                        @endcan
                                    @endif
                                    @if($order->status->isEditable())
                                        @can('update', $order)
                                            <a href="{{ route('sales-orders.edit', $order) }}" class="rounded-lg border border-line bg-soft px-2.5 py-1 text-[11px] font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors">Edit</a>
                                        @endcan
                                    @endif
                                </x-table.action-menu>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-12">
                                <x-empty-state message="No sales orders found." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-line px-5 py-4">
            <x-pagination :paginator="$orders" />
        </div>
    </div>
</div>

@if(auth()->user()?->canAny(['customer-collections.manage', 'sales-invoices.manage']))
    <x-sales.collect-due-modal />
@endif
@endsection
