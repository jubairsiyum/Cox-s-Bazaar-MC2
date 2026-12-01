@extends('layouts.app')

@section('title', 'Supplier Payment — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Supplier Payments')

@section('content')
@php
    $paymentDate = $payment->payment_date ?? $payment->created_at;
    $clearedInvoiceCount = $payment->allocations->count();
@endphp

<div class="space-y-6">

    {{-- Top Breadcrumb & Executive Header --}}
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
                <a href="{{ route('supplier-payments.index') }}" class="hover:text-brand-500 transition-colors">Supplier Payments</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Payment Details</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Supplier Payment</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                    {{ \App\Helpers\Money::format($payment->amount) }}
                </span>
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">Paid to {{ $payment->supplier?->name ?? '—' }} · {{ $paymentDate->format('d M Y') }}</p>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap shrink-0">
            <a href="{{ route('supplier-payments.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors shrink-0">
                <x-svg.arrow-left class="size-4" />
                <span>Back to Supplier Payments</span>
            </a>

            @if(auth()->user()?->can('supplier-payments.manage') || auth()->user()?->can('finance.manage'))
                <x-confirm-delete
                    :action="route('supplier-payments.destroy', $payment)"
                    :message="'Delete the payment of ' . \App\Helpers\Money::format($payment->amount) . '? The supplier invoices it cleared will be reopened.'"
                    confirm-text="Delete Payment"
                    label="Delete Payment" />
            @endif
        </div>
    </div>

    {{-- Payment Details --}}
    <div class="grid gap-4 lg:grid-cols-2">
        <div class="rounded-3xl border border-line bg-surface p-6 shadow-card">
            <div class="flex items-center gap-3 pb-5 mb-5 border-b border-line">
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="payments" class="size-5" />
                </div>
                <h2 class="text-base font-bold text-ink">Payment Information</h2>
            </div>

            <dl class="space-y-3.5 text-sm">
                <div class="flex items-start justify-between gap-4">
                    <dt class="text-muted">Amount</dt>
                    <dd class="font-bold text-ink tabular-nums">{{ \App\Helpers\Money::format($payment->amount) }}</dd>
                </div>
                <div class="flex items-start justify-between gap-4">
                    <dt class="text-muted">Payment Date</dt>
                    <dd class="text-ink tabular-nums">{{ $paymentDate->format('d M Y') }}</dd>
                </div>
                <div class="flex items-start justify-between gap-4">
                    <dt class="text-muted">Paid From</dt>
                    <dd class="text-ink text-end">{{ $payment->account?->name ?? '—' }}</dd>
                </div>
                <div class="flex items-start justify-between gap-4">
                    <dt class="text-muted">Method</dt>
                    <dd class="text-ink">{{ $payment->method ? $payment->methodLabel() : '—' }}</dd>
                </div>
                <div class="flex items-start justify-between gap-4">
                    <dt class="text-muted">Recorded By</dt>
                    <dd class="text-ink text-end">{{ $payment->creator?->name ?? 'Unknown' }}</dd>
                </div>
                @if($payment->note)
                    <div class="flex items-start justify-between gap-4">
                        <dt class="text-muted">Note</dt>
                        <dd class="text-ink text-end max-w-[60%]">{{ $payment->note }}</dd>
                    </div>
                @endif
            </dl>
        </div>

        <div class="rounded-3xl border border-line bg-surface p-6 shadow-card">
            <div class="flex items-center gap-3 pb-5 mb-5 border-b border-line">
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-warning/10 text-warning ring-1 ring-warning/20">
                    <x-icon name="truck" class="size-5" />
                </div>
                <h2 class="text-base font-bold text-ink">Supplier</h2>
            </div>

            <dl class="space-y-3.5 text-sm">
                <div class="flex items-start justify-between gap-4">
                    <dt class="text-muted">Supplier</dt>
                    <dd class="font-semibold text-ink text-end">
                        @if($payment->supplier)
                            <a href="{{ route('supplier-dues.index', ['supplier_id' => $payment->supplier_id]) }}" class="hover:text-brand-500 hover:underline transition-colors">{{ $payment->supplier->name }}</a>
                        @else
                            —
                        @endif
                    </dd>
                </div>
                <div class="flex items-start justify-between gap-4">
                    <dt class="text-muted">Invoices Cleared</dt>
                    <dd class="text-ink tabular-nums">{{ number_format($clearedInvoiceCount) }}</dd>
                </div>
                <div class="flex items-start justify-between gap-4">
                    <dt class="text-muted">Supplier Purchase Due</dt>
                    <dd class="font-bold text-danger tabular-nums">{{ \App\Helpers\Money::format($payment->supplier?->purchase_due ?? 0) }}</dd>
                </div>
            </dl>
        </div>
    </div>

    {{-- Cleared invoices --}}
    <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
        <div class="flex items-center gap-3 px-5 sm:px-6 py-5 border-b border-line">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                <x-icon name="enquiries" class="size-5" />
            </div>
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">Invoices Cleared</h2>
                <p class="text-xs text-muted">How this payment was split across supplier invoices.</p>
            </div>
        </div>

        <div class="table-wrap max-w-full overflow-x-auto">
            <table class="data-table w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-line bg-canvas/40 text-xs font-semibold text-muted tracking-wider uppercase">
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink whitespace-nowrap">Supplier Invoice</th>
                        <th scope="col" class="py-3.5 px-5 text-start font-bold text-ink whitespace-nowrap">Invoice Date</th>
                        <th scope="col" class="py-3.5 px-5 text-end font-bold text-ink whitespace-nowrap">Invoice Total</th>
                        <th scope="col" class="py-3.5 px-5 text-end font-bold text-ink whitespace-nowrap">Remaining Due</th>
                        <th scope="col" class="py-3.5 px-5 text-end font-bold text-ink whitespace-nowrap">Amount Cleared</th>
                        <th scope="col" class="py-3.5 px-5 text-end font-bold text-ink whitespace-nowrap">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-surface">
                    @forelse($payment->allocations as $allocation)
                        @php($invoice = $allocation->supplierInvoice)
                        <tr class="hover:bg-soft/40 transition-colors duration-150">
                            <td class="py-4 px-5 text-start text-sm font-bold text-ink tabular-nums">{{ $invoice?->invoice_no ?? '—' }}</td>
                            <td class="py-4 px-5 text-start text-sm text-ink tabular-nums whitespace-nowrap">{{ $invoice?->invoice_date?->format('d M Y') ?? '—' }}</td>
                            <td class="py-4 px-5 text-end text-sm text-ink tabular-nums whitespace-nowrap">{{ \App\Helpers\Money::format($invoice?->total_amount ?? 0) }}</td>
                            <td class="py-4 px-5 text-end text-sm font-semibold tabular-nums whitespace-nowrap {{ ($invoice?->due_amount ?? 0) > 0 ? 'text-danger' : 'text-success' }}">{{ \App\Helpers\Money::format($invoice?->due_amount ?? 0) }}</td>
                            <td class="py-4 px-5 text-end text-sm font-bold text-ink tabular-nums whitespace-nowrap">{{ \App\Helpers\Money::format($allocation->amount) }}</td>
                            <td class="py-4 px-5 text-end whitespace-nowrap">
                                @if($invoice)
                                    <a href="{{ route('supplier-dues.show', $invoice) }}"
                                       class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors">
                                        <x-svg.eye class="size-3.5 text-muted" />
                                        <span>View Invoice</span>
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 px-6 text-center">
                                <x-empty-state message="This payment is not linked to any supplier invoice." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
