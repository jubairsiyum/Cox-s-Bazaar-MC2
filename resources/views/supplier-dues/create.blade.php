@extends('layouts.app')

@section('title', 'New Supplier Due — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Supplier Dues')

@section('content')
<div class="space-y-6" x-data="supplierDueForm({
        productsUrl: @js(route('supplier-dues.products')),
        supplierId: @js((int) old('supplier_id', 0) ?: null),
        invoiceDate: @js(old('invoice_date', now()->toDateString())),
        selectedIds: @js(array_map('strval', (array) old('item_ids', []))),
        paidAmount: @js((float) old('paid_amount', 0))
    })">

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
                <a href="{{ route('supplier-dues.index') }}" class="hover:text-brand-500 transition-colors">Supplier Dues</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">New Supplier Due</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">New Supplier Due</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20">
                    <span class="size-1.5 rounded-full bg-brand-500"></span>
                    Auto Invoice No (SINV-)
                </span>
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">
                Pick a supplier and the date products were received. Select the products to bill, then record any amount already paid.
            </p>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap shrink-0">
            <a href="{{ route('supplier-dues.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors">
                <x-svg.arrow-left class="size-4" />
                <span>Back to Supplier Dues</span>
            </a>
        </div>
    </div>

    @if ($errors->any())
        <div class="rounded-3xl border border-danger/30 bg-danger/10 p-5 shadow-2xs">
            <div class="flex items-start gap-3.5">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-danger/15 text-danger ring-1 ring-danger/25">
                    <x-icon name="alert-triangle" class="size-5" />
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-danger">Please Enter Valid Data</p>
                    <ul class="mt-2 list-disc list-inside space-y-1 text-xs sm:text-sm text-ink/90">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('supplier-dues.store') }}">
        @csrf

        {{-- Card 1: Supplier & Date --}}
        <div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card">
            <div class="flex items-center gap-3 pb-4 mb-5 border-b border-line">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="truck" class="size-5" />
                </div>
                <div>
                    <h2 class="text-base sm:text-lg font-bold text-ink">Supplier &amp; Date</h2>
                    <p class="text-xs text-muted">Products received from this supplier on the chosen date are listed below.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                <div>
                    <label for="supplier_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Supplier<span class="text-danger">*</span>
                    </label>
                    <select id="supplier_id" name="supplier_id" required x-model="supplierId" @change="loadProducts()"
                            class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('supplier_id') border-danger @enderror">
                        <option value="">Please Select</option>
                        @foreach($suppliers as $supplier)
                            <option value="{{ $supplier->id }}">{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                    @error('supplier_id')
                        <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="invoice_date" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Invoice Date<span class="text-danger">*</span>
                    </label>
                    <input type="date" id="invoice_date" name="invoice_date" required x-model="invoiceDate" @change="loadProducts()"
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('invoice_date') border-danger @enderror">
                    @error('invoice_date')
                        <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </div>

        {{-- Card 2: Products --}}
        <div class="mt-6 rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between px-5 sm:px-6 py-4 sm:py-5 border-b border-line">
                <div class="flex items-center gap-3">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-warning/10 text-warning ring-1 ring-warning/20">
                        <x-icon name="box" class="size-5" />
                    </div>
                    <div>
                        <h3 class="text-base sm:text-lg font-bold text-ink">Received Products</h3>
                        <p class="text-xs text-muted">Select the products this invoice bills. Hold Ctrl (Cmd on Mac) to pick several.</p>
                    </div>
                </div>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-bold text-brand-500 ring-1 ring-brand-500/20 tabular-nums"
                      x-text="'Selected: ' + selectedIds.length + ' · ' + formatMoney(selectedTotal)"></span>
            </div>

            <div class="p-5 sm:p-6 space-y-4">
                <div x-show="loading" x-cloak class="text-xs font-semibold text-muted">Loading received products…</div>
                <div x-show="loadError" x-cloak class="text-xs font-medium text-danger" x-text="loadError"></div>

                <div x-show="!loading && !supplierId" class="rounded-2xl border border-dashed border-line bg-canvas/20 px-5 py-8 text-center">
                    <p class="text-sm font-bold text-ink">Choose a supplier and date</p>
                    <p class="text-xs text-muted mt-1">Products received from that supplier on that date will appear here.</p>
                </div>

                <div x-show="!loading && supplierId && loaded && products.length === 0" x-cloak class="rounded-2xl border border-dashed border-line bg-canvas/20 px-5 py-8 text-center">
                    <p class="text-sm font-bold text-ink">No received products found</p>
                    <p class="text-xs text-muted mt-1">
                        This supplier has no products received on the selected date that are not already billed. Check the date or receive the products first.
                    </p>
                </div>

                <div x-show="products.length > 0" x-cloak class="space-y-3">
                    <div class="flex items-center justify-between gap-3">
                        <label for="item_ids" class="block text-xs font-semibold uppercase tracking-wider text-ink">
                            Products<span class="text-danger">*</span>
                        </label>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="selectAll()"
                                    class="rounded-lg border border-line bg-soft px-2 py-1 text-[11px] font-semibold text-muted hover:border-brand-500 hover:text-brand-500 transition-colors cursor-pointer">
                                Select All
                            </button>
                            <button type="button" @click="clearSelection()"
                                    class="rounded-lg border border-line bg-soft px-2 py-1 text-[11px] font-semibold text-muted hover:border-brand-500 hover:text-brand-500 transition-colors cursor-pointer">
                                Clear
                            </button>
                        </div>
                    </div>

                    <select id="item_ids" name="item_ids[]" multiple size="8" required
                            @change="selectedIds = Array.from($event.target.selectedOptions).map(option => option.value)"
                            class="w-full rounded-xl border border-line bg-surface px-3.5 py-2 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('item_ids') border-danger @enderror @error('item_ids.*') border-danger @enderror">
                        <template x-for="product in products" :key="product.id">
                            <option :value="String(product.id)"
                                    :selected="selectedIds.includes(String(product.id))"
                                    class="py-1"
                                    x-text="productOptionLabel(product)"></option>
                        </template>
                    </select>
                    <p class="text-xs text-muted">Only products received on the selected date and not yet billed are listed.</p>

                    <div class="rounded-2xl border border-line bg-canvas/40 overflow-hidden">
                        <table class="w-full text-left border-collapse">
                            <thead>
                                <tr class="border-b border-line text-[11px] font-semibold uppercase tracking-wider text-muted">
                                    <th class="py-2.5 px-4">Selected Product</th>
                                    <th class="py-2.5 px-4 text-right">Qty</th>
                                    <th class="py-2.5 px-4 text-right">Line Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                <template x-for="product in selectedProducts" :key="product.id">
                                    <tr>
                                        <td class="py-2.5 px-4">
                                            <div class="text-sm font-semibold text-ink" x-text="product.label"></div>
                                            <div class="text-[11px] text-muted" x-text="product.reference_no + (product.location ? ' · ' + product.location : '')"></div>
                                        </td>
                                        <td class="py-2.5 px-4 text-right text-sm text-ink tabular-nums" x-text="product.quantity"></td>
                                        <td class="py-2.5 px-4 text-right text-sm font-semibold text-ink tabular-nums" x-text="formatMoney(product.line_total)"></td>
                                    </tr>
                                </template>
                                <tr x-show="selectedProducts.length === 0" x-cloak>
                                    <td colspan="3" class="py-4 px-4 text-center text-xs text-muted">No products selected yet.</td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr class="border-t border-line bg-soft/50">
                                    <td colspan="2" class="py-3 px-4 text-sm font-bold text-ink">Invoice Total</td>
                                    <td class="py-3 px-4 text-right text-base font-extrabold text-brand-500 tabular-nums" x-text="formatMoney(selectedTotal)"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>

                @error('item_ids')
                    <p class="text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
                @error('item_ids.*')
                    <p class="text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>
        </div>

        {{-- Card 3: Payment --}}
        <div class="mt-6 rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card">
            <div class="flex items-center gap-3 pb-4 mb-5 border-b border-line">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                    <x-icon name="wallet" class="size-5" />
                </div>
                <div>
                    <h2 class="text-base sm:text-lg font-bold text-ink">Payment at Generation</h2>
                    <p class="text-xs text-muted">Leave at 0 to bill the full amount as due. Enter a partial or full amount if it has been paid now.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <div class="lg:col-span-7 grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div>
                        <label for="paid_amount" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                            Amount Paid
                        </label>
                        <div class="relative flex items-center">
                            <span class="absolute left-3.5 text-sm font-bold text-muted pointer-events-none">৳</span>
                            <input type="number" id="paid_amount" name="paid_amount" step="0.01" min="0"
                                   x-model.number="paidAmount"
                                   class="w-full rounded-xl border border-line bg-surface pl-8 pr-3.5 py-2.5 text-sm font-semibold text-ink tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('paid_amount') border-danger @enderror">
                        </div>
                        <p class="mt-1.5 text-xs text-muted" x-show="paidExceedsTotal" x-cloak>
                            <span class="font-semibold text-danger">Amount paid is more than the invoice total.</span>
                        </p>
                        @error('paid_amount')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="account_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                            Paying Account <span class="text-danger" x-show="paidAmount > 0" x-cloak>*</span>
                        </label>
                        <select id="account_id" name="account_id" :required="paidAmount > 0"
                                class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('account_id') border-danger @enderror">
                            <option value="">Please Select</option>
                            @foreach($accounts as $account)
                                <option value="{{ $account->id }}" @selected(old('account_id') == $account->id)>
                                    {{ $account->name }} ({{ $account->type->label() }} — {{ \App\Helpers\Money::format($account->current_balance) }})
                                </option>
                            @endforeach
                        </select>
                        @error('account_id')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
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
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="notes" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                            Notes
                        </label>
                        <textarea id="notes" name="notes" rows="2"
                                  class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('notes') border-danger @enderror">{{ old('notes') }}</textarea>
                        @error('notes')
                            <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                <div class="lg:col-span-5 rounded-2xl border border-brand-500/20 bg-soft/60 p-5 space-y-3">
                    <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-muted">
                        <span>Invoice Summary</span>
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                              :class="{
                                  'bg-success/15 text-success': selectedTotal > 0 && dueAfterPayment === 0,
                                  'bg-brand-500/15 text-brand-500': paidAmount > 0 && dueAfterPayment > 0,
                                  'bg-warning/15 text-warning': paidAmount <= 0 || selectedTotal === 0
                              }"
                              x-text="selectedTotal === 0 ? 'No Products' : (dueAfterPayment === 0 ? 'Paid in Full' : (paidAmount > 0 ? 'Partial Payment' : 'Payment Due'))"></span>
                    </div>

                    <div class="pt-3 border-t border-line flex items-baseline justify-between gap-2">
                        <span class="text-sm font-bold text-ink">Invoice Total</span>
                        <span class="text-2xl font-extrabold tracking-tight text-brand-500 tabular-nums" x-text="formatMoney(selectedTotal)"></span>
                    </div>

                    <div class="pt-2 border-t border-line/70 space-y-1.5 text-sm">
                        <div class="flex items-center justify-between text-muted">
                            <span>Amount Paid</span>
                            <span class="font-semibold text-success tabular-nums" x-text="formatMoney(paidAmount)"></span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-ink">Remaining Due</span>
                            <span class="font-bold tabular-nums" :class="dueAfterPayment > 0 ? 'text-danger' : 'text-success'" x-text="formatMoney(dueAfterPayment)"></span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <button type="button" @click="paidAmount = Number(selectedTotal.toFixed(2))"
                                class="rounded-full border border-line bg-surface px-3 py-1 text-xs font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors cursor-pointer">
                            Pay Full
                        </button>
                        <button type="button" @click="paidAmount = 0"
                                class="rounded-full border border-line bg-surface px-3 py-1 text-xs font-semibold text-muted hover:text-ink transition-colors cursor-pointer">
                            Clear (Due)
                        </button>
                    </div>
                </div>
            </div>

            <div class="mt-6 pt-5 border-t border-line flex items-center justify-end gap-2.5">
                <a href="{{ route('supplier-dues.index') }}"
                   class="btn-scale inline-flex items-center justify-center rounded-2xl border border-line bg-surface px-5 py-2.5 text-xs sm:text-sm font-semibold text-ink hover:bg-soft transition-colors">
                    Cancel
                </a>
                <button type="submit" :disabled="selectedIds.length === 0"
                        class="btn-scale inline-flex items-center justify-center gap-2 rounded-2xl bg-brand-500 hover:bg-brand-600 px-6 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm transition-colors cursor-pointer disabled:cursor-not-allowed disabled:opacity-50">
                    <x-icon name="check" class="size-4" />
                    <span>Generate Supplier Invoice</span>
                </button>
            </div>
        </div>
    </form>
