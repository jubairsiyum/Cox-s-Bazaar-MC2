@extends('layouts.app')

@section('title', 'Purchase Receipt ' . $order->reference_no . ' — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Purchase Invoices')

@section('content')
@php
    $totalUnits = (int) $order->items->sum('quantity');
    $isLegacyRecord = ! in_array($order->purchase_status->value, ['received', 'cancelled'], true);
    $isEditable = $order->purchase_status->value === 'received' && $order->invoiceItems->isEmpty();
    $supplierInvoices = $order->invoiceItems
        ->map(fn ($invoiceItem) => $invoiceItem->supplierInvoice)
        ->filter()
        ->unique('id')
        ->values();
    $invoicedLineCount = $order->invoiceItems->count();
@endphp

<style>
    @media print {
        header, aside, nav, .no-print { display: none !important; }
        main { padding: 0 !important; }
    }
</style>

<div class="space-y-6">
    {{-- Executive Detail Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <nav class="flex items-center gap-1.5 text-xs text-muted mb-2 no-print" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <span class="text-muted">Purchasing</span>
                <span class="text-muted/60">/</span>
                <a href="{{ route('purchase-invoices.index') }}" class="hover:text-brand-500 transition-colors">Purchase Invoices</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">{{ $order->reference_no }}</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">
                    Purchase Receipt {{ $order->reference_no }}
                </h1>
                <x-status-badge :status="$order->purchase_status->value" :label="$order->purchase_status->label()" />
                @include('purchase-invoices.partials.consolidated-status', ['order' => $order])
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">
                Received {{ $order->order_date->format('d M Y · h:i A') }} from <strong class="text-ink">{{ $order->supplier?->name ?? 'Unknown Supplier' }}</strong>
            </p>
        </div>

        {{-- Action Bar --}}
        <div class="flex items-center gap-2 flex-wrap shrink-0 no-print">
            @can('create', App\Models\PurchaseReturn::class)
                <a href="{{ route('purchase-returns.create', ['purchase_order' => $order->id]) }}"
                   class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-line bg-surface px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                    <svg class="size-4 text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                    <span>Return</span>
                </a>
            @endcan

            @if($isEditable)
                @can('update', $order)
                    <a href="{{ route('purchase-invoices.edit', $order) }}"
                       class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-line bg-surface px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors">
                        <x-svg.pencil class="size-4" />
                        <span>Edit</span>
                    </a>
                @endcan

                @can('delete', $order)
                    <form method="POST" action="{{ route('purchase-invoices.destroy', $order) }}"
                          onsubmit="return confirm('Delete this purchase receipt? Its received stock will be reversed.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                                class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-danger/30 bg-danger/10 hover:bg-danger hover:text-on-brand px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-danger transition-colors cursor-pointer">
                            <x-svg.trash-bin class="size-4" />
                            <span>Delete</span>
                        </button>
                    </form>
                @endcan
            @endif

            <a href="{{ route('purchase-invoices.print', $order) }}" target="_blank"
               class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-line bg-surface px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                <svg class="size-4 text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                </svg>
                <span>Print Invoice</span>
            </a>

            <a href="{{ route('purchase-invoices.index') }}"
               class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-line bg-surface px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-muted shadow-2xs hover:bg-soft hover:text-ink transition-colors">
                <x-svg.arrow-left class="size-4" />
                <span>Back</span>
            </a>
        </div>
    </div>

    @if($isLegacyRecord)
        <div class="no-print rounded-3xl border border-warning/30 bg-warning/10 p-4 sm:p-5 flex items-start gap-3.5 shadow-2xs">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-warning/15 text-warning ring-1 ring-warning/25">
                <x-icon name="alert-triangle" class="size-5" />
            </div>
            <div>
                <h2 class="text-sm font-bold text-ink">Read-only legacy record</h2>
                <p class="text-xs sm:text-sm text-muted mt-0.5 leading-relaxed">
                    This purchase was created under the previous ordering workflow. It is kept for history and cannot be edited or deleted.
                </p>
            </div>
        </div>
    @endif

    {{-- 4-Card Overview Strip --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card flex flex-col justify-between">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Grand Total</span>
                    <p class="text-2xl font-bold tracking-tight text-ink mt-1.5 tabular-nums truncate">
                        {{ \App\Helpers\Money::format($order->grand_total) }}
                    </p>
                </div>
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="taka" class="size-5" />
                </div>
            </div>
            <p class="mt-3 text-xs text-muted tabular-nums">
                Subtotal {{ \App\Helpers\Money::format($order->subtotal) }} · Tax {{ rtrim(rtrim(number_format((float) $order->tax_rate, 2), '0'), '.') }}%
            </p>
        </div>

        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card flex flex-col justify-between">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Invoicing</span>
                    <p class="text-2xl font-bold tracking-tight {{ $invoicedLineCount > 0 ? 'text-success' : 'text-warning' }} mt-1.5 tabular-nums truncate">
                        {{ $invoicedLineCount }} / {{ $order->items->count() }}
                    </p>
                </div>
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-line">
                    <x-icon name="wallet" class="size-5" />
                </div>
            </div>
            <p class="mt-3 text-xs text-muted">
                product lines on {{ number_format($supplierInvoices->count()) }} supplier {{ Str::plural('invoice', $supplierInvoices->count()) }}
            </p>
        </div>

        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card flex flex-col justify-between">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Items Count</span>
                    <p class="text-2xl sm:text-3xl font-bold tracking-tight text-ink mt-1.5 tabular-nums">
                        {{ number_format($order->items->count()) }}
                    </p>
                </div>
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-line">
                    <x-icon name="box" class="size-5" />
                </div>
            </div>
            <p class="mt-3 text-xs text-muted tabular-nums">
                <strong class="text-ink font-semibold">{{ number_format($totalUnits) }}</strong> total {{ Str::plural('unit', $totalUnits) }} received
            </p>
        </div>

        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card flex flex-col justify-between">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Added By</span>
                    <p class="text-base font-bold text-ink mt-1.5 truncate">{{ $order->creator?->name ?? '—' }}</p>
                </div>
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-line">
                    <x-icon name="roles" class="size-5" />
                </div>
            </div>
            <p class="mt-3 text-xs text-muted tabular-nums">Recorded {{ $order->created_at?->format('d/m/Y H:i') ?? '—' }}</p>
        </div>
    </div>

    {{-- Supplier, Location & Receipt Cards --}}
    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Supplier & Order Information --}}
        <div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card">
            <div class="flex items-center gap-3 pb-4 mb-4 border-b border-line">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="store" class="size-5" />
                </div>
                <div>
                    <h2 class="text-base font-bold text-ink">Supplier &amp; Location Details</h2>
                    <p class="text-xs text-muted">Supplier, receiving branch, and receipt document</p>
                </div>
            </div>

            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                <div class="rounded-2xl bg-soft/50 border border-line/70 p-3.5">
                    <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Supplier</dt>
                    <dd class="mt-1 font-bold text-ink">{{ $order->supplier?->name ?? '—' }}</dd>
                </div>
                <div class="rounded-2xl bg-soft/50 border border-line/70 p-3.5">
                    <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Business Location</dt>
                    <dd class="mt-1 font-bold text-ink">{{ $order->location?->name ?? '—' }}</dd>
                </div>
                <div class="rounded-2xl bg-soft/50 border border-line/70 p-3.5">
                    <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Reference No</dt>
                    <dd class="mt-1 font-bold text-ink tabular-nums">{{ $order->reference_no }}</dd>
                </div>
                <div class="rounded-2xl bg-soft/50 border border-line/70 p-3.5">
                    <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Purchase Date</dt>
                    <dd class="mt-1 font-semibold text-ink tabular-nums">{{ $order->order_date->format('d/m/Y H:i') }}</dd>
                </div>
                <div class="sm:col-span-2 rounded-2xl bg-soft/50 border border-line/70 p-3.5 flex items-center justify-between gap-3">
                    <div>
                        <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Attach Document</dt>
                        <dd class="mt-1 text-xs text-muted">
                            {{ $order->document ? 'Supplier invoice or supporting file attached' : 'No supporting document attached' }}
                        </dd>
                    </div>
                    @if($order->document)
                        <a href="{{ route('purchase-invoices.document', $order) }}" target="_blank"
                           class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-brand-500/10 px-3 py-1.5 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 hover:bg-brand-500 hover:text-on-brand transition-colors shrink-0">
                            <x-svg.paper-clip class="size-3.5" />
                            <span>View document</span>
                        </a>
                    @else
                        <span class="text-xs font-medium text-muted">—</span>
                    @endif
                </div>
            </dl>
        </div>

        {{-- Receipt Status --}}
        <div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card">
            <div class="flex items-center gap-3 pb-4 mb-4 border-b border-line">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                    <x-icon name="roles" class="size-5" />
                </div>
                <div>
                    <h2 class="text-base font-bold text-ink">Receipt Status</h2>
                    <p class="text-xs text-muted">Stock and supplier invoicing progress</p>
                </div>
            </div>

            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
                <div class="rounded-2xl bg-soft/50 border border-line/70 p-3.5">
                    <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Purchase Status</dt>
                    <dd class="mt-1.5">
                        <x-status-badge :status="$order->purchase_status->value" :label="$order->purchase_status->label()" />
                    </dd>
                </div>
                <div class="rounded-2xl bg-soft/50 border border-line/70 p-3.5">
                    <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Invoicing</dt>
                    <dd class="mt-1.5">
                        @include('purchase-invoices.partials.consolidated-status', ['order' => $order])
                    </dd>
                </div>
                <div class="sm:col-span-2 rounded-2xl bg-soft/50 border border-line/70 p-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div>
                        <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">About this receipt</dt>
                        <dd class="mt-1 text-xs text-muted leading-relaxed">
                            @if($order->purchase_status->value === 'cancelled')
                                This receipt was cancelled and its stock was not kept.
                            @elseif($isLegacyRecord)
                                Legacy purchase kept for history. Its products and payments were recorded under the previous workflow.
                            @else
                                Products were received and added to stock when this receipt was saved. To record what is owed to the supplier and post payments to Finance, invoice these products from Supplier Due.
                            @endif
                        </dd>
                    </div>
                    @if($order->purchase_status->value === 'received' && ! $isLegacyRecord && $invoicedLineCount < $order->items->count())
                        @can('create', \App\Models\SupplierInvoice::class)
                            <a href="{{ route('supplier-dues.create', ['supplier_id' => $order->supplier_id, 'date' => $order->order_date->toDateString()]) }}"
                               class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-brand-500 px-3.5 py-2 text-xs font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors shrink-0 no-print">
                                <x-icon name="wallet" class="size-3.5" />
                                <span>Generate Supplier Invoice</span>
                            </a>
                        @endcan
                    @endif
                </div>
            </dl>
        </div>
    </div>

    {{-- Supplier Invoices Card --}}
    @if($supplierInvoices->isNotEmpty())
        <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
            <div class="flex items-center justify-between gap-3 px-5 sm:px-6 py-4 sm:py-5 border-b border-line bg-surface">
                <div>
                    <h2 class="text-base sm:text-lg font-bold text-ink">Supplier Invoices</h2>
                    <p class="text-xs text-muted mt-0.5">Supplier invoices that include products from this receipt</p>
                </div>
            </div>
            <ul class="divide-y divide-line">
                @foreach($supplierInvoices as $supplierInvoice)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-5 sm:px-6 py-3.5">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <p class="text-sm font-bold text-ink tabular-nums">{{ $supplierInvoice->invoice_no }}</p>
                                <x-status-badge :status="$supplierInvoice->payment_status->value" :label="$supplierInvoice->payment_status->label()" />
                            </div>
                            <p class="text-xs text-muted tabular-nums mt-0.5">
                                {{ $supplierInvoice->invoice_date?->format('d M Y') ?? '—' }}
                                · Paid {{ \App\Helpers\Money::format($supplierInvoice->paid_amount) }}
                                · Due {{ \App\Helpers\Money::format($supplierInvoice->due_amount) }}
                            </p>
                        </div>
                        <div class="flex items-center gap-2 no-print">
                            @if((float) $supplierInvoice->due_amount > 0)
                                @can('create', \App\Models\PurchasePayment::class)
                                    <a href="{{ route('supplier-payments.create', ['invoice' => $supplierInvoice->id]) }}"
                                       class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-brand-500 px-3 py-1.5 text-xs font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                                        <x-icon name="wallet" class="size-3.5" />
                                        <span>Record Payment</span>
                                    </a>
                                @endcan
                            @endif
                            @if((float) $supplierInvoice->paid_amount > 0)
                                @can('viewAny', \App\Models\AccountTransaction::class)
                                    <a href="{{ route('transactions.index', ['search' => $supplierInvoice->invoice_no]) }}"
                                       class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-soft px-3 py-1.5 text-xs font-semibold text-ink hover:border-brand-500/40 hover:text-brand-500 transition-colors">
                                        <span>Finance Ledger</span>
                                    </a>
                                @endcan
                            @endif
                            <a href="{{ route('supplier-dues.show', $supplierInvoice) }}"
                               class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink shadow-2xs hover:border-brand-500/40 hover:text-brand-500 hover:bg-soft transition-colors">
                                <x-svg.eye class="size-3.5" />
                                <span>View invoice</span>
                            </a>
                        </div>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Line Items & Financial Breakdown Card --}}
    <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
        <div class="flex items-center justify-between gap-3 px-5 sm:px-6 py-4 sm:py-5 border-b border-line bg-surface">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">Received Products</h2>
                <p class="text-xs text-muted mt-0.5">{{ $order->items->count() }} {{ Str::plural('product', $order->items->count()) }} · {{ number_format($totalUnits) }} total {{ Str::plural('unit', $totalUnits) }}</p>
            </div>
        </div>

        @if($order->purchase_status->value === 'received' && $order->items->whereNotNull('product_id')->isNotEmpty())
            <div class="px-5 sm:px-6 py-3 border-b border-line bg-success/5 text-xs text-muted">
                <span class="font-semibold text-success">Added to stock:</span>
                the products were added to stock as pending IMEI units. Enter the IMEI of each unit from the Products section to complete them.
            </div>
        @endif

        <div class="max-w-full overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-line bg-canvas/40 text-xs font-semibold uppercase tracking-wider text-muted">
                        <th class="py-3.5 px-5 w-14">#</th>
                        <th class="py-3.5 px-5">Product</th>
                        <th class="py-3.5 px-5 text-right">Quantity</th>
                        <th class="py-3.5 px-5 text-right">Unit Price</th>
                        <th class="py-3.5 px-5 text-right">Subtotal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-surface">
                    @forelse($order->items as $index => $item)
                        <tr class="hover:bg-soft/40 transition-colors">
                            <td class="py-3.5 px-5 text-xs font-semibold text-muted tabular-nums">{{ $index + 1 }}</td>
                            <td class="py-3.5 px-5">
                                <div class="text-sm font-semibold text-ink">{{ $item->displayName() }}</div>
                                @if($item->unit?->unit)
                                    <div class="mt-0.5 inline-flex items-center rounded-md bg-soft px-2 py-0.5 text-[11px] font-medium text-muted border border-line">
                                        {{ $item->unit->unit }}
                                    </div>
                                @endif
                            </td>
                            <td class="py-3.5 px-5 text-right text-sm font-semibold text-ink tabular-nums">{{ number_format($item->quantity) }}</td>
                            <td class="py-3.5 px-5 text-right text-sm text-muted tabular-nums">{{ \App\Helpers\Money::format($item->unit_price) }}</td>
                            <td class="py-3.5 px-5 text-right text-sm font-bold text-ink tabular-nums">{{ \App\Helpers\Money::format($item->subtotal) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-10 px-6 text-center text-sm text-muted">
                                No products on this purchase receipt.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Financial Breakdown Footer --}}
        <div class="border-t border-line bg-canvas/30 p-5 sm:p-6">
            <div class="max-w-md ml-auto space-y-2.5 text-sm">
                <div class="flex items-center justify-between text-muted">
                    <span>Subtotal</span>
                    <span class="font-semibold text-ink tabular-nums">{{ \App\Helpers\Money::format($order->subtotal) }}</span>
                </div>
                <div class="flex items-center justify-between text-muted">
                    <span>Tax ({{ rtrim(rtrim(number_format((float) $order->tax_rate, 2), '0'), '.') }}%)</span>
                    <span class="font-semibold text-ink tabular-nums">{{ \App\Helpers\Money::format($order->tax_amount) }}</span>
                </div>
                <div class="pt-2.5 border-t border-line flex items-baseline justify-between">
                    <span class="font-bold text-ink">Grand Total</span>
                    <span class="text-xl font-extrabold text-brand-500 tabular-nums">{{ \App\Helpers\Money::format($order->grand_total) }}</span>
                </div>
            </div>
        </div>
    </div>
</div>

@if(request('print'))
    <script>
        window.addEventListener('load', function () {
            window.print();
        });
    </script>
@endif
@endsection
