@extends('layouts.app')

@section('title', 'Supplier Invoice ' . $invoice->invoice_no . ' — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Supplier Dues')

@section('content')
@php
    $canManagePayments = auth()->user()?->can('supplier-payments.manage') || auth()->user()?->can('finance.manage');
@endphp

<div class="space-y-6">

    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <nav class="flex items-center gap-1.5 text-xs text-muted mb-2" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <span class="text-muted">Finance</span>
                <span class="text-muted/60">/</span>
                <a href="{{ route('supplier-dues.index') }}" class="hover:text-brand-500 transition-colors">Supplier Dues</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">{{ $invoice->invoice_no }}</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink tabular-nums">{{ $invoice->invoice_no }}</h1>
                <x-status-badge :status="$invoice->payment_status->value" :label="$invoice->payment_status->label()" />
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">
                {{ $invoice->supplier?->name ?? 'Unknown supplier' }} · {{ $invoice->location?->name ?? '—' }} · {{ $invoice->invoice_date->format('d M Y') }}
            </p>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap shrink-0">
            <a href="{{ route('supplier-dues.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                <x-svg.arrow-left class="size-4" />
                <span>Back to Supplier Dues</span>
            </a>

            @if($invoice->due_amount > 0 && $canManagePayments)
                <a href="{{ route('supplier-payments.create', ['invoice' => $invoice->id]) }}"
                   class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                    <x-icon name="payments" class="size-4" />
                    <span>Record payment</span>
                </a>
            @endif
        </div>
    </div>

    {{-- Totals --}}
    <div class="grid gap-4 sm:grid-cols-3">
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card flex flex-col justify-between">
            <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Invoice Total</span>
            <p class="text-2xl sm:text-3xl font-bold tracking-tight text-ink mt-1.5 tabular-nums truncate">{{ \App\Helpers\Money::format($invoice->total_amount) }}</p>
            <div class="mt-3 text-xs text-muted">Products received, including tax</div>
        </div>

        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card flex flex-col justify-between">
            <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Paid</span>
            <p class="text-2xl sm:text-3xl font-bold tracking-tight text-success mt-1.5 tabular-nums truncate">{{ \App\Helpers\Money::format($invoice->paid_amount) }}</p>
            <div class="mt-3 text-xs text-muted">{{ $invoice->allocations->count() }} {{ Str::plural('payment', $invoice->allocations->count()) }} applied</div>
        </div>

        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card flex flex-col justify-between">
            <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Remaining Due</span>
            <p class="text-2xl sm:text-3xl font-bold tracking-tight mt-1.5 tabular-nums truncate {{ $invoice->due_amount > 0 ? 'text-danger' : 'text-success' }}">{{ \App\Helpers\Money::format($invoice->due_amount) }}</p>
            <div class="mt-3 text-xs text-muted">{{ $invoice->due_amount > 0 ? 'Still payable to the supplier' : 'Fully settled' }}</div>
        </div>
    </div>

    {{-- Invoice details --}}
    <div class="rounded-3xl border border-line bg-surface p-6 shadow-card">
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4 text-sm">
            <div>
                <dt class="text-[11px] font-semibold text-muted uppercase tracking-wider">Supplier</dt>
                <dd class="mt-1 font-semibold text-ink">{{ $invoice->supplier?->name ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-[11px] font-semibold text-muted uppercase tracking-wider">Location</dt>
                <dd class="mt-1 text-ink">{{ $invoice->location?->name ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-[11px] font-semibold text-muted uppercase tracking-wider">Invoice Date</dt>
                <dd class="mt-1 text-ink tabular-nums">{{ $invoice->invoice_date->format('d M Y') }}</dd>
            </div>
            <div>
                <dt class="text-[11px] font-semibold text-muted uppercase tracking-wider">Created By</dt>
                <dd class="mt-1 text-ink">{{ $invoice->creator?->name ?? 'Unknown' }}</dd>
            </div>
            @if($invoice->notes)
                <div class="sm:col-span-2 lg:col-span-4">
                    <dt class="text-[11px] font-semibold text-muted uppercase tracking-wider">Notes</dt>
                    <dd class="mt-1 text-ink whitespace-pre-line">{{ $invoice->notes }}</dd>
                </div>
            @endif
        </dl>
    </div>

    {{-- Product history --}}
    <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
        <div class="flex items-center gap-3 px-5 sm:px-6 py-5 border-b border-line">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                <x-icon name="box" class="size-5" />
            </div>
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">Product History</h2>
                <p class="text-xs text-muted">Products billed on this invoice and the purchase they were received under.</p>
            </div>
        </div>

        <div class="table-wrap max-w-full overflow-x-auto">
            <table class="data-table w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-line bg-canvas/40 text-xs font-semibold text-muted tracking-wider uppercase">
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink whitespace-nowrap">Product</th>
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink whitespace-nowrap">Variant</th>
                        <th scope="col" class="py-3.5 px-5 text-end font-bold text-ink whitespace-nowrap">Qty</th>
                        <th scope="col" class="py-3.5 px-5 text-end font-bold text-ink whitespace-nowrap">Unit Price</th>
                        <th scope="col" class="py-3.5 px-5 text-end font-bold text-ink whitespace-nowrap">Tax</th>
                        <th scope="col" class="py-3.5 px-5 text-end font-bold text-ink whitespace-nowrap">Line Total</th>
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink whitespace-nowrap">Received On</th>
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink whitespace-nowrap">Source Purchase</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-surface">
                    @forelse($invoice->items as $item)
                        <tr class="hover:bg-soft/40 transition-colors duration-150">
                            <td class="py-4 px-5 text-start">
                                <span class="block text-sm font-semibold text-ink">{{ $item->displayName() }}</span>
                                @if($item->brand_name)
                                    <span class="block text-xs text-muted">{{ $item->brand_name }}</span>
                                @endif
                            </td>
                            <td class="py-4 px-5 text-start text-sm text-muted">{{ collect([$item->storage, $item->color])->filter()->implode(' / ') ?: '—' }}</td>
                            <td class="py-4 px-5 text-end text-sm text-ink tabular-nums">{{ number_format($item->quantity) }}</td>
                            <td class="py-4 px-5 text-end text-sm text-ink tabular-nums whitespace-nowrap">{{ \App\Helpers\Money::format($item->unit_price) }}</td>
                            <td class="py-4 px-5 text-end text-sm text-muted tabular-nums whitespace-nowrap">{{ \App\Helpers\Money::format($item->tax_amount) }}</td>
                            <td class="py-4 px-5 text-end text-sm font-bold text-ink tabular-nums whitespace-nowrap">{{ \App\Helpers\Money::format($item->line_total) }}</td>
                            <td class="py-4 px-5 text-start text-sm text-ink tabular-nums whitespace-nowrap">{{ $item->received_on?->format('d M Y') ?? '—' }}</td>
                            <td class="py-4 px-5 text-start text-sm tabular-nums whitespace-nowrap">
                                @if($item->purchaseOrder)
                                    <a href="{{ route('purchase-invoices.show', $item->purchaseOrder) }}" class="font-semibold text-brand-500 hover:underline">{{ $item->purchaseOrder->reference_no }}</a>
                                @else
                                    <span class="text-muted">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-8 px-6 text-center">
                                <x-empty-state message="No products on this supplier invoice." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Payments --}}
    <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
        <div class="flex items-center gap-3 px-5 sm:px-6 py-5 border-b border-line">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                <x-icon name="payments" class="size-5" />
            </div>
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">Payments</h2>
                <p class="text-xs text-muted">Supplier payments that cleared this invoice.</p>
            </div>
        </div>

        <div class="table-wrap max-w-full overflow-x-auto">
            <table class="data-table w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-line bg-canvas/40 text-xs font-semibold text-muted tracking-wider uppercase">
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink whitespace-nowrap">Payment Date</th>
                        <th scope="col" class="py-3.5 px-5 text-end font-bold text-ink whitespace-nowrap">Amount</th>
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink whitespace-nowrap">Paid From</th>
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink whitespace-nowrap">Method</th>
                        <th scope="col" class="py-3.5 px-5 text-end font-bold text-ink whitespace-nowrap">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-surface">
                    @forelse($invoice->allocations as $allocation)
                        @php($payment = $allocation->purchasePayment)
                        <tr class="hover:bg-soft/40 transition-colors duration-150">
                            <td class="py-4 px-5 text-start text-sm text-ink tabular-nums whitespace-nowrap">{{ $payment?->payment_date?->format('d M Y') ?? '—' }}</td>
                            <td class="py-4 px-5 text-end text-sm font-bold text-ink tabular-nums whitespace-nowrap">{{ \App\Helpers\Money::format($allocation->amount) }}</td>
                            <td class="py-4 px-5 text-start text-sm text-muted">{{ $payment?->account?->name ?? '—' }}</td>
                            <td class="py-4 px-5 text-start text-sm text-muted">{{ $payment?->method ? $payment->methodLabel() : '—' }}</td>
                            <td class="py-4 px-5 text-end whitespace-nowrap">
                                @if($payment)
                                    <a href="{{ route('supplier-payments.show', $payment) }}"
                                       class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors">
                                        <x-svg.eye class="size-3.5 text-muted" />
                                        <span>View</span>
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-8 px-6 text-center">
                                <x-empty-state message="No payments recorded against this invoice yet." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
