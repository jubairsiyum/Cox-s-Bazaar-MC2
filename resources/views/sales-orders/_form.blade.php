@php
    $isEdit = $order->exists;
    $dateValue = old('order_date', $isEdit ? $order->order_date->format('Y-m-d\TH:i') : now()->format('Y-m-d\TH:i'));
    $taxRateValue = old('tax_rate', $isEdit ? $order->tax_rate : 0);
    $branchLocation = $branchLocation ?? null;
    $branchName = $branchName ?? ($branchLocation?->name ?? 'No branch assigned');
    $hasBranch = $branchLocation !== null;
    $initialUnits = $initialUnits ?? [];
    $canSelectLocation = (bool) ($canSelectLocation ?? false);
    $locations = $locations ?? collect();
    $defaultLocationId = $defaultLocationId ?? ($branchLocation?->id ?? null);
    $customerDirectory = $customers
        ->map(fn ($customer) => ['id' => (int) $customer->id, 'name' => $customer->name, 'mobile' => $customer->mobile, 'tel_no' => $customer->tel_no, 'email' => $customer->email])
        ->values()
        ->all();
    $paymentMethodOptions = \App\Enums\PaymentMethod::options();
@endphp

<div x-data="orderForm({
        rows: @js($rows),
        taxRate: @js((float) $taxRateValue),
        branchName: @js($branchName),
        hasBranch: @js($hasBranch),
        isEditOrder: @js($isEdit),
        paymentMethods: @js($paymentMethodOptions),
        oldPaymentMethod: @js(old('payment_method', '')),
        oldAmountReceived: @js(old('amount_received', '')),
        initialUnits: @js($initialUnits),
        locationId: @js($defaultLocationId),
        locations: @js($locations->map(fn ($l) => ['id' => (int) $l->id, 'name' => $l->name])->values())
    })"
    x-init="init()"
    class="space-y-6">

    @if($canSelectLocation && $locations->isNotEmpty())
        <input type="hidden" name="location_id" :value="locationId || ''">
    @endif

    <input type="hidden" name="confirm_and_invoice" :value="confirmAndInvoice ? '1' : '0'">
    <input type="hidden" name="payment_method" :value="paymentMethod">
    <input type="hidden" name="amount_received" :value="amountReceived">

    {{-- Error Banner --}}
    @if ($errors->any())
        <div class="rounded-3xl border border-danger/30 bg-danger/10 p-5 shadow-2xs">
            <div class="flex items-start gap-3.5">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-danger/15 text-danger ring-1 ring-danger/25">
                    <x-icon name="alert-triangle" class="size-5" />
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-bold text-danger">Please Correct the Errors Below</p>
                    <ul class="mt-2 list-disc list-inside space-y-1 text-xs sm:text-sm text-ink/90">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    {{-- Main Layout: 2 Columns on Large Screens --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        
        {{-- Left Column (8 cols): Order Information + Products Table --}}
        <div class="lg:col-span-8 space-y-6">

            {{-- Card 1: Order Information --}}
            <div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card transition-all">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 mb-5 border-b border-line">
                    <div class="flex items-center gap-3">
                        <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                            <x-icon name="enquiries" class="size-5" />
                        </div>
                        <div>
                            <h2 class="text-base sm:text-lg font-bold text-ink">Order Information</h2>
                            <p class="text-xs text-muted">Customer details and order date.</p>
                        </div>
                    </div>

                    {{-- Branch the order is booked against --}}
                    @if($canSelectLocation && $locations->isNotEmpty() && !$isEdit)
                        <div class="inline-flex items-center gap-2 rounded-2xl bg-soft border border-line px-3 py-1.5 text-xs">
                            <span class="size-2 rounded-full bg-success animate-pulse"></span>
                            <label for="so_location_select" class="text-muted">Branch:</label>
                            <select id="so_location_select"
                                    x-model="locationId"
                                    @change="onLocationChange()"
                                    class="bg-transparent font-bold text-ink focus:outline-hidden cursor-pointer">
                                @foreach($locations as $loc)
                                    <option value="{{ $loc->id }}">{{ $loc->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @else
                        <div class="inline-flex items-center gap-2 rounded-2xl px-3 py-1.5 text-xs border"
                             :class="hasBranch ? 'bg-soft border-line' : 'bg-danger/10 border-danger/30'">
                            <span class="size-2 rounded-full" :class="hasBranch ? 'bg-success animate-pulse' : 'bg-danger'"></span>
                            <span class="text-muted">Branch:</span>
                            <span class="font-bold" :class="hasBranch ? 'text-ink' : 'text-danger'" x-text="branchName"></span>
                        </div>
                    @endif
                </div>

                @unless($hasBranch)
                    <div class="mb-5 rounded-2xl border border-danger/30 bg-danger/10 p-4 text-xs">
                        <p class="font-bold text-danger">No branch is assigned to your account.</p>
                        <p class="mt-1 text-danger/90">Sales orders are booked against your own branch. Ask an administrator to assign you to a branch before creating orders.</p>
                    </div>
                @endunless

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    
                    {{-- Customer Picker with datalist --}}
                    <div>
                        <label for="customer_name" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                            Customer Name<span class="text-danger">*</span>
                        </label>
                        <div class="relative">
                            <input type="text" id="customer_name" name="customer_name" list="customer_options" autocomplete="off" required
                                   @input="clearClientError('customer_name')"
                                   value="{{ old('customer_name', $isEdit ? $order->customer?->name : '') }}"
                                   placeholder="Search an existing customer or type a new name..."
                                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('customer_name') border-danger @enderror"
                                   :class="clientErrors.customer_name ? 'border-danger ring-2 ring-danger/20' : ''">
                            <datalist id="customer_options">
                                @foreach($customerDirectory as $customer)
                                    <option value="{{ $customer['name'] }}"></option>
                                @endforeach
                            </datalist>
                        </div>
                        <input type="hidden" id="customer_id" name="customer_id" value="{{ old('customer_id', $isEdit ? $order->customer_id : '') }}">
                        <p class="mt-1.5 text-xs text-muted">Search an existing customer or type a new name to add one.</p>
                        <p x-show="clientErrors.customer_name" x-cloak x-text="clientErrors.customer_name" class="mt-1 text-xs font-semibold text-danger"></p>
                        @error('customer_id')
                            <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                        @error('customer_name')
                            <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Customer Phone / Mobile Number --}}
                    <div>
                        <label for="mobile_no" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                            Mobile No.<span class="text-danger">*</span>
                        </label>
                        <div class="relative">
                            <input type="text" id="mobile_no" name="mobile_no" required
                                   @input="clearClientError('mobile_no')"
                                   value="{{ old('mobile_no', $isEdit ? ($order->customer?->mobile ?? $order->customer?->tel_no) : '') }}"
                                   placeholder="e.g. 018XXXXXXXX"
                                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 pl-10 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('mobile_no') border-danger @enderror"
                                   :class="clientErrors.mobile_no ? 'border-danger ring-2 ring-danger/20' : ''">
                            <x-icon name="phone" class="size-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted" />
                        </div>
                        <p class="mt-1.5 text-xs text-muted">Auto-filled for existing customers. Saved back to their profile.</p>
                        <p x-show="clientErrors.mobile_no" x-cloak x-text="clientErrors.mobile_no" class="mt-1 text-xs font-semibold text-danger"></p>
                        @error('mobile_no')
                            <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Customer Email (Optional) --}}
                    <div>
                        <label for="customer_email" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                            Email
                        </label>
                        <div class="relative">
                            <input type="email" id="customer_email" name="customer_email"
                                   value="{{ old('customer_email', $isEdit ? $order->customer?->email : '') }}"
                                   placeholder="customer@example.com"
                                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 pl-10 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('customer_email') border-danger @enderror">
                            <x-icon name="mail" class="size-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted" />
                        </div>
                        <p class="mt-1.5 text-xs text-muted">Optional. Auto-filled for existing customers.</p>
                        @error('customer_email')
                            <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Order Date --}}
                    <div>
                        <label for="order_date" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                            Order Date<span class="text-danger">*</span>
                        </label>
                        <input type="datetime-local" id="order_date" name="order_date" value="{{ $dateValue }}" required
                               class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('order_date') border-danger @enderror">
                        @error('order_date')
                            <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Tax / VAT Rate --}}
                    <div>
                        <label for="tax_rate" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                            Tax / VAT (%)
                        </label>
                        <div class="relative">
                            <input type="number" id="tax_rate" name="tax_rate" step="0.01" min="0" max="100"
                                   x-model.number="taxRate"
                                   value="{{ $taxRateValue }}"
                                   placeholder="0.00"
                                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 pr-8 text-sm text-ink tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('tax_rate') border-danger @enderror">
                            <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs font-bold text-muted">%</span>
                        </div>
                        @error('tax_rate')
                            <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </div>

                {{-- Order Note --}}
                <div class="mt-5 pt-4 border-t border-line">
                    <label for="note" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Internal Note / Instructions
                    </label>
                    <textarea id="note" name="note" rows="2"
                              placeholder="Add any specific instructions or delivery details for this order..."
                              class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('note') border-danger @enderror">{{ old('note', $order->note) }}</textarea>
                    @error('note')
                        <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Card 2: Products & Order Items --}}
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                
                {{-- Card Header & Product Search Bar --}}
                <div class="p-5 sm:p-6 border-b border-line bg-canvas/20 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-warning/10 text-warning ring-1 ring-warning/20">
                                <x-icon name="box" class="size-5" />
                            </div>
                            <div>
                                <h3 class="text-base sm:text-lg font-bold text-ink">Products &amp; Line Items</h3>
                                <p class="text-xs text-muted">Pick from the products available at your branch, or search by name / scan a barcode.</p>
                            </div>
                        </div>

                        {{-- Items counter pill --}}
                        <div class="inline-flex items-center gap-2 rounded-xl bg-surface border border-line px-3 py-1.5 text-xs shadow-2xs">
                            <span class="text-muted">Total items:</span>
                            <span class="font-bold text-ink tabular-nums" x-text="rows.length"></span>
                        </div>
                    </div>

                    {{-- Search Input --}}
                    <div class="relative">
                        <input type="text"
                               x-ref="searchInput"
                               x-model="searchQuery"
                               @input.debounce.250ms="onSearchInput()"
                               @keydown.enter.prevent="onSearchEnter()"
                               @keydown.escape="searchQuery = ''"
                               placeholder="Search product or scan barcode / IMEI..."
                               :placeholder="hasBranch ? 'Search product or scan barcode / IMEI...' : '⚠️ No branch assigned to your account...'"
                               :disabled="!hasBranch"
                               class="w-full rounded-2xl border border-line bg-surface px-4 py-3 pl-11 pr-28 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 disabled:bg-soft disabled:cursor-not-allowed transition-all">

                        {{-- Search / Spinner Icon --}}
                        <div class="absolute left-3.5 top-1/2 -translate-y-1/2 text-muted pointer-events-none">
                            <template x-if="!isSearching">
                                <x-icon name="search" class="size-4.5" />
                            </template>
                            <template x-if="isSearching">
                                <svg class="animate-spin size-4.5 text-brand-500" viewBox="0 0 24 24" fill="none">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                </svg>
                            </template>
                        </div>

                        {{-- Right Action Buttons in Search --}}
                        <div class="absolute right-3 top-1/2 -translate-y-1/2 flex items-center gap-1.5">
                            <button type="button" x-show="searchQuery.length > 0" @click="searchQuery = ''; onSearchInput()"
                                    class="p-1 rounded-lg text-muted hover:text-ink hover:bg-soft transition-colors cursor-pointer" title="Clear">
                                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                            <span class="hidden sm:inline-flex items-center rounded-lg border border-line bg-soft px-2 py-0.5 text-[11px] font-semibold text-muted">
                                Barcode / Text
                            </span>
                        </div>
                    </div>

                    {{-- Available Products at this branch (always listed, filtered while typing) --}}
                    <div x-show="hasBranch" x-cloak class="space-y-2.5">
                        <div class="flex items-center justify-between gap-2 text-xs">
                            <span class="font-semibold uppercase tracking-wider text-ink">
                                Available Products <span class="text-muted normal-case tracking-normal">at <span x-text="branchName"></span></span>
                            </span>
                            <span class="text-muted tabular-nums">
                                <span x-text="filteredUnits.length"></span>
                                <template x-if="searchQuery.trim() !== ''"><span> match(es)</span></template>
                            </span>
                        </div>

                        {{-- Catalogue: scrollable list of what this branch can sell --}}
                        <div x-show="filteredUnits.length > 0"
                             class="max-h-72 overflow-y-auto rounded-2xl border border-line bg-surface shadow-2xs divide-y divide-line/60">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-0">
                                <template x-for="unit in filteredUnits" :key="unit.id">
                                    <div class="flex items-start justify-between gap-3 p-3 hover:bg-soft transition-colors border-line/60 sm:border-b sm:odd:border-r"
                                         :class="{'opacity-60': unit.stock <= 0}">
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="text-sm font-bold text-ink truncate" x-text="unit.display_name"></span>
                                                <template x-if="unit.sku">
                                                    <span class="inline-flex items-center rounded-md bg-soft px-1.5 py-0.5 text-[10px] font-semibold text-muted ring-1 ring-line" x-text="unit.sku"></span>
                                                </template>
                                            </div>
                                            <p x-show="productSpecsText(unit)" class="mt-0.5 text-[11px] text-muted truncate" x-text="productSpecsText(unit)"></p>
                                            <div class="mt-1.5 flex items-center gap-2 flex-wrap text-xs">
                                                <span class="inline-flex items-center gap-1 rounded-full bg-success/10 px-2 py-0.5 text-[11px] font-bold text-success ring-1 ring-success/20"
                                                      :class="unit.stock <= 5 ? 'bg-warning/10 text-warning ring-warning/20' : ''">
                                                    <span class="size-1.5 rounded-full" :class="unit.stock <= 5 ? 'bg-warning' : 'bg-success'"></span>
                                                    <span x-text="'In Stock: ' + unit.stock + ' ' + unit.unit"></span>
                                                </span>
                                                <span x-show="unit.sale_price > 0" class="text-xs font-extrabold text-brand-500 tabular-nums" x-text="formatMoney(unit.sale_price)"></span>
                                            </div>
                                            <template x-if="unit.imeis && unit.imeis.length > 0">
                                                <div class="mt-1.5 flex flex-wrap gap-1">
                                                    <template x-for="(imei, iIdx) in unit.imeis.slice(0, 3)" :key="imei">
                                                        <span class="inline-flex items-center rounded-md border border-brand-500/20 bg-brand-500/5 px-1.5 py-0.5 text-[10px] font-mono font-semibold text-ink"
                                                              x-text="'IMEI: ' + imei"></span>
                                                    </template>
                                                    <span x-show="unit.imeis.length > 3"
                                                          class="inline-flex items-center rounded-md bg-soft px-1.5 py-0.5 text-[10px] font-semibold text-muted"
                                                          x-text="'+' + (unit.imeis.length - 3) + ' more'"></span>
                                                </div>
                                            </template>
                                        </div>

                                        <div class="flex items-center gap-2 shrink-0 pt-0.5">
                                            <button type="button"
                                                    @click="addRow(unit)"
                                                    :disabled="unit.stock <= 0"
                                                    class="btn-scale inline-flex items-center gap-1 rounded-xl px-3 py-1.5 text-xs font-semibold shadow-2xs transition-all cursor-pointer"
                                                    :class="unit.stock > 0 ? 'bg-brand-500 hover:bg-brand-600 text-on-brand' : 'bg-soft text-muted cursor-not-allowed border border-line'">
                                                <x-icon name="plus" class="size-3.5" />
                                                <span x-text="unit.stock > 0 ? 'Add' : 'Unavailable'"></span>
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        {{-- Empty states --}}
                        <div x-show="filteredUnits.length === 0" class="rounded-2xl border border-dashed border-line bg-canvas/20 px-4 py-6 text-center text-xs text-muted">
                            <template x-if="!isCatalogueLoaded">
                                <span>Loading available products…</span>
                            </template>
                            <template x-if="isCatalogueLoaded && catalogue.length === 0">
                                <span>No products are available at your branch yet.</span>
                            </template>
                            <template x-if="isCatalogueLoaded && catalogue.length > 0">
                                <span>No product matches “<span class="font-bold text-ink" x-text="searchQuery"></span>”.</span>
                            </template>
                        </div>
                    </div>
                </div>

                {{-- Products Table --}}
                <div class="max-w-full overflow-x-auto">
                    <table class="w-full text-left border-collapse min-w-[700px]">
                        <thead>
                            <tr class="border-b border-line bg-canvas/40 text-[11px] font-semibold uppercase tracking-wider text-muted">
                                <th class="py-3 px-4 w-10 text-center">#</th>
                                <th class="py-3 px-4">Product Details</th>
                                <th class="py-3 px-4 w-36 text-center">Stock Available</th>
                                <th class="py-3 px-4 w-40">Quantity</th>
                                <th class="py-3 px-4 w-32">Rate (৳)</th>
                                <th class="py-3 px-4 w-28">Discount (৳)</th>
                                <th class="py-3 px-4 text-right w-36">Subtotal</th>
                                <th class="py-3 px-4 w-14 text-center"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line bg-surface">
                            <template x-for="(row, index) in rows" :key="row.unit_id">
                                <tr class="hover:bg-soft/40 transition-colors"
                                    :class="{'bg-danger/5': (parseFloat(row.quantity) || 0) > (parseFloat(row.stock) || 0)}">
                                    
                                    {{-- Row Index --}}
                                    <td class="py-3.5 px-4 text-xs font-semibold text-muted text-center tabular-nums" x-text="index + 1"></td>
                                    
                                    {{-- Product Name, Specs, IMEIs & Hidden Input --}}
                                    <td class="py-3.5 px-4">
                                        <div class="font-bold text-sm text-ink" x-text="row.product_name"></div>
                                        <div x-show="row.specs_text" class="text-[11px] text-muted mt-0.5" x-text="row.specs_text"></div>
                                        <template x-if="row.imeis && row.imeis.length > 0">
                                            <div class="mt-1 flex flex-wrap gap-1">
                                                <template x-for="imei in row.imeis.slice(0, 3)" :key="imei">
                                                    <span class="inline-flex items-center rounded border border-brand-500/20 bg-brand-500/5 px-1.5 py-0.5 text-[10px] font-mono font-semibold text-ink"
                                                          x-text="'IMEI: ' + imei"></span>
                                                </template>
                                                <span x-show="row.imeis.length > 3"
                                                      class="inline-flex items-center rounded bg-soft px-1.5 py-0.5 text-[10px] font-semibold text-muted"
                                                      x-text="'+' + (row.imeis.length - 3) + ' more'"></span>
                                            </div>
                                        </template>
                                        <input type="hidden" :name="`items[${index}][unit_id]`" :value="row.unit_id">
                                    </td>

                                    {{-- Stock Available at this Location --}}
                                    <td class="py-3.5 px-4 text-center">
                                        <template x-if="typeof row.stock !== 'undefined'">
                                            <div>
                                                <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-bold tabular-nums"
                                                      :class="row.stock > 5 ? 'bg-success/10 text-success ring-1 ring-success/20' : (row.stock > 0 ? 'bg-warning/10 text-warning ring-1 ring-warning/20' : 'bg-danger/10 text-danger ring-1 ring-danger/20')">
                                                    <span class="size-1.5 rounded-full" :class="row.stock > 5 ? 'bg-success' : (row.stock > 0 ? 'bg-warning' : 'bg-danger')"></span>
                                                    <span x-text="row.stock + ' ' + (row.unit || 'Pcs')"></span>
                                                </span>
                                            </div>
                                        </template>
                                        <template x-if="typeof row.stock === 'undefined'">
                                            <span class="text-xs text-muted">Checking...</span>
                                        </template>
                                    </td>

                                    {{-- Quantity with Stepper and Max Constraint --}}
                                    <td class="py-3.5 px-4">
                                        <div class="space-y-1">
                                            <div class="flex items-center gap-1">
                                                {{-- Decrement (-) --}}
                                                <button type="button"
                                                        @click="decrementQty(row)"
                                                        :disabled="row.quantity <= 1"
                                                        class="flex size-8 shrink-0 items-center justify-center rounded-lg border border-line bg-soft text-ink hover:bg-surface disabled:opacity-40 disabled:cursor-not-allowed transition-colors cursor-pointer">
                                                    <span class="text-sm font-bold">−</span>
                                                </button>

                                                {{-- Input --}}
                                                <input type="number"
                                                       min="1"
                                                       :max="row.stock"
                                                       step="1"
                                                       :name="`items[${index}][quantity]`"
                                                       x-model.number="row.quantity"
                                                       @input="validateStock(row)"
                                                       class="w-16 text-center rounded-lg border px-2 py-1.5 text-sm font-bold text-ink tabular-nums shadow-2xs focus:outline-hidden transition-all"
                                                       :class="(parseFloat(row.quantity) || 0) > (parseFloat(row.stock) || 0) ? 'border-danger bg-danger/10 text-danger focus:ring-2 focus:ring-danger' : 'border-line bg-surface focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20'">

                                                {{-- Increment (+) --}}
                                                <button type="button"
                                                        @click="incrementQty(row)"
                                                        :disabled="row.quantity >= row.stock"
                                                        class="flex size-8 shrink-0 items-center justify-center rounded-lg border border-line bg-soft text-ink hover:bg-surface disabled:opacity-40 disabled:cursor-not-allowed transition-colors cursor-pointer"
                                                        :title="row.quantity >= row.stock ? 'Max available stock reached' : 'Add 1'">
                                                    <span class="text-sm font-bold">+</span>
                                                </button>
                                            </div>

                                            {{-- Danger Stock Alert below input --}}
                                            <template x-if="(parseFloat(row.quantity) || 0) > (parseFloat(row.stock) || 0)">
                                                <div class="text-[11px] font-bold text-danger flex items-center gap-1">
                                                    <x-icon name="alert-triangle" class="size-3" />
                                                    <span x-text="'Max stock: ' + row.stock"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </td>

                                    {{-- Unit Rate (Editable) --}}
                                    <td class="py-3.5 px-4">
                                        <div class="relative">
                                            <input type="number"
                                                   min="0"
                                                   step="0.01"
                                                   :name="`items[${index}][unit_price]`"
                                                   x-model.number="row.unit_price"
                                                   class="w-full rounded-xl border border-line bg-surface px-2.5 py-1.5 text-sm font-medium text-ink tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                        </div>
                                    </td>

                                    {{-- Line Discount --}}
                                    <td class="py-3.5 px-4">
                                        <input type="number"
                                               min="0"
                                               step="0.01"
                                               :name="`items[${index}][discount]`"
                                               x-model.number="row.discount"
                                               class="w-full rounded-xl border border-line bg-surface px-2.5 py-1.5 text-sm font-medium text-ink tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                    </td>

                                    {{-- Line Subtotal --}}
                                    <td class="py-3.5 px-4 text-right">
                                        <div class="text-sm font-extrabold text-ink tabular-nums whitespace-nowrap"
                                             x-text="formatMoney(Math.max(0, ((parseFloat(row.quantity) || 0) * (parseFloat(row.unit_price) || 0)) - (parseFloat(row.discount) || 0)))"></div>
                                    </td>

                                    {{-- Remove Button --}}
                                    <td class="py-3.5 px-4 text-center">
                                        <button type="button"
                                                @click="rows.splice(index, 1)"
                                                class="p-1.5 rounded-xl text-muted hover:text-danger hover:bg-danger/10 transition-colors cursor-pointer"
                                                title="Remove item">
                                            <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                {{-- Empty Table State --}}
                <div x-show="rows.length === 0" x-cloak class="py-14 px-6 text-center bg-canvas/10">
                    <div class="max-w-sm mx-auto flex flex-col items-center">
                        <div class="flex size-16 items-center justify-center rounded-3xl bg-soft text-brand-500 ring-1 ring-line mb-4 shadow-2xs">
                            <x-icon name="cart" class="size-8" />
                        </div>
                        <h4 class="text-base font-bold text-ink">No products added yet</h4>
                        <p class="text-xs text-muted mt-1.5 leading-relaxed">
                            Search by product name, model or barcode above to add items. Only in-stock items can be ordered.
                        </p>
                    </div>
                </div>

                {{-- Stock Conflict Alert Banner --}}
                <div x-show="hasStockErrors" x-cloak class="p-4 border-t border-danger/30 bg-danger/10">
                    <div class="flex items-start gap-3">
                        <div class="flex size-8 shrink-0 items-center justify-center rounded-xl bg-danger/20 text-danger">
                            <x-icon name="alert-triangle" class="size-4.5" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <h5 class="text-sm font-bold text-danger">Stock Limit Exceeded!</h5>
                            <p class="text-xs text-danger/90 mt-0.5">
                                One or more items in this order exceed the available stock at <span class="font-bold underline" x-text="branchName"></span>. 
                                Please reduce the requested quantities to the available limits before submitting.
                            </p>
                        </div>
                    </div>
                </div>

                {{-- Backend Server Validation Errors for Items --}}
                @if($errors->has('items') || $errors->has('items.*'))
                    <div class="px-5 sm:px-6 py-3 border-t border-danger/20 bg-danger/5 space-y-1">
                        @error('items')
                            <p class="text-xs font-semibold text-danger">{{ $message }}</p>
                        @enderror
                        @foreach ($errors->get('items.*') as $messages)
                            @foreach ($messages as $message)
                                <p class="text-xs font-medium text-danger">{{ $message }}</p>
                            @endforeach
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- Right Column (4 cols): Sticky Order Summary & Submit Panel --}}
        <div class="lg:col-span-4 space-y-6 lg:sticky lg:top-6">
            
            {{-- Summary Card --}}
            <div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card space-y-5">
                <div class="flex items-center gap-3 pb-4 border-b border-line">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                        <x-icon name="payments" class="size-5" />
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-ink">Order Summary</h3>
                        <p class="text-xs text-muted">Real-time total calculations</p>
                    </div>
                </div>

                {{-- Calculation rows --}}
                <div class="space-y-3 text-sm">
                    <div class="flex items-center justify-between text-muted">
                        <span>Total Items</span>
                        <span class="font-bold text-ink tabular-nums" x-text="rows.length + ' item(s)'"></span>
                    </div>

                    <div class="flex items-center justify-between text-muted">
                        <span>Total Units</span>
                        <span class="font-bold text-ink tabular-nums" x-text="totalUnits"></span>
                    </div>

                    <div class="flex items-center justify-between text-muted">
                        <span>Subtotal</span>
                        <span class="font-bold text-ink tabular-nums" x-text="formatMoney(subtotal)"></span>
                    </div>

                    <div class="flex items-center justify-between text-muted">
                        <span>Total Discount</span>
                        <span class="font-bold text-danger tabular-nums" x-text="'- ' + formatMoney(discountTotal)"></span>
                    </div>

                    <div class="flex items-center justify-between text-muted">
                        <span class="flex items-center gap-1.5">
                            <span>Tax / VAT</span>
                            <template x-if="taxRate > 0">
                                <span class="rounded-md bg-soft px-1.5 py-0.5 text-[10px] font-bold text-muted" x-text="taxRate + '%'"></span>
                            </template>
                        </span>
                        <span class="font-bold text-ink tabular-nums" x-text="'+ ' + formatMoney(taxAmount)"></span>
                    </div>

                    {{-- Grand Total --}}
                    <div class="pt-3 border-t border-line flex items-baseline justify-between">
                        <div>
                            <span class="text-xs font-semibold uppercase tracking-wider text-muted block">Grand Total</span>
                            <span class="text-[11px] text-muted">Inclusive of discounts &amp; tax</span>
                        </div>
                        <span class="text-2xl font-extrabold text-brand-500 tabular-nums" x-text="formatMoney(grandTotal)"></span>
                    </div>
                </div>

                {{-- Notice Box --}}
                <div class="rounded-2xl border border-line bg-canvas/30 p-3.5 text-xs text-muted space-y-1.5">
                    <div class="flex items-center gap-1.5 font-bold text-ink">
                        <x-icon name="alert-triangle" class="size-3.5 text-brand-500" />
                        <span>Fulfillment Policy</span>
                    </div>
                    <p class="leading-relaxed">
                        @if($isEdit)
                            Changes update this draft order. Stock is issued only once full payment is confirmed.
                        @else
                            Review items and confirm full payment in the popup to complete the sale and generate the settled invoice immediately.
                        @endif
                    </p>
                </div>

                {{-- Submit Actions --}}
                <div class="space-y-2.5 pt-2">
                    <button type="submit"
                            @click="validateBeforeSubmit($event)"
                            :disabled="rows.length === 0 || hasStockErrors"
                            class="btn-scale w-full inline-flex items-center justify-center gap-2 rounded-2xl bg-brand-500 hover:bg-brand-600 disabled:opacity-50 disabled:cursor-not-allowed px-6 py-3 text-sm font-bold text-on-brand shadow-sm transition-all cursor-pointer">
                        <x-icon name="check" class="size-4" />
                        <span>{{ $isEdit ? 'Save Changes' : 'Create Sales Order' }}</span>
                    </button>

                    <a href="{{ $cancelUrl ?? route('sales-orders.index') }}"
                       class="btn-scale w-full inline-flex items-center justify-center rounded-2xl border border-line bg-surface hover:bg-soft px-6 py-2.5 text-xs font-semibold text-ink transition-colors">
                        Cancel
                    </a>
                </div>

                {{-- Validation Warning Hint below button --}}
                <template x-if="hasStockErrors">
                    <p class="text-center text-xs font-bold text-danger animate-pulse">
                        ⚠️ Cannot submit: adjust quantities exceeding stock.
                    </p>
                </template>
                <template x-if="rows.length === 0">
                    <p class="text-center text-xs text-muted">
                        Add at least one product to enable order placement.
                    </p>
                </template>
            </div>
        </div>
    </div>

    {{-- Executive Confirm Order & Payment Modal --}}
    <div x-show="showConfirmModal"
         x-cloak
         @keydown.escape.window="closeConfirmModal()"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6"
         role="dialog"
         aria-modal="true"
         aria-labelledby="confirm-order-modal-title">

        {{-- Backdrop --}}
        <div x-show="showConfirmModal"
             x-transition:enter="ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             @click="closeConfirmModal()"
             class="fixed inset-0 bg-ink/50 backdrop-blur-xs"></div>

        {{-- Modal Panel --}}
        <div x-show="showConfirmModal"
             x-transition:enter="ease-out duration-200"
             x-transition:enter-start="opacity-0 translate-y-3 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-2 sm:scale-95"
             @click.stop
             class="relative w-full max-w-xl rounded-3xl border border-line bg-surface shadow-2xl overflow-hidden flex flex-col max-h-[90vh]">

            {{-- Modal Header --}}
            <div class="flex items-start justify-between gap-3 px-5 sm:px-6 py-4 border-b border-line bg-surface">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                        <x-icon name="wallet" class="size-5" />
                    </div>
                    <div class="min-w-0">
                        <h3 id="confirm-order-modal-title" class="text-base sm:text-lg font-bold text-ink truncate"
                            x-text="isEditOrder ? 'Save Order Changes' : 'Confirm Order & Payment'"></h3>
                        <p class="text-xs text-muted mt-0.5"
                           x-text="isEditOrder ? 'Review updated items before saving this draft order.' : 'Verify customer, items, and full payment to post invoice & Finance entry.'"></p>
                    </div>
                </div>
                <button type="button"
                        @click="closeConfirmModal()"
                        :disabled="isSubmitting"
                        class="flex size-8 shrink-0 items-center justify-center rounded-xl text-muted hover:text-ink hover:bg-soft transition-colors cursor-pointer disabled:opacity-40"
                        aria-label="Close modal">
                    <x-svg.x class="size-4" />
                </button>
            </div>

            {{-- Modal Body (Scrollable) --}}
            <div class="px-5 sm:px-6 py-4 space-y-4 overflow-y-auto custom-scrollbar">

                {{-- Customer & Branch Summary Strip --}}
                <div class="rounded-2xl border border-line bg-soft/60 p-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand-500/15 text-brand-600 font-extrabold text-sm"
                             x-text="(modalCustomerName || 'C').charAt(0).toUpperCase()"></div>
                        <div class="min-w-0">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-muted">Customer</p>
                            <p class="text-sm font-bold text-ink truncate" x-text="modalCustomerName"></p>
                            <p class="text-xs text-muted tabular-nums truncate">
                                <span x-text="modalCustomerMobile"></span>
                                <span x-show="modalCustomerEmail" x-text="' · ' + modalCustomerEmail"></span>
                            </p>
                        </div>
                    </div>
                    <div class="inline-flex items-center gap-1.5 self-start sm:self-center rounded-xl border border-line bg-surface px-3 py-1.5 text-xs shrink-0">
                        <span class="size-2 rounded-full bg-success"></span>
                        <span class="text-muted">Branch:</span>
                        <span class="font-bold text-ink" x-text="branchName"></span>
                    </div>
                </div>

                {{-- Order Items Table --}}
                <div class="rounded-2xl border border-line overflow-hidden">
                    <div class="max-h-44 overflow-y-auto custom-scrollbar">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead class="sticky top-0 bg-canvas/90 backdrop-blur-xs border-b border-line text-[10px] font-bold uppercase tracking-wider text-muted">
                                <tr>
                                    <th class="py-2.5 px-3.5">Product</th>
                                    <th class="py-2.5 px-2.5 text-center w-14">Qty</th>
                                    <th class="py-2.5 px-2.5 text-right w-24">Rate</th>
                                    <th class="py-2.5 px-3.5 text-right w-28">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line bg-surface">
                                <template x-for="(item, idx) in rows" :key="item.unit_id">
                                    <tr>
                                        <td class="py-2.5 px-3.5">
                                            <div class="font-semibold text-ink" x-text="item.product_name"></div>
                                            <div x-show="item.specs_text" class="text-[10px] text-muted truncate max-w-[260px]" x-text="item.specs_text"></div>
                                        </td>
                                        <td class="py-2.5 px-2.5 text-center font-bold text-ink tabular-nums" x-text="item.quantity"></td>
                                        <td class="py-2.5 px-2.5 text-right text-muted tabular-nums" x-text="formatMoney(item.unit_price)"></td>
                                        <td class="py-2.5 px-3.5 text-right font-bold text-ink tabular-nums"
                                            x-text="formatMoney(Math.max(0, ((parseFloat(item.quantity) || 0) * (parseFloat(item.unit_price) || 0)) - (parseFloat(item.discount) || 0)))"></td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    {{-- Grand Total Bar --}}
                    <div class="border-t border-line bg-brand-500/8 px-4 py-3 flex items-center justify-between gap-3">
                        <div>
                            <p class="text-xs font-bold text-ink">
                                Grand Total
                                <span class="font-medium text-muted"
                                      x-text="`(${rows.length} ${rows.length === 1 ? 'item' : 'items'}, ${totalUnits} ${totalUnits === 1 ? 'unit' : 'units'})`"></span>
                            </p>
                            <p x-show="discountTotal > 0 || taxAmount > 0" class="text-[11px] text-muted tabular-nums mt-0.5">
                                <span x-show="discountTotal > 0" x-text="'Discount: -' + formatMoney(discountTotal)"></span>
                                <span x-show="discountTotal > 0 && taxAmount > 0"> · </span>
                                <span x-show="taxAmount > 0" x-text="'Tax (' + taxRate + '%): +' + formatMoney(taxAmount)"></span>
                            </p>
                        </div>
                        <span class="text-xl font-extrabold text-brand-500 tabular-nums whitespace-nowrap" x-text="formatMoney(grandTotal)"></span>
                    </div>
                </div>

                {{-- Payment Capture Section (Create Only) --}}
                <template x-if="!isEditOrder">
                    <div class="rounded-2xl border border-line bg-soft/40 p-4 space-y-3.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold uppercase tracking-wider text-ink">Payment Method <span class="text-danger">*</span></span>
                            <span class="text-[11px] text-muted">Posts automatically to Finance Ledger</span>
                        </div>

                        {{-- Tactile Payment Method Pill Grid --}}
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <template x-for="[methodKey, methodLabel] in Object.entries(paymentMethods)" :key="methodKey">
                                <button type="button"
                                        @click="paymentMethod = methodKey; modalError = ''"
                                        class="btn-scale rounded-xl border px-2.5 py-2 text-xs font-semibold text-center transition-all cursor-pointer truncate"
                                        :class="paymentMethod === methodKey
                                            ? 'border-brand-500 bg-brand-500 text-on-brand shadow-xs'
                                            : 'border-line bg-surface text-ink hover:border-brand-500/40 hover:bg-soft'">
                                    <span x-text="methodLabel"></span>
                                </button>
                            </template>
                        </div>

                        {{-- Amount Received Input --}}
                        <div class="pt-1">
                            <div class="flex items-center justify-between gap-2 mb-1.5">
                                <label for="modal_amount_received" class="text-xs font-bold uppercase tracking-wider text-ink">
                                    Amount Received (BDT) <span class="text-danger">*</span>
                                </label>
                                <span x-show="isExactPayment"
                                      class="inline-flex items-center gap-1 rounded-full bg-success/10 px-2 py-0.5 text-[10px] font-bold text-success ring-1 ring-success/20">
                                    <span class="size-1.5 rounded-full bg-success"></span>
                                    Exact Full Payment
                                </span>
                                <button type="button"
                                        x-show="!isExactPayment"
                                        @click="amountReceived = expectedTotal.toFixed(2); modalError = ''"
                                        class="text-[11px] font-bold text-brand-500 hover:underline cursor-pointer">
                                    Set Exact (<span x-text="formatMoney(expectedTotal)"></span>)
                                </button>
                            </div>
                            <div class="relative">
                                <span class="pointer-events-none absolute left-3.5 top-1/2 -translate-y-1/2 text-sm font-bold text-muted">৳</span>
                                <input id="modal_amount_received"
                                       type="number"
                                       step="0.01"
                                       min="0"
                                       x-model="amountReceived"
                                       @input="modalError = ''"
                                       class="w-full rounded-xl border bg-surface pl-8 pr-3.5 py-2.5 text-sm font-extrabold text-ink tabular-nums shadow-2xs focus:outline-hidden focus:ring-3 transition-all"
                                       :class="isExactPayment ? 'border-success/50 focus:border-success focus:ring-success/20' : 'border-danger/50 focus:border-danger focus:ring-danger/20'">
                            </div>
                            <p class="mt-1.5 text-[11px] text-muted">
                                Full payment (<span class="font-semibold text-ink tabular-nums" x-text="formatMoney(expectedTotal)"></span>) is required to issue stock and generate the settled PAID e-Invoice.
                            </p>
                        </div>

                        {{-- Inline Modal Validation Alert --}}
                        <div x-show="modalError" x-cloak class="rounded-xl border border-danger/30 bg-danger/10 px-3.5 py-2.5 text-xs font-semibold text-danger flex items-center gap-2">
                            <x-icon name="alert-triangle" class="size-4 shrink-0" />
                            <span x-text="modalError"></span>
                        </div>
                    </div>
                </template>
            </div>

            {{-- Modal Footer --}}
            <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5 px-5 sm:px-6 py-4 border-t border-line bg-soft/30">
                <button type="button"
                        @click="closeConfirmModal()"
                        :disabled="isSubmitting"
                        class="btn-scale inline-flex items-center justify-center rounded-2xl border border-line bg-surface hover:bg-soft px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink transition-colors cursor-pointer disabled:opacity-40">
                    Back to Edit
                </button>
                <button type="button"
                        @click="submitConfirmedOrder()"
                        :disabled="isSubmitting"
                        class="btn-scale inline-flex items-center justify-center gap-2 rounded-2xl bg-brand-500 hover:bg-brand-600 disabled:opacity-50 px-5 py-2.5 text-xs sm:text-sm font-bold text-on-brand shadow-sm transition-all cursor-pointer">
                    <x-icon name="check" class="size-4" x-show="!isSubmitting" />
                    <span x-text="isSubmitting ? 'Processing...' : (isEditOrder ? 'Save Changes' : 'Confirm & Generate Invoice')"></span>
                </button>
            </div>
        </div>
    </div>
