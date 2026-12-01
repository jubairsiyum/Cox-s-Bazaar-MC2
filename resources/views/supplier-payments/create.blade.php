@extends('layouts.app')

@section('title', 'Record Supplier Payment — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Supplier Payments')

@section('content')
@php
    $selectedSupplier = collect($suppliers)->first(fn ($supplier) => (int) $supplier->id === (int) $selectedSupplierId);

    $openInvoices = collect($invoices)->map(function ($invoice) {
        $invoiceDate = data_get($invoice, 'invoice_date');
        $location = data_get($invoice, 'location');

        return [
            'id' => (int) data_get($invoice, 'id'),
            'invoice_no' => (string) data_get($invoice, 'invoice_no'),
            'invoice_date' => $invoiceDate instanceof \DateTimeInterface ? $invoiceDate->format('d M Y') : (string) $invoiceDate,
            'total_amount' => (float) data_get($invoice, 'total_amount'),
            'paid_amount' => (float) data_get($invoice, 'paid_amount'),
            'due_amount' => (float) data_get($invoice, 'due_amount'),
            'location' => is_string($location) ? $location : (string) data_get($invoice, 'location.name', ''),
        ];
    })->values();

    $initialAllocations = collect(old('allocations', []))
        ->filter(fn ($amount) => $amount !== null && $amount !== '')
        ->map(fn ($amount) => (float) $amount)
        ->all();

    if ($initialAllocations === [] && $prefillInvoiceId) {
        $prefillInvoice = $openInvoices->firstWhere('id', (int) $prefillInvoiceId);

        if ($prefillInvoice) {
            $initialAllocations = [(int) $prefillInvoice['id'] => $prefillInvoice['due_amount']];
        }
    }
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
                <span class="font-medium text-ink">Record Payment</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Record Supplier Payment</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20">
                    Clears Supplier Invoices
                </span>
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">Choose a supplier, then allocate the payment across its open supplier invoices, paid from one of your cash or bank accounts.</p>
        </div>

        <a href="{{ route('supplier-payments.index') }}"
           class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors shrink-0">
            <x-svg.arrow-left class="size-4" />
            <span>Back to Supplier Payments</span>
        </a>
    </div>

    {{-- Validation Summary --}}
    @if ($errors->any())
        <div class="rounded-2xl border border-danger/30 bg-danger/10 p-4 flex items-start gap-3">
            <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-danger/15 text-danger">
                <x-icon name="alert-triangle" class="size-4" />
            </div>
            <div class="min-w-0 flex-1">
                <p class="text-sm font-bold text-danger">Please Enter Valid Data</p>
                <ul class="mt-1 list-disc list-inside space-y-0.5 text-xs text-ink/90">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    {{-- Step 1: Supplier Picker --}}
    <div class="rounded-3xl border border-line bg-surface p-6 sm:p-8 shadow-card">
        <div class="flex items-center gap-3 pb-5 mb-6 border-b border-line">
            <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                <x-icon name="truck" class="size-5" />
            </div>
            <div>
                <h2 class="text-base font-bold text-ink">Step 1 — Choose Supplier</h2>
                <p class="text-xs text-muted mt-0.5">The open supplier invoices of the selected supplier load automatically.</p>
            </div>
        </div>

        <form method="GET" action="{{ route('supplier-payments.create') }}" class="grid grid-cols-1 md:grid-cols-3 gap-5 items-end">
            <div class="md:col-span-2">
                <label for="supplier_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Supplier <span class="text-danger">*</span>
                </label>
                <select id="supplier_id" name="supplier_id" onchange="this.form.submit()" required
                        class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer">
                    <option value="">Please Select</option>
                    @foreach($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected((int) $selectedSupplierId === (int) $supplier->id)>
                            {{ $supplier->name }} ({{ $supplier->supplier_id }}) — due {{ \App\Helpers\Money::format($supplier->purchase_due) }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <button type="submit"
                        class="btn-scale w-full inline-flex items-center justify-center gap-2 rounded-2xl border border-line bg-surface px-5 py-2.5 text-xs sm:text-sm font-semibold text-ink hover:bg-soft hover:text-brand-500 transition-colors cursor-pointer">
                    <x-icon name="search" class="size-4" />
                    <span>Load Invoices</span>
                </button>
            </div>
        </form>
    </div>

    @if($selectedSupplier)
        @if($openInvoices->isEmpty())
            <div class="rounded-3xl border border-line bg-surface p-6 sm:p-8 shadow-card">
                <x-empty-state message="{{ $selectedSupplier->name }} has no open supplier invoices to pay." />
            </div>
        @else
            <form method="POST" action="{{ route('supplier-payments.store') }}"
                  x-data="paymentAllocationForm({
                      invoices: @js($openInvoices),
                      allocations: @js((object) $initialAllocations)
                  })"
                  class="space-y-6">
                @csrf
                <input type="hidden" name="supplier_id" value="{{ $selectedSupplier->id }}">

                {{-- Step 2: Allocation grid --}}
                <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between px-5 sm:px-6 py-4 sm:py-5 border-b border-line">
                        <div class="flex items-center gap-3">
                            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-warning/10 text-warning ring-1 ring-warning/20">
                                <x-icon name="enquiries" class="size-5" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-base sm:text-lg font-bold text-ink">Step 2 — Allocate to Supplier Invoices</h3>
                                <p class="text-xs text-muted tabular-nums">
                                    {{ $selectedSupplier->name }} — purchase due {{ \App\Helpers\Money::format($selectedSupplier->purchase_due) }}
                                </p>
                            </div>
                        </div>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-bold text-brand-500 ring-1 ring-brand-500/20 tabular-nums"
                              x-text="'Allocated: ' + formatMoney(allocatedTotal) + ' · ' + tickedCount + (tickedCount === 1 ? ' invoice' : ' invoices')"></span>
                    </div>

                    <div class="max-w-full overflow-x-auto">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-line bg-canvas/40 text-xs font-semibold uppercase tracking-wider text-muted">
                                    <th class="py-3.5 px-5 w-12">
                                        <span class="sr-only">Select</span>
                                    </th>
                                    <th class="py-3.5 px-5">Supplier Invoice</th>
                                    <th class="py-3.5 px-5 text-right w-32">Total</th>
                                    <th class="py-3.5 px-5 text-right w-32">Paid</th>
                                    <th class="py-3.5 px-5 text-right w-32">Due</th>
                                    <th class="py-3.5 px-5 w-44">Pay Amount</th>
                                    <th class="py-3.5 px-5 w-24"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                <template x-for="invoice in invoices" :key="invoice.id">
                                    <tr class="transition-colors" :class="rows[invoice.id].ticked ? 'bg-brand-500/5' : 'hover:bg-soft/40'">
                                        <td class="py-3 px-5">
                                            <input type="checkbox"
                                                   :checked="rows[invoice.id].ticked"
                                                   @change="toggle(invoice)"
                                                   class="size-4 rounded border-line text-brand-500 focus:ring-2 focus:ring-brand-500/20 cursor-pointer"
                                                   :aria-label="'Select ' + invoice.invoice_no">
                                        </td>
                                        <td class="py-3 px-5">
                                            <div class="text-sm font-bold text-ink tabular-nums" x-text="invoice.invoice_no"></div>
                                            <div class="text-[11px] text-muted">
                                                <span x-text="invoice.invoice_date"></span>
                                                <span x-show="invoice.location" x-text="' · ' + invoice.location"></span>
                                            </div>
                                        </td>
                                        <td class="py-3 px-5 text-right text-sm text-ink tabular-nums" x-text="formatMoney(invoice.total_amount)"></td>
                                        <td class="py-3 px-5 text-right text-sm text-success tabular-nums" x-text="formatMoney(invoice.paid_amount)"></td>
                                        <td class="py-3 px-5 text-right text-sm font-semibold text-danger tabular-nums" x-text="formatMoney(invoice.due_amount)"></td>
                                        <td class="py-3 px-5">
                                            <input type="number" min="0.01" step="0.01" :max="invoice.due_amount"
                                                   :name="`allocations[${invoice.id}]`"
                                                   :disabled="!rows[invoice.id].ticked"
                                                   x-model.number="rows[invoice.id].amount"
                                                   placeholder="0.00"
                                                   class="w-36 rounded-xl border border-line bg-surface px-3 py-2 text-sm font-semibold text-ink tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20 disabled:cursor-not-allowed disabled:bg-soft disabled:text-muted"
                                                   :class="isInvalid(invoice) ? 'border-danger' : ''">
                                            <p x-show="isInvalid(invoice)" x-cloak class="mt-1 text-[11px] font-medium text-danger">
                                                Enter an amount between 0.01 and <span x-text="formatMoney(invoice.due_amount)"></span>.
                                            </p>
                                        </td>
                                        <td class="py-3 px-5">
                                            <button type="button" @click="payFull(invoice)"
                                                    class="rounded-lg border border-line bg-soft px-2 py-1 text-[11px] font-semibold text-muted hover:border-brand-500 hover:text-brand-500 transition-colors cursor-pointer">
                                                Pay full due
                                            </button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div x-show="tickedCount === 0" x-cloak class="px-6 py-4 text-center text-xs text-muted bg-canvas/20 border-t border-line">
                        Tick one or more invoices above to allocate this payment. Amounts default to the full due.
                    </div>

                    @error('allocations')
                        <div class="px-5 sm:px-6 py-3 border-t border-danger/20 bg-danger/5">
                            <p class="text-xs font-medium text-danger">{{ $message }}</p>
                        </div>
                    @enderror
                    @foreach ($errors->get('allocations.*') as $messages)
                        @foreach ($messages as $message)
                            <div class="px-5 sm:px-6 py-3 border-t border-danger/20 bg-danger/5">
                                <p class="text-xs font-medium text-danger">{{ $message }}</p>
                            </div>
                        @endforeach
                    @endforeach
                </div>

                {{-- Payment details --}}
                <div class="rounded-3xl border border-line bg-surface p-6 sm:p-8 shadow-card">
                    <div class="flex items-center gap-3 pb-5 mb-6 border-b border-line">
                        <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                            <x-icon name="payments" class="size-5" />
                        </div>
                        <div>
                            <h2 class="text-base font-bold text-ink">Step 3 — Payment Details</h2>
                            <p class="text-xs text-muted mt-0.5">Date, paying account and reference for this payment.</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div>
                            <label for="payment_date" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                Payment Date <span class="text-danger">*</span>
                            </label>
                            <input type="date" id="payment_date" name="payment_date" value="{{ old('payment_date', now()->toDateString()) }}" required
                                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('payment_date') border-danger @enderror">
                            @error('payment_date')
                                <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="account_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                Paying Account <span class="text-danger">*</span>
                            </label>
                            <select id="account_id" name="account_id" required
                                    class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('account_id') border-danger @enderror">
                                <option value="">Please Select</option>
                                @foreach($accounts as $account)
                                    <option value="{{ $account->id }}" @selected(old('account_id') == $account->id)>
                                        {{ $account->name }} ({{ $account->type->label() }} — {{ \App\Helpers\Money::format($account->current_balance) }})
                                    </option>
                                @endforeach
                            </select>
                            @error('account_id')
                                <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="method" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                Method
                            </label>
                            <select id="method" name="method"
                                    class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('method') border-danger @enderror">
                                <option value="">Please Select</option>
                                @foreach($methods as $value => $label)
                                    <option value="{{ $value }}" @selected(old('method') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            @error('method')
                                <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="note" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                Note
                            </label>
                            <textarea id="note" name="note" rows="2"
                                      placeholder="Cheque no., transaction id, or remarks (optional)"
                                      class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all resize-none @error('note') border-danger @enderror">{{ old('note') }}</textarea>
                            @error('note')
                                <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>

                    <div class="mt-6 pt-5 border-t border-line flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="text-sm">
                            <span class="text-muted">Total to pay:</span>
                            <span class="ml-1 text-lg font-extrabold text-brand-500 tabular-nums" x-text="formatMoney(allocatedTotal)"></span>
                        </div>
                        <div class="flex items-center justify-end gap-3">
                            <a href="{{ route('supplier-payments.index') }}"
                               class="btn-scale rounded-2xl border border-line bg-surface px-5 py-2.5 text-xs sm:text-sm font-semibold text-ink hover:bg-soft transition-colors">
                                Cancel
                            </a>
                            <button type="submit" :disabled="!canSubmit"
                                    class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 hover:bg-brand-600 px-6 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm transition-colors cursor-pointer disabled:cursor-not-allowed disabled:opacity-50">
                                <x-icon name="check" class="size-4" />
                                <span>Record Payment</span>
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        @endif
    @endif
</div>

<script>
function paymentAllocationForm(state) {
    const initialAllocations = state.allocations || {};

    return {
        invoices: state.invoices || [],
        rows: Object.fromEntries((state.invoices || []).map(invoice => {
            const hasAmount = Object.prototype.hasOwnProperty.call(initialAllocations, String(invoice.id));

            return [invoice.id, {
                ticked: hasAmount,
                amount: hasAmount ? initialAllocations[String(invoice.id)] : ''
            }];
        })),

        formatMoney(value) {
            if (typeof window.formatBDT === 'function') {
                return window.formatBDT(value);
            }
            return '৳' + (parseFloat(value) || 0).toFixed(2);
        },

        toggle(invoice) {
            const row = this.rows[invoice.id];
            row.ticked = !row.ticked;

            if (row.ticked && (row.amount === '' || row.amount === null)) {
                row.amount = invoice.due_amount;
            }
        },

        payFull(invoice) {
            const row = this.rows[invoice.id];
            row.ticked = true;
            row.amount = invoice.due_amount;
        },

        isInvalid(invoice) {
            const row = this.rows[invoice.id];

            if (! row.ticked) {
                return false;
            }

            const amount = parseFloat(row.amount);

            return ! (amount > 0) || amount > (parseFloat(invoice.due_amount) + 0.005);
        },

        get tickedInvoices() {
            return this.invoices.filter(invoice => this.rows[invoice.id].ticked);
        },

        get tickedCount() {
            return this.tickedInvoices.length;
        },

        get allocatedTotal() {
            return this.tickedInvoices.reduce((sum, invoice) => sum + (parseFloat(this.rows[invoice.id].amount) || 0), 0);
        },

        get canSubmit() {
            return this.tickedCount > 0 && ! this.invoices.some(invoice => this.isInvalid(invoice));
        }
    };
}
</script>
@endsection
