@extends('layouts.app')

@section('title', $order->order_no)
@section('page_title', 'Sales Orders')

@section('content')
@php
    $primaryInvoice = $order->invoices->first();
    $isInvoiced = $order->status === \App\Enums\SalesOrderStatus::Invoiced;
    $isAwaitingPayment = in_array($order->status, [\App\Enums\SalesOrderStatus::Draft, \App\Enums\SalesOrderStatus::Confirmed], true);
    $allocations = $primaryInvoice ? $primaryInvoice->allocations : collect();
    $collectionsTotal = round((float) $allocations->sum('amount'), 2);
    $totalPaid = $primaryInvoice ? round((float) $primaryInvoice->paid_amount, 2) : 0.0;
    $initialDownPayment = max(0.0, round($totalPaid - $collectionsTotal, 2));
    $remainingDue = $primaryInvoice ? round((float) $primaryInvoice->payment_due, 2) : ($isAwaitingPayment ? round((float) $order->grand_total, 2) : 0.0);
    $canCollectDue = $primaryInvoice
        && $primaryInvoice->status === \App\Enums\SalesInvoiceStatus::Posted
        && $remainingDue > 0
        && (auth()->user()?->canAny(['customer-collections.manage', 'sales-invoices.manage']) ?? false);
    $paymentMethodLabel = filled($order->payment_method)
        ? (\App\Enums\PaymentMethod::tryFrom($order->payment_method)?->label() ?? $order->payment_method)
        : '—';
    $collectDuePayload = $canCollectDue ? [
        'invoiceId' => $primaryInvoice->id,
        'invoiceNo' => $primaryInvoice->invoice_no,
        'customerId' => $primaryInvoice->customer_id,
        'customerName' => $order->customer?->name ?? 'Walk-in Customer',
        'customerMobile' => $order->customer?->mobile ?? '',
        'locationId' => $primaryInvoice->location_id ?? $order->location_id,
        'locationName' => $primaryInvoice->location?->name ?? $order->location?->name ?? 'Assigned Branch',
        'grandTotal' => (float) $primaryInvoice->grand_total,
        'paidAmount' => (float) $primaryInvoice->paid_amount,
        'dueAmount' => (float) $primaryInvoice->payment_due,
    ] : null;
@endphp