</div>

<script type="application/json" id="customer-contact-directory">@json($customerDirectory)</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var nameInput = document.getElementById('customer_name');
    var idInput = document.getElementById('customer_id');
    var mobileInput = document.getElementById('mobile_no');
    var emailInput = document.getElementById('customer_email');
    var directoryBlock = document.getElementById('customer-contact-directory');

    if (!nameInput || !idInput || !mobileInput || !emailInput || !directoryBlock) {
        return;
    }

    var directory = [];
    try {
        directory = JSON.parse(directoryBlock.textContent) || [];
    } catch (error) {
        directory = [];
    }

    function normalizeName(value) {
        return String(value || '').trim().replace(/\s+/g, ' ').toLowerCase();
    }

    function findCustomerByName(value) {
        var key = normalizeName(value);
        if (key === '') {
            return null;
        }

        for (var i = 0; i < directory.length; i++) {
            if (normalizeName(directory[i].name) === key) {
                return directory[i];
            }
        }

        return null;
    }

    var mobileAutofilled = false;

    function syncCustomerFields() {
        var customer = findCustomerByName(nameInput.value);

        if (customer) {
            idInput.value = String(customer.id);
            mobileInput.value = customer.mobile || customer.tel_no || '';
            emailInput.value = customer.email || '';
            mobileAutofilled = true;
            return;
        }

        idInput.value = '';

        if (mobileAutofilled) {
            mobileInput.value = '';
            emailInput.value = '';
            mobileAutofilled = false;
        }
    }

    nameInput.addEventListener('input', syncCustomerFields);
    nameInput.addEventListener('change', syncCustomerFields);
});
</script>