</div>

<script>
function supplierDueForm(state) {
    return {
        productsUrl: state.productsUrl,
        supplierId: state.supplierId ? String(state.supplierId) : '',
        invoiceDate: state.invoiceDate || '',
        products: [],
        selectedIds: state.selectedIds || [],
        paidAmount: parseFloat(state.paidAmount) || 0,
        loading: false,
        loaded: false,
        loadError: '',

        init() {
            if (this.supplierId && this.invoiceDate) {
                this.loadProducts();
            }
        },

        formatMoney(value) {
            if (typeof window.formatBDT === 'function') {
                return window.formatBDT(value);
            }
            return '৳' + (parseFloat(value) || 0).toFixed(2);
        },

        productOptionLabel(product) {
            return product.label + ' · ' + product.reference_no + ' · Qty ' + product.quantity + ' · ' + this.formatMoney(product.line_total);
        },

        async loadProducts() {
            this.products = [];
            this.loaded = false;
            this.loadError = '';

            if (! this.supplierId || ! this.invoiceDate) {
                this.selectedIds = [];
                return;
            }

            this.loading = true;

            try {
                const params = new URLSearchParams({ supplier_id: this.supplierId, date: this.invoiceDate });
                const response = await fetch(this.productsUrl + '?' + params.toString(), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await response.json();

                if (! response.ok || data.success === false) {
                    throw new Error(data.message || 'Failed to load products.');
                }

                this.products = data.items || [];
                this.selectedIds = this.selectedIds.filter(id => this.products.some(product => String(product.id) === String(id)));
                this.loaded = true;
            } catch (error) {
                this.loadError = 'Could not load received products. Please try again.';
                this.selectedIds = [];
            } finally {
                this.loading = false;
            }
        },

        selectAll() {
            this.selectedIds = this.products.map(product => String(product.id));
        },

        clearSelection() {
            this.selectedIds = [];
        },

        get selectedProducts() {
            return this.products.filter(product => this.selectedIds.includes(String(product.id)));
        },

        get selectedTotal() {
            return this.selectedProducts.reduce((sum, product) => sum + (parseFloat(product.line_total) || 0), 0);
        },

        get dueAfterPayment() {
            return Math.max(0, this.selectedTotal - (parseFloat(this.paidAmount) || 0));
        },

        get paidExceedsTotal() {
            return (parseFloat(this.paidAmount) || 0) > this.selectedTotal + 0.005;
        }
    };
}
</script>
@endsection