<div class="space-y-6">
    {{-- Header --}}
    <div class="flex flex-col gap-4 2xl:flex-row 2xl:items-start 2xl:justify-between">
        <div class="min-w-0">
            <nav class="flex items-center gap-1.5 text-xs text-muted mb-2" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <span class="text-muted">Sales</span>
                <span class="text-muted/60">/</span>
                <a href="{{ route('sales-orders.index') }}" class="hover:text-brand-500 transition-colors">Sales Orders</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink tabular-nums">{{ $order->order_no }}</span>
            </nav>

            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink whitespace-nowrap tabular-nums">
                    {{ $order->order_no }}
                </h1>
                <div class="flex items-center gap-2 shrink-0">
                    <x-status-badge :status="$order->status->value" :label="$order->status->label()" />
                    @if($primaryInvoice && $order->status !== \App\Enums\SalesOrderStatus::Cancelled)
                        <x-status-badge :status="$primaryInvoice->payment_status->badge()" :label="$primaryInvoice->payment_status->label()" />
                    @endif
                </div>
            </div>

            <p class="text-xs sm:text-sm text-muted mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1">
                <span class="tabular-nums">{{ $order->order_date->format('d/m/Y h:i A') }}</span>
                @if($order->expected_date)
                    <span>·</span>
                    <span class="tabular-nums">Expected {{ $order->expected_date->format('d/m/Y') }}</span>
                @endif
                <span>·</span>
                <span class="font-medium text-ink">{{ $order->location?->name ?? '—' }}</span>
                <span>·</span>
                <span>Created by {{ $order->creator?->name ?? '—' }}</span>
            </p>
        </div>

        <div class="flex items-center gap-2 flex-wrap shrink-0">
            <a href="{{ route('sales-orders.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                <x-svg.arrow-left class="size-4" />
                <span>Back</span>
            </a>

            @if($canCollectDue)
                <button type="button"
                        @click="$dispatch('open-collect-due', @js($collectDuePayload))"
                        class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-warning hover:bg-warning/90 px-4 py-2.5 text-xs sm:text-sm font-semibold text-white shadow-sm transition-colors cursor-pointer">
                    <x-icon name="wallet" class="size-4" />
                    <span>Collect Due ({{ \App\Helpers\Money::format($remainingDue) }})</span>
                </button>
            @endif

            @if($primaryInvoice)
                @can('view', $primaryInvoice)
                    <a href="{{ route('sales-invoices.show', $primaryInvoice) }}"
                       class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                        <x-icon name="enquiries" class="size-4" />
                        <span>View Invoice</span>
                    </a>
                    <a href="{{ route('sales-invoices.print', $primaryInvoice) }}" target="_blank"
                       class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 hover:bg-brand-600 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm transition-colors">
                        <x-icon name="enquiries" class="size-4" />
                        <span>Print e-Invoice</span>
                    </a>
                @endcan
            @endif

            @can('update', $order)
                @if($isAwaitingPayment)
                    <button type="submit" form="payment-form"
                            class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 hover:bg-brand-600 px-5 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm transition-colors cursor-pointer">
                        <x-icon name="check" class="size-4" />
                        <span>Confirm Payment &amp; Generate Invoice</span>
                    </button>
                @endif

                @if($order->status->isEditable())
                    <a href="{{ route('sales-orders.edit', $order) }}"
                       class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                        <x-icon name="settings" class="size-4" />
                        <span>Edit</span>
                    </a>
                    <x-confirm-delete :action="route('sales-orders.destroy', $order)" label="Delete" confirm-text="Delete Order" />
                @endif

                @if($order->status !== \App\Enums\SalesOrderStatus::Cancelled)
                    <form method="POST" action="{{ route('sales-orders.cancel', $order) }}" class="inline"
                          onsubmit="return confirm('Cancel this sales order? Any generated invoice will be voided and stock restored.')">
                        @csrf
                        @method('PATCH')
                        <button type="submit"
                                class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-danger/30 bg-danger/10 px-4 py-2.5 text-xs sm:text-sm font-semibold text-danger hover:bg-danger/15 transition-colors cursor-pointer">
                            <span>Cancel</span>
                        </button>
                    </form>
                @endif
            @endcan
        </div>
    </div>

    @if(session('error'))
        <div class="rounded-3xl border border-danger/30 bg-danger/10 px-5 py-4 text-sm font-semibold text-danger">{{ session('error') }}</div>
    @endif

    {{-- Top Payment & Invoice Overview Strip (Above the Fold) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        {{-- Card 1: Order Total --}}
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-muted">Order Total</p>
                <span class="flex size-8 items-center justify-center rounded-xl bg-brand-500/10 text-brand-500">
                    <x-icon name="cart" class="size-4" />
                </span>
            </div>
            <p class="mt-2 text-2xl font-extrabold text-ink tabular-nums">{{ \App\Helpers\Money::format($order->grand_total) }}</p>
            <p class="mt-2 text-[11px] text-muted tabular-nums">
                {{ $order->items->count() }} {{ \Illuminate\Support\Str::plural('item', $order->items->count()) }}
                @if((float) $order->discount_amount > 0)
                    · Disc {{ \App\Helpers\Money::format($order->discount_amount) }}
                @endif
            </p>
        </div>

        {{-- Card 2: Total Paid & Down Payment --}}
        <div class="rounded-3xl border border-success/25 bg-success/5 p-5 shadow-card">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-muted">Total Paid</p>
                <span class="flex size-8 items-center justify-center rounded-xl bg-success/15 text-success">
                    <x-icon name="wallet" class="size-4" />
                </span>
            </div>
            <p class="mt-2 text-2xl font-extrabold text-success tabular-nums">{{ \App\Helpers\Money::format($totalPaid) }}</p>
            <p class="mt-2 text-[11px] text-muted tabular-nums">
                @if($initialDownPayment > 0 && $collectionsTotal > 0)
                    Down payment {{ \App\Helpers\Money::format($initialDownPayment) }} · Due paid {{ \App\Helpers\Money::format($collectionsTotal) }}
                @elseif($initialDownPayment > 0)
                    {{ $remainingDue > 0 ? 'Down payment at sale' : 'Paid at sale' }} ({{ $paymentMethodLabel }})
                @elseif($collectionsTotal > 0)
                    Collected via {{ $allocations->count() }} {{ \Illuminate\Support\Str::plural('payment', $allocations->count()) }}
                @elseif($isAwaitingPayment)
                    Awaiting payment confirmation
                @else
                    No payment received yet
                @endif
            </p>
        </div>

        {{-- Card 3: Remaining Due --}}
        <div class="rounded-3xl border {{ $remainingDue > 0 && $order->status !== \App\Enums\SalesOrderStatus::Cancelled ? 'border-danger/25 bg-danger/5' : 'border-line bg-surface' }} p-5 shadow-card">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-muted">Remaining Due</p>
                @if($canCollectDue)
                    <button type="button"
                            @click="$dispatch('open-collect-due', @js($collectDuePayload))"
                            class="rounded-lg bg-warning hover:bg-warning/90 px-2.5 py-1 text-[11px] font-bold text-white transition-colors cursor-pointer">
                        Collect Due
                    </button>
                @endif
            </div>
            <p class="mt-2 text-2xl font-extrabold tabular-nums {{ $remainingDue > 0 && $order->status !== \App\Enums\SalesOrderStatus::Cancelled ? 'text-danger' : 'text-ink' }}">
                {{ \App\Helpers\Money::format($order->status === \App\Enums\SalesOrderStatus::Cancelled ? 0 : $remainingDue) }}
            </p>
            <p class="mt-2 text-[11px] text-muted">
                @if($order->status === \App\Enums\SalesOrderStatus::Cancelled)
                    Order cancelled &amp; invoice voided
                @elseif($isAwaitingPayment)
                    Invoice will generate on confirmation
                @elseif($remainingDue > 0)
                    Open balance on {{ $primaryInvoice?->invoice_no ?? 'invoice' }}
                @else
                    Settled in full {{ $order->paid_at ? '· ' . $order->paid_at->format('d/m/Y') : '' }}
                @endif
            </p>
        </div>

        {{-- Card 4: Linked Invoice --}}
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <div class="flex items-center justify-between gap-2">
                <p class="text-xs font-semibold uppercase tracking-wider text-muted">Generated Invoice</p>
                @if($primaryInvoice)
                    <x-status-badge :status="$primaryInvoice->status->value" :label="$primaryInvoice->status->label()" />
                @endif
            </div>
            @if($primaryInvoice)
                <div class="mt-2">
                    @can('view', $primaryInvoice)
                        <a href="{{ route('sales-invoices.show', $primaryInvoice) }}"
                           class="text-lg font-extrabold text-brand-500 hover:underline tabular-nums whitespace-nowrap">
                            {{ $primaryInvoice->invoice_no }}
                        </a>
                    @else
                        <span class="text-lg font-extrabold text-ink tabular-nums whitespace-nowrap">{{ $primaryInvoice->invoice_no }}</span>
                    @endcan
                </div>
                <div class="mt-2 flex items-center gap-3 text-[11px] font-semibold">
                    @can('view', $primaryInvoice)
                        <a href="{{ route('sales-invoices.show', $primaryInvoice) }}" class="text-brand-500 hover:underline">Open Invoice</a>
                        <span class="text-line">•</span>
                        <a href="{{ route('sales-invoices.print', $primaryInvoice) }}" target="_blank" class="text-ink hover:text-brand-500 transition-colors">Print e-Invoice</a>
                    @endcan
                </div>
            @else
                <p class="mt-2 text-lg font-bold text-muted">Not Generated</p>
                <p class="mt-2 text-[11px] text-muted">Confirm payment to issue invoice &amp; stock</p>
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">
        {{-- Main Left Column: Payment History + Order Items --}}
        <div class="xl:col-span-2 space-y-6">
            {{-- Payment & Down Payment History (Always visible for Invoiced/Cancelled orders) --}}
            @if($primaryInvoice)
                <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                    <div class="flex flex-wrap items-center justify-between gap-3 px-5 sm:px-6 py-4 border-b border-line">
                        <div class="flex items-center gap-3">
                            <div class="flex size-9 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                                <x-icon name="wallet" class="size-4" />
                            </div>
                            <div>
                                <h2 class="text-base sm:text-lg font-bold text-ink">Payment &amp; Down Payment History</h2>
                                <p class="text-xs text-muted">Initial payment at sale and all subsequent due collections for {{ $primaryInvoice->invoice_no }}.</p>
                            </div>
                        </div>

                        @if($canCollectDue)
                            <button type="button"
                                    @click="$dispatch('open-collect-due', @js($collectDuePayload))"
                                    class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-warning hover:bg-warning/90 px-3.5 py-2 text-xs font-semibold text-white shadow-xs transition-colors cursor-pointer">
                                <x-icon name="plus" class="size-3.5" />
                                <span>Collect Due</span>
                            </button>
                        @endif
                    </div>

                    @if($initialDownPayment > 0 || $allocations->isNotEmpty())
                        <div class="divide-y divide-line">
                            {{-- Initial Down Payment / Sale Payment Row --}}
                            @if($initialDownPayment > 0)
                                <div class="px-5 sm:px-6 py-4 flex flex-wrap items-center justify-between gap-3 bg-success/[0.03]">
                                    <div class="flex items-center gap-3 min-w-0">
                                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-success/15 text-success font-bold text-xs">
                                            <x-icon name="check" class="size-4" />
                                        </span>
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <p class="text-sm font-bold text-ink">
                                                    {{ ($remainingDue > 0 || $allocations->isNotEmpty()) ? 'Down Payment (At Sale)' : 'Full Payment (At Sale)' }}
                                                </p>
                                                <span class="inline-flex items-center rounded-full bg-success/10 px-2.5 py-0.5 text-[11px] font-semibold text-success">
                                                    {{ $paymentMethodLabel }}
                                                </span>
                                            </div>
                                            <p class="text-xs text-muted mt-0.5 tabular-nums">
                                                {{ $primaryInvoice->invoice_date?->format('d/m/Y h:i A') ?? $order->order_date->format('d/m/Y h:i A') }}
                                                · Ref: {{ $primaryInvoice->invoice_no }}
                                            </p>
                                        </div>
                                    </div>
                                    <div class="text-right shrink-0">
                                        <p class="text-base font-extrabold text-success tabular-nums">+{{ \App\Helpers\Money::format($initialDownPayment) }}</p>
                                        <p class="text-[11px] text-muted">Recorded at checkout</p>
                                    </div>
                                </div>
                            @endif

                            {{-- Subsequent Due Collections --}}
                            @foreach($allocations as $allocation)
                                @php $collection = $allocation->customerCollection; @endphp
                                <div class="px-5 sm:px-6 py-4 flex flex-wrap items-center justify-between gap-3 hover:bg-soft/30 transition-colors">
                                    <div class="flex items-center gap-3 min-w-0">
                                        <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand-500/10 text-brand-500 font-bold text-xs">
                                            <x-icon name="wallet" class="size-4" />
                                        </span>
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-2">
                                                @if($collection)
                                                    <a href="{{ route('customer-collections.show', $collection) }}"
                                                       class="text-sm font-bold text-brand-500 hover:underline tabular-nums">
                                                        {{ $collection->collection_no }}
                                                    </a>
                                                @else
                                                    <span class="text-sm font-bold text-ink">Collection #{{ $allocation->customer_collection_id }}</span>
                                                @endif
                                                @if($collection?->method)
                                                    <span class="inline-flex items-center rounded-full bg-soft px-2.5 py-0.5 text-[11px] font-semibold text-ink border border-line">
                                                        {{ $collection->method->label() }}
                                                    </span>
                                                @endif
                                                @if(filled($collection?->reference_no))
                                                    <span class="text-[11px] font-medium text-muted tabular-nums">Ref: {{ $collection->reference_no }}</span>
                                                @endif
                                            </div>
                                            <p class="text-xs text-muted mt-0.5 tabular-nums">
                                                {{ $collection?->collection_date?->format('d/m/Y h:i A') ?? '—' }}
                                                @if(filled($collection?->note))
                                                    · {{ $collection->note }}
                                                @endif
                                            </p>
                                        </div>
                                    </div>
                                    <div class="flex items-center gap-3 shrink-0">
                                        <div class="text-right">
                                            <p class="text-base font-extrabold text-success tabular-nums">+{{ \App\Helpers\Money::format($allocation->amount) }}</p>
                                            <p class="text-[11px] text-muted">Due collection</p>
                                        </div>
                                        @if($collection)
                                            <a href="{{ route('customer-collections.receipt', $collection) }}" target="_blank"
                                               class="rounded-lg border border-line bg-soft px-2.5 py-1.5 text-[11px] font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors">
                                                Receipt
                                            </a>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="px-5 sm:px-6 py-6 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-canvas/20">
                            <div>
                                <p class="text-sm font-semibold text-ink">No payment received yet</p>
                                <p class="text-xs text-muted mt-0.5">The full invoice balance of {{ \App\Helpers\Money::format($remainingDue) }} is currently on Due.</p>
                            </div>
                            @if($canCollectDue)
                                <button type="button"
                                        @click="$dispatch('open-collect-due', @js($collectDuePayload))"
                                        class="btn-scale self-start sm:self-auto inline-flex items-center gap-1.5 rounded-xl bg-warning hover:bg-warning/90 px-4 py-2 text-xs font-semibold text-white transition-colors cursor-pointer">
                                    <x-icon name="wallet" class="size-3.5" />
                                    <span>Record First Payment</span>
                                </button>
                            @endif
                        </div>
                    @endif
                </div>
            @endif

            {{-- Order Items --}}
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                <div class="px-5 sm:px-6 py-4 border-b border-line flex items-center justify-between gap-2">
                    <h2 class="text-base sm:text-lg font-bold text-ink">Order Items</h2>
                    <span class="text-xs font-semibold text-muted tabular-nums">{{ $order->items->sum('quantity') }} unit(s)</span>
                </div>
                <div class="max-w-full overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-line bg-canvas/40 text-xs font-semibold uppercase tracking-wider text-muted">
                                <th class="py-3 px-5 w-12">#</th>
                                <th class="py-3 px-5">Product</th>
                                <th class="py-3 px-5 text-center w-24">Qty</th>
                                <th class="py-3 px-5 text-right w-32">Rate</th>
                                <th class="py-3 px-5 text-right w-32">Discount</th>
                                <th class="py-3 px-5 text-right w-36">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach($order->items as $index => $item)
                                <tr>
                                    <td class="py-3.5 px-5 text-xs font-semibold text-muted tabular-nums">{{ $index + 1 }}</td>
                                    <td class="py-3.5 px-5">
                                        @php
                                            $prod = $item->unit?->product;
                                            $specs = array_filter([
                                                $prod?->brand?->name,
                                                $prod?->model,
                                                $prod?->storage,
                                                $prod?->color,
                                                $prod?->product_id ? 'SKU: ' . $prod->product_id : null,
                                            ]);
                                        @endphp
                                        <div class="text-sm font-semibold text-ink">{{ $item->unit?->displayName() ?? 'Unknown product' }}</div>
                                        @if(! empty($specs))
                                            <div class="text-[11px] text-muted mt-0.5">{{ implode(' · ', $specs) }}</div>
                                        @else
                                            <div class="text-[11px] text-muted">{{ $item->unit?->unit }}</div>
                                        @endif
                                    </td>
                                    <td class="py-3.5 px-5 text-center text-sm text-ink tabular-nums">{{ $item->quantity }}</td>
                                    <td class="py-3.5 px-5 text-right text-sm text-ink tabular-nums whitespace-nowrap">{{ \App\Helpers\Money::format($item->unit_price) }}</td>
                                    <td class="py-3.5 px-5 text-right text-sm text-ink tabular-nums whitespace-nowrap">{{ \App\Helpers\Money::format($item->discount) }}</td>
                                    <td class="py-3.5 px-5 text-right text-sm font-bold text-ink tabular-nums whitespace-nowrap">{{ \App\Helpers\Money::format($item->subtotal) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($order->note)
                    <div class="px-5 sm:px-6 py-4 border-t border-line bg-canvas/20">
                        <p class="text-xs font-semibold uppercase tracking-wider text-muted mb-1">Note</p>
                        <p class="text-sm text-ink">{{ $order->note }}</p>
                    </div>
                @endif
            </div>
        </div>

        {{-- Right Sidebar Column: Confirm Payment (Draft), Financial Summary, Customer, Finance Ledger --}}
        <div class="space-y-6">
            @if($isAwaitingPayment)
                @can('update', $order)
                    <div class="rounded-3xl border border-brand-500/25 bg-surface p-5 sm:p-6 shadow-card"
                         x-data="{
                             method: @js(old('payment_method', 'cash')),
                             grandTotal: {{ (float) $order->grand_total }},
                             previousDueAvailable: {{ (float) ($customerPreviousDue ?? 0) }},
                             previousDuePaid: {{ (float) old('previous_due_paid', 0) }},
                             amountReceived: @js(old('amount_received', number_format((float) $order->grand_total, 2, '.', ''))),
                             get isDue() { return this.method === 'due'; },
                             get effectivePrevDue() { return Math.min(this.previousDueAvailable, Math.max(0, parseFloat(this.previousDuePaid) || 0)); },
                             get totalPayable() { return Math.round((this.grandTotal + this.effectivePrevDue) * 100) / 100; },
                             get remainingDue() {
                                 const rec = Math.max(0, parseFloat(this.amountReceived) || 0);
                                 return Math.max(0, Math.round((this.totalPayable - rec) * 100) / 100);
                             },
                             onMethodChange() {
                                 if (this.isDue) {
                                     this.amountReceived = this.effectivePrevDue.toFixed(2);
                                 } else {
                                     this.amountReceived = this.totalPayable.toFixed(2);
                                 }
                             },
                             fmt(v) {
                                 return typeof window.formatBDT === 'function'
                                     ? window.formatBDT(v)
                                     : '৳' + (parseFloat(v) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                             }
                         }">
                        <div class="flex items-center gap-2.5 pb-4 mb-4 border-b border-line">
                            <span class="flex size-8 items-center justify-center rounded-xl bg-brand-500/10 text-brand-500">
                                <x-icon name="check" class="size-4" />
                            </span>
                            <div>
                                <h2 class="text-base font-bold text-ink">Confirm Payment</h2>
                                <p class="text-[11px] text-muted">Post invoice &amp; issue stock in one step</p>
                            </div>
                        </div>
                        <p class="text-xs text-muted mb-4 leading-relaxed">
                            Select a payment method to generate and post the invoice. Choose <strong>Due</strong> to record a down payment (or ৳0.00) and track the remaining balance.
                        </p>
                        <form id="payment-form" method="POST" action="{{ route('sales-orders.confirm', $order) }}" class="space-y-4">
                            @csrf
                            @method('PATCH')

                            <div>
                                <label for="payment_method" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Payment Method<span class="text-danger">*</span>
                                </label>
                                <select id="payment_method" name="payment_method" required x-model="method" @change="onMethodChange()"
                                        class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('payment_method') border-danger @enderror">
                                    <option value="">Please Select</option>
                                    @foreach(\App\Enums\PaymentMethod::options() as $value => $label)
                                        <option value="{{ $value }}" @selected(old('payment_method', 'cash') === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                                @error('payment_method')
                                    <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                                @enderror
                            </div>

                            @if(($customerPreviousDue ?? 0) > 0)
                                <div class="rounded-2xl border border-warning/25 bg-warning/5 p-3.5 space-y-2">
                                    <div class="flex items-center justify-between text-xs">
                                        <span class="font-semibold text-warning">Customer Previous Due</span>
                                        <span class="font-bold text-ink tabular-nums">{{ \App\Helpers\Money::format($customerPreviousDue) }}</span>
                                    </div>
                                    <div>
                                        <label for="previous_due_paid" class="block text-[11px] font-semibold text-muted mb-1">Settle Previous Due Now (Optional)</label>
                                        <input type="number" id="previous_due_paid" name="previous_due_paid" step="0.01" min="0" max="{{ $customerPreviousDue }}"
                                               x-model.number="previousDuePaid" @input="if (!isDue) amountReceived = totalPayable.toFixed(2)"
                                               class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm font-semibold text-ink tabular-nums">
                                    </div>
                                </div>
                            @endif

                            <div>
                                <label for="amount_received" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    <span x-text="isDue ? 'Down Payment Received' : 'Amount Received'">Amount Received</span><span class="text-danger">*</span>
                                </label>
                                <div class="relative flex items-center">
                                    <span class="absolute left-3.5 text-sm font-bold text-muted pointer-events-none">৳</span>
                                    <input type="number" id="amount_received" name="amount_received" step="0.01" min="0" required
                                           x-model="amountReceived"
                                           class="w-full rounded-xl border border-line bg-surface pl-8 pr-3.5 py-2.5 text-sm font-semibold text-ink tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('amount_received') border-danger @enderror">
                                </div>
                                <div class="mt-2 flex items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold"
                                     :class="remainingDue <= 0.009 ? 'bg-success/10 text-success' : 'bg-warning/10 text-warning'">
                                    <span x-text="remainingDue <= 0.009 ? 'Paid in Full' : 'Invoice Due After Confirmation'"></span>
                                    <span class="tabular-nums font-bold" x-text="fmt(remainingDue)"></span>
                                </div>
                                @error('amount_received')
                                    <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                        </form>
                    </div>
                @endcan
            @endif

            {{-- Order Financial Summary --}}
            <div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card">
                <h2 class="text-base font-bold text-ink pb-4 mb-4 border-b border-line">Order Summary</h2>
                <dl class="space-y-3 text-sm">
                    <div class="flex items-center justify-between">
                        <dt class="text-muted">Subtotal</dt>
                        <dd class="font-semibold text-ink tabular-nums">{{ \App\Helpers\Money::format($order->subtotal) }}</dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-muted">Discount</dt>
                        <dd class="font-semibold text-ink tabular-nums">{{ \App\Helpers\Money::format($order->discount_amount) }}</dd>
                    </div>
                    <div class="flex items-center justify-between">
                        <dt class="text-muted">Tax ({{ $order->tax_rate }}%)</dt>
                        <dd class="font-semibold text-ink tabular-nums">{{ \App\Helpers\Money::format($order->tax_amount) }}</dd>
                    </div>
                    <div class="flex items-center justify-between pt-3 border-t border-line">
                        <dt class="font-bold text-ink">Grand Total</dt>
                        <dd class="text-lg font-extrabold text-ink tabular-nums">{{ \App\Helpers\Money::format($order->grand_total) }}</dd>
                    </div>
                    @if($primaryInvoice)
                        @if((float) $primaryInvoice->credit_amount > 0)
                            <div class="flex items-center justify-between">
                                <dt class="text-muted">Return Credits</dt>
                                <dd class="font-semibold text-warning tabular-nums">−{{ \App\Helpers\Money::format($primaryInvoice->credit_amount) }}</dd>
                            </div>
                        @endif
                        <div class="flex items-center justify-between">
                            <dt class="text-muted">Total Paid</dt>
                            <dd class="font-semibold text-success tabular-nums">{{ \App\Helpers\Money::format($totalPaid) }}</dd>
                        </div>
                        <div class="flex items-center justify-between">
                            <dt class="font-bold text-ink">Balance Due</dt>
                            <dd class="text-base font-extrabold tabular-nums {{ $remainingDue > 0 ? 'text-danger' : 'text-success' }}">
                                {{ \App\Helpers\Money::format($remainingDue) }}
                            </dd>
                        </div>
                        @if($order->paid_at)
                            <div class="flex items-center justify-between pt-2 border-t border-line/60">
                                <dt class="text-muted">Paid At</dt>
                                <dd class="font-semibold text-ink tabular-nums">{{ $order->paid_at->format('d/m/Y H:i') }}</dd>
                            </div>
                        @endif
                    @endif
                </dl>
            </div>

            {{-- Customer Card --}}
            <div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card">
                <h2 class="text-base font-bold text-ink pb-4 mb-4 border-b border-line">Customer</h2>
                <div class="flex items-center gap-3">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 font-bold">
                        {{ strtoupper(substr($order->customer?->name ?? '?', 0, 1)) }}
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-ink">{{ $order->customer?->name ?? '—' }}</p>
                        <p class="text-xs text-muted tabular-nums">{{ $order->customer?->mobile ?? '—' }}</p>
                        @if(filled($order->customer?->email))
                            <p class="text-xs text-muted truncate">{{ $order->customer->email }}</p>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Finance Ledger --}}
            @if(isset($financeTransactions) && $financeTransactions->isNotEmpty())
                <div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card">
                    <div class="flex items-center justify-between gap-2 pb-4 mb-4 border-b border-line">
                        <h2 class="text-base font-bold text-ink">Finance Ledger</h2>
                        @can('viewAny', \App\Models\AccountTransaction::class)
                            <a href="{{ route('transactions.index', ['search' => $primaryInvoice?->invoice_no]) }}"
                               class="text-xs font-semibold text-brand-500 hover:underline">
                                View in Finance
                            </a>
                        @endcan
                    </div>
                    <ul class="space-y-3">
                        @foreach($financeTransactions as $tx)
                            <li class="rounded-2xl border border-line bg-soft/50 p-3 text-xs space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-bold text-ink tabular-nums">{{ $tx->reference_no }}</span>
                                    <span class="font-bold text-success tabular-nums">+{{ \App\Helpers\Money::format($tx->amount) }}</span>
                                </div>
                                <div class="flex items-center justify-between gap-2 text-muted">
                                    <span>{{ $tx->account?->name ?? '—' }} · {{ $tx->category }}</span>
                                    <x-status-badge :status="$tx->status->value" :label="$tx->status->label()" />
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
</div>

@if($canCollectDue)
    <x-sales.collect-due-modal />
@endif
@endsection