<script>
function orderForm(state) {
    const mapUnit = (unit) => ({
        id: Number(unit.id),
        display_name: unit.display_name,
        brand_name: unit.brand_name || '',
        category_name: unit.category_name || '',
        model: unit.model || '',
        storage: unit.storage || '',
        color: unit.color || '',
        sku: unit.sku || '',
        unit: unit.unit || 'Pcs',
        stock: parseFloat(unit.quantity ?? unit.stock) || 0,
        sale_price: parseFloat(unit.sale_price) || 0,
        barcode: unit.barcode || '',
        imeis: Array.isArray(unit.imeis) ? unit.imeis : []
    });

    const initialCatalogue = Array.isArray(state.initialUnits) ? state.initialUnits.map(mapUnit) : [];

    return {
        rows: (state.rows || []).map(r => ({
            unit_id: r.unit_id,
            product_name: r.product_name,
            unit: r.unit || 'Pcs',
            specs_text: r.specs_text || '',
            imeis: Array.isArray(r.imeis) ? r.imeis : [],
            stock: typeof r.stock !== 'undefined' ? parseFloat(r.stock) : (parseFloat(r.quantity) || 1),
            quantity: parseFloat(r.quantity) || 1,
            unit_price: parseFloat(r.unit_price) || 0,
            discount: parseFloat(r.discount) || 0
        })),
        taxRate: parseFloat(state.taxRate) || 0,
        locationId: state.locationId ? String(state.locationId) : '',
        locations: Array.isArray(state.locations) ? state.locations : [],
        branchName: state.branchName || 'No branch assigned',
        hasBranch: !!state.hasBranch,
        isEditOrder: !!state.isEditOrder,
        paymentMethods: state.paymentMethods || {},
        confirmAndInvoice: false,
        paymentMethod: state.oldPaymentMethod || 'cash',
        amountReceived: state.oldAmountReceived || '',
        showConfirmModal: false,
        isSubmitting: false,
        modalError: '',
        modalCustomerName: '',
        modalCustomerMobile: '',
        modalCustomerEmail: '',
        pendingForm: null,
        clientErrors: {
            customer_name: '',
            mobile_no: ''
        },
        searchQuery: '',
        catalogue: initialCatalogue,
        isCatalogueLoaded: initialCatalogue.length > 0,
        isSearching: false,
        barcodeUnit: null,

        init() {
            if (this.hasBranch) {
                if (!this.isCatalogueLoaded) {
                    this.loadCatalogue();
                }
                this.syncStockForCurrentRows();
            }
        },

        onLocationChange() {
            const match = this.locations.find(l => String(l.id) === String(this.locationId));
            if (match) {
                this.branchName = match.name;
                this.hasBranch = true;
            }
            this.rows = [];
            this.searchQuery = '';
            this.barcodeUnit = null;
            this.loadCatalogue();
        },

        productSpecsText(unit) {
            return [
                unit.brand_name,
                unit.model,
                unit.storage,
                unit.color,
                unit.barcode ? ('Barcode: ' + unit.barcode) : ''
            ].filter(Boolean).join(' · ');
        },

        get filteredUnits() {
            const term = this.searchQuery.trim().toLowerCase();
            const list = this.catalogue.filter(unit => {
                if (term === '') return true;
                return String(unit.display_name || '').toLowerCase().includes(term)
                    || String(unit.brand_name || '').toLowerCase().includes(term)
                    || String(unit.model || '').toLowerCase().includes(term)
                    || String(unit.storage || '').toLowerCase().includes(term)
                    || String(unit.color || '').toLowerCase().includes(term)
                    || String(unit.sku || '').toLowerCase().includes(term)
                    || String(unit.barcode || '').toLowerCase().includes(term)
                    || (unit.imeis || []).some(imei => String(imei).toLowerCase().includes(term));
            });

            // A scanned/typed barcode that is not part of the loaded catalogue
            // still appears, so scanning any sellable product always works.
            if (this.barcodeUnit && !list.some(unit => unit.id === this.barcodeUnit.id)) {
                list.unshift(this.barcodeUnit);
            }

            return list;
        },

        get totalUnits() {
            return this.rows.reduce((sum, r) => sum + (parseFloat(r.quantity) || 0), 0);
        },

        get subtotal() {
            return this.rows.reduce((sum, row) => {
                const q = parseFloat(row.quantity) || 0;
                const p = parseFloat(row.unit_price) || 0;
                const d = parseFloat(row.discount) || 0;
                return sum + Math.max(0, (q * p) - d);
            }, 0);
        },

        get discountTotal() {
            return this.rows.reduce((sum, row) => sum + (parseFloat(row.discount) || 0), 0);
        },

        get taxAmount() {
            return (this.subtotal * (parseFloat(this.taxRate) || 0)) / 100;
        },

        get grandTotal() {
            return Math.max(0, this.subtotal + this.taxAmount);
        },

        get expectedTotal() {
            return Math.max(0, Math.round(this.grandTotal * 100) / 100);
        },

        get isExactPayment() {
            const parsed = parseFloat(this.amountReceived);
            if (isNaN(parsed)) return false;
            return Math.abs(Math.round(parsed * 100) / 100 - this.expectedTotal) <= 0.01;
        },

        clearClientError(field) {
            if (this.clientErrors[field]) {
                this.clientErrors[field] = '';
            }
        },

        closeConfirmModal() {
            if (this.isSubmitting) return;
            this.showConfirmModal = false;
            this.modalError = '';
        },

        get hasStockErrors() {
            return this.rows.some(r => (parseFloat(r.quantity) || 0) > (parseFloat(r.stock) || 0));
        },

        formatMoney(amount) {
            return '৳ ' + Number(amount || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        onSearchInput() {
            // Barcode lookups leave the visible list alone; a typed code that
            // is not in the catalogue is resolved through the search endpoint.
            if (this.searchQuery.trim() === '') {
                this.barcodeUnit = null;
            }
        },

        onSearchEnter() {
            this.scanOrAddExactMatch();
        },

        async scanOrAddExactMatch() {
            const term = this.searchQuery.trim();
            if (term === '' || !this.hasBranch) return;

            // Typed / scanned barcode that is already listed: add it directly.
            const direct = this.filteredUnits.find(unit => String(unit.barcode || '').toLowerCase() === term.toLowerCase());
            if (direct) {
                this.addRow(direct);
                return;
            }

            const found = await this.fetchUnits(term);
            this.barcodeUnit = found.length > 0 ? found[0] : null;

            if (found.length === 1) {
                this.addRow(found[0]);
            }
        },

        async loadCatalogue() {
            this.isSearching = true;
            try {
                this.catalogue = await this.fetchUnits('');
                this.isCatalogueLoaded = true;
            } finally {
                this.isSearching = false;
            }
        },

        async fetchUnits(search) {
            try {
                const params = new URLSearchParams({ search: search || '' });
                if (this.locationId) {
                    params.set('location_id', this.locationId);
                }
                const url = @js(route('sales-orders.search-units')) + '?' + params.toString();
                const res = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await res.json();

                return (data.units || []).map(mapUnit);
            } catch (error) {
                return [];
            }
        },

        async syncStockForCurrentRows() {
            if (!this.hasBranch || this.rows.length === 0) return;

            try {
                const params = new URLSearchParams();
                if (this.locationId) {
                    params.set('location_id', this.locationId);
                }
                this.rows.forEach(row => params.append('unit_ids[]', row.unit_id));

                const res = await fetch(@js(route('sales-orders.search-units')) + '?' + params.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const data = await res.json();
                const byUnit = new Map((data.units || []).map(unit => [Number(unit.id), mapUnit(unit)]));

                // A product that is not stocked at the branch has none there.
                this.rows.forEach(row => {
                    const matched = byUnit.get(Number(row.unit_id));
                    row.stock = matched ? matched.stock : 0;
                    if (matched) {
                        row.specs_text = this.productSpecsText(matched);
                        row.imeis = matched.imeis;
                    }
                });
            } catch (e) {
                // Ignore sync errors gracefully
            }
        },

        addRow(unit) {
            const stock = parseFloat(unit.stock) || 0;
            if (stock <= 0) {
                alert(`"${unit.display_name}" is out of stock at ${this.branchName}. It cannot be added.`);
                return;
            }

            const existing = this.rows.find(row => row.unit_id === unit.id);
            if (existing) {
                if (existing.quantity < existing.stock) {
                    existing.quantity++;
                } else {
                    alert(`Cannot add more: "${existing.product_name}" has only ${existing.stock} ${existing.unit} available at ${this.branchName}.`);
                }
            } else {
                this.rows.push({
                    unit_id: unit.id,
                    product_name: unit.display_name,
                    unit: unit.unit,
                    specs_text: this.productSpecsText(unit),
                    imeis: Array.isArray(unit.imeis) ? unit.imeis : [],
                    stock: stock,
                    quantity: 1,
                    unit_price: parseFloat(unit.sale_price) || 0,
                    discount: 0
                });
            }

            this.barcodeUnit = null;
            this.searchQuery = '';
        },

        incrementQty(row) {
            if (row.quantity < row.stock) {
                row.quantity++;
            }
        },

        decrementQty(row) {
            if (row.quantity > 1) {
                row.quantity--;
            }
        },

        validateStock(row) {
            if (isNaN(row.quantity) || row.quantity < 1) {
                row.quantity = 1;
            }
        },

        /**
         * Validate customer details, stock, and form fields before opening the
         * system-styled Confirm Order & Payment modal.
         */
        async validateBeforeSubmit(event) {
            event.preventDefault();

            const form = event.currentTarget?.form || event.target?.closest('form');
            this.clientErrors.customer_name = '';
            this.clientErrors.mobile_no = '';

            if (!this.hasBranch) {
                this.showNotice('warning', 'Branch Required', 'No branch is assigned to your account, so you cannot create sales orders.');
                return false;
            }

            if (this.rows.length === 0) {
                await this.showNotice('warning', 'No Products Added', 'Please add at least one product to the order.');
                this.$refs.searchInput?.focus();
                return false;
            }

            if (this.hasStockErrors) {
                const overItems = this.rows.filter(r => (parseFloat(r.quantity) || 0) > (parseFloat(r.stock) || 0));
                const list = overItems.map(i => `${i.product_name} (Requested: ${i.quantity}, Available: ${i.stock})`).join('<br>');
                this.showNotice('error', 'Insufficient Stock', `Adjust quantities exceeding available stock at <strong>${this.escapeHtml(this.branchName)}</strong>:<br><br>${list}`, true);
                return false;
            }

            const nameEl = document.getElementById('customer_name');
            const mobileEl = document.getElementById('mobile_no');
            const emailEl = document.getElementById('customer_email');
            const customerName = (nameEl?.value || '').trim();
            const mobileNo = (mobileEl?.value || '').trim();
            const customerEmail = (emailEl?.value || '').trim();

            if (!customerName) {
                this.clientErrors.customer_name = 'Customer Name is required.';
                nameEl?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                nameEl?.focus();
                return false;
            }

            if (!mobileNo) {
                this.clientErrors.mobile_no = 'Mobile No. is required.';
                mobileEl?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                mobileEl?.focus();
                return false;
            }

            if (form && typeof form.reportValidity === 'function' && !form.reportValidity()) {
                return false;
            }

            this.pendingForm = form;
            this.modalCustomerName = customerName;
            this.modalCustomerMobile = mobileNo;
            this.modalCustomerEmail = customerEmail;
            this.modalError = '';

            if (!this.isEditOrder) {
                if (!this.paymentMethod || !Object.prototype.hasOwnProperty.call(this.paymentMethods, this.paymentMethod)) {
                    this.paymentMethod = Object.prototype.hasOwnProperty.call(this.paymentMethods, 'cash')
                        ? 'cash'
                        : (Object.keys(this.paymentMethods)[0] || 'cash');
                }
                this.amountReceived = this.expectedTotal.toFixed(2);
            }

            this.showConfirmModal = true;
            return false;
        },

        async submitConfirmedOrder() {
            if (this.isSubmitting) {
                return;
            }

            this.modalError = '';

            if (!this.isEditOrder) {
                const method = String(this.paymentMethod || '').trim();
                const amount = parseFloat(this.amountReceived);

                if (!method) {
                    this.modalError = 'Please select a payment method.';
                    return;
                }

                if (isNaN(amount) || Math.abs(Math.round(amount * 100) / 100 - this.expectedTotal) > 0.01) {
                    this.modalError = `Amount received must equal ${this.formatMoney(this.expectedTotal)}.`;
                    return;
                }

                this.confirmAndInvoice = true;
                this.paymentMethod = method;
                this.amountReceived = amount.toFixed(2);
            }

            this.isSubmitting = true;
            await this.$nextTick();
            this.pendingForm?.submit();
        },

        showNotice(icon, title, message, asHtml = false) {
            if (typeof window.Swal === 'undefined') {
                alert(message);
                return Promise.resolve();
            }

            return window.Swal.fire({
                icon,
                title,
                ...(asHtml ? { html: message } : { text: message }),
                confirmButtonColor: '#2563eb',
            });
        },

        escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }
    };
}
</script>
