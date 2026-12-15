@extends('layouts.app')

@section('title', 'Collections — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Collections')

@section('content')
@php
    $tabQuery = request()->except('page', 'tab');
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
                <span class="text-muted">Sales</span>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Collections</span>
            </nav>
            <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Collections</h1>
            <p class="text-xs sm:text-sm text-muted mt-1">Distributor invoices and the payments collected against their dues.</p>
        </div>

        @can('create', \App\Models\CustomerCollection::class)
            <a href="{{ route('customer-collections.create') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 hover:bg-brand-600 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm transition-colors">
                <x-icon name="plus" class="size-4" />
                <span>Record Payment</span>
            </a>
        @endcan
    </div>

    {{-- Summary Cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="rounded-3xl border border-success/20 bg-success/5 p-5 shadow-card">
            <p class="text-xs font-semibold uppercase tracking-wider text-muted">Total Collected</p>
            <p class="mt-1 text-xl font-extrabold text-success tabular-nums">{{ \App\Helpers\Money::format($stats['collected']) }}</p>
            <p class="mt-3 text-[11px] text-muted">All recorded customer payments</p>
        </div>
        <div class="rounded-3xl border border-danger/20 bg-danger/5 p-5 shadow-card">
            <p class="text-xs font-semibold uppercase tracking-wider text-muted">Outstanding Due</p>
            <p class="mt-1 text-xl font-extrabold text-danger tabular-nums">{{ \App\Helpers\Money::format($stats['outstanding_due']) }}</p>
            <p class="mt-3 text-[11px] text-muted">Unpaid balance on posted invoices</p>
        </div>
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <div class="flex items-center gap-3">
                <div class="flex size-10 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="wallet" class="size-5" />
                </div>
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wider text-muted">Invoices With Due</p>
                    <p class="text-xl font-extrabold text-ink tabular-nums">{{ $stats['open_invoices'] }}</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Tabs --}}
    <div class="flex items-center gap-1 rounded-2xl border border-line bg-surface p-1 shadow-card w-fit">
        <a href="{{ route('collections.index', array_merge($tabQuery, ['tab' => 'invoices'])) }}"
           class="rounded-xl px-4 py-2 text-xs font-semibold transition-colors {{ $tab === 'invoices' ? 'bg-brand-500 text-on-brand shadow-sm' : 'text-muted hover:text-ink hover:bg-soft' }}">
            Invoices
        </a>
        <a href="{{ route('collections.index', array_merge($tabQuery, ['tab' => 'payments'])) }}"
           class="rounded-xl px-4 py-2 text-xs font-semibold transition-colors {{ $tab === 'payments' ? 'bg-brand-500 text-on-brand shadow-sm' : 'text-muted hover:text-ink hover:bg-soft' }}">
            Payments
        </a>
    </div>

    @if($tab === 'invoices')
        {{-- Invoice Filters --}}
        <form method="GET" action="{{ route('collections.index') }}" class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <input type="hidden" name="tab" value="invoices">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-8 gap-3.5 items-end">
                <div class="sm:col-span-2 2xl:col-span-2">
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Search</label>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Invoice no, product, customer..."
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Source</label>
                    <select name="source" onchange="this.form.submit()" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                        <option value="">All</option>
                        <option value="pos" @selected(request('source') === 'pos')>POS Sale</option>
                        <option value="order" @selected(request('source') === 'order')>Sales Order</option>
                    </select>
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
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Payment</label>
                    <select name="payment_status" onchange="this.form.submit()" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                        <option value="">All</option>
                        <option value="due" @selected(request('payment_status') === 'due')>Due</option>
                        <option value="partial" @selected(request('payment_status') === 'partial')>Partial</option>
                        <option value="paid" @selected(request('payment_status') === 'paid')>Paid</option>
                        <option value="cancelled" @selected(request('payment_status') === 'cancelled')>Cancelled</option>
                    </select>
                </div>
                @if($canFilterBranch && ! \App\Services\SalesScope::isRestricted(auth()->user()))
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
                    <a href="{{ route('collections.index', ['tab' => 'invoices']) }}" class="btn-scale inline-flex items-center rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs font-semibold text-ink hover:bg-soft transition-colors">
                        Reset
                    </a>
                </div>
            </div>
        </form>

        {{-- Distributor Invoices Table --}}
        <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
            <div class="max-w-full overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-line bg-canvas/40 text-xs font-semibold uppercase tracking-wider text-muted">
                            <th class="py-3.5 px-5">Invoice #</th>
                            <th class="py-3.5 px-5">Retailer / Route</th>
                            <th class="py-3.5 px-5 hidden md:table-cell">Items</th>
                            <th class="py-3.5 px-5 text-right">Amount</th>
                            <th class="py-3.5 px-5">Payment</th>
                            <th class="py-3.5 px-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-surface">
                        @forelse($invoices as $invoice)
                            @php
                                $customer = $invoice->customer;
                                $retailerName = $customer?->name ?? 'Walk-in';
                                $area = filled($customer?->city) ? $customer->city : $invoice->location?->name;
                                $itemsList = $invoice->items;
                                $extraItems = max(0, $itemsList->count() - 2);
                                $itemsSummary = $itemsList->isEmpty()
                                    ? '—'
                                    : $itemsList->take(2)->map(fn ($item) => ($item->unit?->displayName() ?? 'Unknown product') . ' (' . $item->quantity . 'x)')->implode(', ')
                                        . ($extraItems > 0 ? ' … (+' . $extraItems . ' more)' : '');
                            @endphp
                            <tr class="hover:bg-soft/40 transition-colors">
                                <td class="py-3.5 px-5 whitespace-nowrap">
                                    <a href="{{ route('sales-invoices.show', $invoice) }}" class="text-sm font-bold text-brand-500 hover:underline tabular-nums">
                                        {{ $invoice->invoice_no }}
                                    </a>
                                    <span class="block text-[11px] text-muted">
                                        {{ $invoice->invoice_date?->format('d/m/Y h:i A') ?? '—' }}
                                        @if($invoice->invoice_date)
                                            <span class="text-brand-500 font-medium"> · {{ $invoice->invoice_date->diffForHumans() }}</span>
                                        @endif
                                    </span>
                                </td>
                                <td class="py-3.5 px-5">
                                    <div class="text-sm font-semibold text-ink">{{ $retailerName }}</div>
                                    <div class="text-xs text-muted">{{ $area ?? '—' }}</div>
                                </td>
                                <td class="py-3.5 px-5 hidden md:table-cell max-w-xs text-xs text-ink/80">
                                    <span class="block truncate">{{ $itemsSummary }}</span>
                                </td>
                                <td class="py-3.5 px-5 text-right whitespace-nowrap">
                                    <div class="text-sm font-semibold text-ink tabular-nums">{{ \App\Helpers\Money::format($invoice->grand_total) }}</div>
                                    @if((float) $invoice->due_amount > 0)
                                        <div class="text-[11px] text-danger tabular-nums">Due {{ \App\Helpers\Money::format($invoice->due_amount) }}</div>
                                    @endif
                                </td>
                                <td class="py-3.5 px-5 whitespace-nowrap">
                                    <x-status-badge :status="$invoice->payment_status->badge()" :label="$invoice->payment_status->label()" />
                                    @if($invoice->status === \App\Enums\SalesInvoiceStatus::Draft)
                                        <span class="block mt-1 text-[10px] font-semibold text-muted">Draft</span>
                                    @elseif($invoice->status === \App\Enums\SalesInvoiceStatus::Voided)
                                        <span class="block mt-1 text-[10px] font-semibold text-danger">Voided</span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-5">
                                    <div class="flex items-center justify-end gap-1.5">
                                        @can('create', \App\Models\CustomerCollection::class)
                                            @if($invoice->status === \App\Enums\SalesInvoiceStatus::Posted && (float) $invoice->due_amount > 0 && $invoice->customer_id)
                                                <button type="button"
                                                        @click="$dispatch('open-collect-due', @js([
                                                            'invoiceId' => $invoice->id,
                                                            'invoiceNo' => $invoice->invoice_no,
                                                            'customerId' => $invoice->customer_id,
                                                            'customerName' => $invoice->customer?->name ?? 'Walk-in',
                                                            'customerMobile' => $invoice->customer?->mobile ?? '',
                                                            'locationId' => $invoice->location_id,
                                                            'locationName' => $invoice->location?->name ?? 'Assigned Branch',
                                                            'grandTotal' => (float) $invoice->grand_total,
                                                            'paidAmount' => (float) $invoice->paid_amount,
                                                            'dueAmount' => (float) $invoice->payment_due,
                                                        ]))"
                                                        class="rounded-lg border border-brand-500/30 bg-brand-500/10 px-2.5 py-1 text-[11px] font-semibold text-brand-500 hover:bg-brand-500 hover:text-on-brand transition-colors cursor-pointer">
                                                    Collect
                                                </button>
                                            @endif
                                        @endcan
                                        <a href="{{ route('sales-invoices.show', $invoice) }}" class="rounded-lg border border-line bg-soft px-2.5 py-1 text-[11px] font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors">View</a>
                                        <a href="{{ route('sales-invoices.print', $invoice) }}" target="_blank" class="rounded-lg border border-line bg-soft px-2.5 py-1 text-[11px] font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors">Print</a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-12">
                                    <x-empty-state message="No distributor invoices found." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="border-t border-line px-5 py-4">
                <x-pagination :paginator="$invoices" />
            </div>
        </div>
    @else
        {{-- Payment Filters --}}
        <form method="GET" action="{{ route('collections.index') }}" class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <input type="hidden" name="tab" value="payments">
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-8 gap-3.5 items-end">
                <div class="sm:col-span-2 2xl:col-span-2">
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Search</label>
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Receipt no, reference, customer..."
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Customer</label>
                    <select name="customer_id" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                        <option value="">All</option>
                        @foreach($customers as $customer)
                            <option value="{{ $customer->id }}" @selected((string) request('customer_id') === (string) $customer->id)>{{ $customer->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Method</label>
                    <select name="method" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                        <option value="">All</option>
                        @foreach(\App\Enums\PaymentMethod::options() as $value => $label)
                            <option value="{{ $value }}" @selected(request('method') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                @if($canFilterBranch)
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Branch</label>
                        <select name="location_id" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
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
                <div class="flex items-end gap-2">
                    <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 hover:bg-brand-600 px-5 py-2.5 text-xs font-semibold text-on-brand transition-colors cursor-pointer">
                        <x-icon name="search" class="size-4" />
                        Filter
                    </button>
                    <a href="{{ route('collections.index', ['tab' => 'payments']) }}" class="btn-scale inline-flex items-center rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs font-semibold text-ink hover:bg-soft transition-colors">
                        Reset
                    </a>
                </div>
            </div>
        </form>

        {{-- Payment Register Table --}}
        <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
            @if($paymentTotals)
                <div class="border-b border-line bg-canvas/40 px-5 py-3 text-xs text-muted">
                    <span class="font-semibold text-ink tabular-nums">{{ $paymentTotals['total'] }}</span> payment(s)
                    · <span class="font-semibold text-success tabular-nums">{{ \App\Helpers\Money::format($paymentTotals['amount']) }}</span> collected in this view
                </div>
            @endif
            <div class="max-w-full overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-line bg-canvas/40 text-xs font-semibold uppercase tracking-wider text-muted">
                            <th class="py-3.5 px-5">Receipt No</th>
                            <th class="py-3.5 px-5">Date</th>
                            <th class="py-3.5 px-5">Customer</th>
                            <th class="py-3.5 px-5">Method</th>
                            <th class="py-3.5 px-5">Invoices</th>
                            <th class="py-3.5 px-5">Location</th>
                            <th class="py-3.5 px-5 text-right">Amount</th>
                            <th class="py-3.5 px-5 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-surface">
                        @forelse($payments as $collection)
                            <tr class="hover:bg-soft/40 transition-colors">
                                <td class="py-3.5 px-5 whitespace-nowrap">
                                    <a href="{{ route('customer-collections.show', $collection) }}" class="text-sm font-bold text-brand-500 hover:underline tabular-nums whitespace-nowrap">
                                        {{ $collection->collection_no }}
                                    </a>
                                </td>
                                <td class="py-3.5 px-5 text-sm text-ink tabular-nums">{{ $collection->collection_date->format('d/m/Y H:i') }}</td>
                                <td class="py-3.5 px-5 text-sm text-ink">{{ $collection->customer?->name ?? '—' }}</td>
                                <td class="py-3.5 px-5"><x-status-badge :status="'active'" :label="$collection->method->label()" /></td>
                                <td class="py-3.5 px-5 text-sm text-muted tabular-nums">{{ $collection->allocations_count ?? $collection->allocations->count() }} invoice(s)</td>
                                <td class="py-3.5 px-5 text-sm text-muted">{{ $collection->location?->name ?? '—' }}</td>
                                <td class="py-3.5 px-5 text-right text-sm font-bold text-ink tabular-nums">{{ \App\Helpers\Money::format($collection->amount) }}</td>
                                <td class="py-3.5 px-5">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <a href="{{ route('customer-collections.show', $collection) }}" class="rounded-lg border border-line bg-soft px-2.5 py-1 text-[11px] font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors">View</a>
                                        <a href="{{ route('customer-collections.receipt', $collection) }}" target="_blank" class="rounded-lg border border-line bg-soft px-2.5 py-1 text-[11px] font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors">Receipt</a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="py-12">
                                    <x-empty-state message="No collections found." />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="border-t border-line px-5 py-4">
                <x-pagination :paginator="$payments" />
            </div>
        </div>
    @endif
</div>

@can('create', \App\Models\CustomerCollection::class)
    <x-sales.collect-due-modal />
@endcan
@endsection
