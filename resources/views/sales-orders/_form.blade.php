@php
    $isEdit = $order->exists;
    $dateValue = old('order_date', $isEdit ? $order->order_date->format('Y-m-d\TH:i') : now()->format('Y-m-d\TH:i'));
    $taxRateValue = old('tax_rate', $isEdit ? $order->tax_rate : 0);
    $cartDiscountValue = (float) old('cart_discount', $isEdit ? ($order->cart_discount ?? 0) : 0);
    $branchLocation = $branchLocation ?? null;
    $branchName = $branchName ?? ($branchLocation?->name ?? 'No branch assigned');
    $hasBranch = $branchLocation !== null;
    $initialUnits = $initialUnits ?? [];
    $canSelectLocation = (bool) ($canSelectLocation ?? false);
    $locations = $locations ?? collect();
    $defaultLocationId = $defaultLocationId ?? ($branchLocation?->id ?? null);
    $customerDirectory = $customers
        ->map(fn ($customer) => [
            'id' => (int) $customer->id,
            'name' => $customer->name,
            'mobile' => $customer->mobile,
            'tel_no' => $customer->tel_no,
            'email' => $customer->email,
            'outstanding_due' => (float) ($customer->outstanding_due ?? 0),
            'open_invoices_count' => (int) ($customer->open_invoices_count ?? 0),
        ])
        ->values()
        ->all();
    $paymentMethodOptions = \App\Enums\PaymentMethod::options();
@endphp

<div x-data="orderForm({
        rows: @js($rows),
        taxRate: @js((float) $taxRateValue),
        discountMode: @js($cartDiscountValue > 0 ? 'amount' : 'percent'),
        discountValue: @js($cartDiscountValue),
        branchName: @js($branchName),
        hasBranch: @js($hasBranch),
        isEditOrder: @js($isEdit),
        paymentMethods: @js($paymentMethodOptions),
        oldPaymentMethod: @js(old('payment_method', '')),
        oldAmountReceived: @js(old('amount_received', '')),
        customers: @js($customerDirectory),
        initialCustomerName: @js(old('customer_name', $isEdit ? ($order->customer?->name ?? '') : '')),
        initialCustomerId: @js(old('customer_id', $isEdit ? $order->customer_id : '')),
        initialMobileNo: @js(old('mobile_no', $isEdit ? ($order->customer?->mobile ?? $order->customer?->tel_no ?? '') : '')),
        initialCustomerEmail: @js(old('customer_email', $isEdit ? ($order->customer?->email ?? '') : '')),
        initialUnits: @js($initialUnits),
        locationId: @js($defaultLocationId),
        locations: @js($locations->map(fn ($l) => ['id' => (int) $l->id, 'name' => $l->name])->values())
    })"
    x-init="init()"
    @barcode-scanned.window="handleHardwareScan($event.detail?.code)"
    class="space-y-6">

    @if($canSelectLocation && $locations->isNotEmpty())
        <input type="hidden" name="location_id" :value="locationId || ''">
    @endif

    <input type="hidden" name="confirm_and_invoice" :value="confirmAndInvoice ? '1' : '0'">
    <input type="hidden" name="cart_discount" :value="cartDiscount">
    <input type="hidden" name="payment_method" :value="paymentMethod">
    <input type="hidden" name="amount_received" :value="amountReceived">
    <input type="hidden" name="previous_due_paid" :value="effectivePreviousDuePaid">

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

    {{-- Main Layout: 2 Columns on Large Screens (Left: Order Info + Catalog | Right Sticky: Added Items Cart + Summary) --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        
        {{-- Left Column (7 cols): Order Information + Product Catalog --}}
        <div class="lg:col-span-7 space-y-5 min-w-0">

            {{-- Card 1: Order Information --}}
            <div class="rounded-3xl border border-line bg-surface p-4 sm:p-5 shadow-card transition-all overflow-hidden">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 mb-5 border-b border-line">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                            <x-icon name="enquiries" class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <h2 class="text-base sm:text-lg font-bold text-ink">Order Information</h2>
                            <p class="text-xs text-muted">Customer details and order date.</p>
                        </div>
                    </div>

                    {{-- Branch the order is booked against (compact & overflow-safe on mobile) --}}
                    @if($canSelectLocation && $locations->isNotEmpty() && !$isEdit)
                        <div class="flex items-center gap-1.5 rounded-xl bg-soft/80 border border-line px-2.5 py-1 text-xs w-full sm:w-auto sm:max-w-[250px] min-w-0">
                            <span class="size-1.5 shrink-0 rounded-full bg-success animate-pulse"></span>
                            <label for="so_location_select" class="text-[11px] font-medium text-muted shrink-0">Branch:</label>
                            <div class="min-w-0 flex-1">
                                <select id="so_location_select"
                                        x-model="locationId"
                                        @change="onLocationChange()"
                                        data-compact="true"
                                        class="w-full min-w-0 truncate bg-transparent text-xs font-semibold text-ink focus:outline-hidden cursor-pointer">
                                    @foreach($locations as $loc)
                                        <option value="{{ $loc->id }}">{{ $loc->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                    @else
                        <div class="inline-flex items-center gap-1.5 rounded-xl px-2.5 py-1 text-xs border max-w-full sm:max-w-[250px] min-w-0"
                             :class="hasBranch ? 'bg-soft/80 border-line' : 'bg-danger/10 border-danger/30'">
                            <span class="size-1.5 shrink-0 rounded-full" :class="hasBranch ? 'bg-success animate-pulse' : 'bg-danger'"></span>
                            <span class="text-[11px] text-muted shrink-0">Branch:</span>
                            <span class="font-semibold truncate" :class="hasBranch ? 'text-ink' : 'text-danger'" x-text="branchName"></span>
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
                    
                    {{-- Customer Picker — Select2-style searchable combobox --}}
                    <div>
                        <label for="customer_picker_input" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                            Customer Name<span class="text-danger">*</span>
                        </label>
                        <div class="relative" @click.outside="closeCustomerPicker()">
                            {{-- No name attr + readonly-until-interaction: stops the browser's autofill popup (email/profile suggestions). Value is submitted via the hidden customer_name field below. --}}
                            <input type="text" id="customer_picker_input" autocomplete="off" required readonly
                                   x-model="customerName"
                                   @pointerdown="$el.removeAttribute('readonly')"
                                   @focus="openCustomerPicker(); $el.removeAttribute('readonly')"
                                   @input="onCustomerInput()"
                                   @keydown="onCustomerKeydown($event)"
                                   placeholder="Search by name or mobile, or type a new name..."
                                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 pl-10 pr-10 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('customer_name') border-danger @enderror"
                                   :class="clientErrors.customer_name ? 'border-danger ring-2 ring-danger/20' : ''">
                            <x-icon name="search" class="size-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-muted pointer-events-none" />
                            <button type="button" x-show="customerName.trim() !== ''" x-cloak
                                    @click="clearCustomer()"
                                    class="absolute right-3 top-1/2 -translate-y-1/2 p-1 rounded-lg text-muted hover:text-danger hover:bg-soft transition-colors cursor-pointer"
                                    title="Clear customer">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>

                            {{-- Select2-style dropdown panel --}}
                            <div x-show="customerPickerOpen" x-cloak
                                 x-transition:enter="transition ease-out duration-100"
                                 x-transition:enter-start="opacity-0 -translate-y-1"
                                 x-transition:enter-end="opacity-100 translate-y-0"
                                 @mousedown.prevent
                                 class="absolute left-0 right-0 z-40 mt-2 overflow-hidden rounded-2xl border border-line bg-surface shadow-2xl">
                                <div class="max-h-64 overflow-y-auto custom-scrollbar p-1.5">
                                    <template x-for="(item, index) in customerOptions" :key="item.id">
                                        <button type="button"
                                                @click="chooseCustomer(item)"
                                                @mouseenter="customerHighlight = index"
                                                class="flex w-full items-center justify-between gap-3 rounded-xl px-3 py-2.5 text-left transition-colors cursor-pointer"
                                                :class="customerHighlight === index ? 'bg-brand-500/10' : ''">
                                            <div class="min-w-0">
                                                <div class="truncate text-sm font-semibold text-ink" x-text="item.name"></div>
                                                <div class="text-[11px] text-muted tabular-nums" x-text="item.mobile || item.tel_no || 'No phone'"></div>
                                            </div>
                                            <template x-if="(parseFloat(item.outstanding_due) || 0) > 0">
                                                <span class="shrink-0 rounded-full bg-warning/10 px-2 py-0.5 text-[10px] font-bold text-warning ring-1 ring-warning/20 tabular-nums"
                                                      x-text="'Due ' + formatMoney(item.outstanding_due)"></span>
                                            </template>
                                        </button>
                                    </template>

                                    <button type="button" x-show="canCreateCustomer" x-cloak
                                            @click="createCustomerFromInput()"
                                            @mouseenter="customerHighlight = customerOptions.length"
                                            class="flex w-full items-center gap-2 rounded-xl px-3 py-2.5 text-left text-sm font-semibold text-brand-500 hover:bg-brand-500/10 transition-colors cursor-pointer"
                                            :class="customerHighlight === customerOptions.length ? 'bg-brand-500/10' : ''">
                                        <x-icon name="plus" class="size-4 shrink-0" />
                                        <span class="truncate">Create new customer “<span x-text="customerName.trim()"></span>”</span>
                                    </button>

                                    <div x-show="customerOptions.length === 0 && !canCreateCustomer" x-cloak
                                         class="px-3 py-4 text-center text-xs text-muted">
                                        No matching customers found.
                                    </div>
                                </div>
                            </div>
                        </div>
                        <input type="hidden" name="customer_name" x-model="customerName">
                        <input type="hidden" id="customer_id" name="customer_id" x-model="selectedCustomerId">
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
                                   value="{{ old('mobile_no', $isEdit ? ($order->customer?->mobile ?? $order->customer?->tel_no ?? '') : '') }}"
                                   x-model="mobileNo"
                                   @input="clearClientError('mobile_no')"
                                   placeholder="e.g. 018XXXXXXXX"
                                   class="w-full rounded-xl border border-line bg-surface pl-9 pr-3 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('mobile_no') border-danger @enderror"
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
                                   value="{{ old('customer_email', $isEdit ? ($order->customer?->email ?? '') : '') }}"
                                   x-model="customerEmail"
                                   placeholder="customer@example.com"
                                   class="w-full rounded-xl border border-line bg-surface pl-9 pr-3 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('customer_email') border-danger @enderror">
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

            {{-- Card 2: Product Catalog & Scanner --}}
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
                
                {{-- Card Header & Product Search Bar --}}
                <div class="p-4 sm:p-5 bg-canvas/20 space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-warning/10 text-warning ring-1 ring-warning/20">
                                <x-icon name="box" class="size-5" />
                            </div>
                            <div class="min-w-0">
                                <h3 class="text-base sm:text-lg font-bold text-ink">Available Products</h3>
                                <p class="text-xs text-muted">Click <strong>+ Add</strong> to add items directly to the order cart on the right.</p>
                            </div>
                        </div>

                        {{-- Mobile quick jump to Cart + Desktop counter pill --}}
                        <a href="#order-cart-panel"
                           class="inline-flex items-center gap-2 rounded-xl bg-surface border border-line px-3 py-1.5 text-xs shadow-2xs hover:border-brand-500/40 transition-colors self-start sm:self-auto shrink-0">
                            <x-icon name="cart" class="size-3.5 text-brand-500" />
                            <span class="text-muted">In Cart:</span>
                            <span class="font-bold text-ink tabular-nums" x-text="rows.length"></span>
                        </a>
                    </div>

                    {{-- Search Input --}}
                    <div class="relative">
                        <input type="text"
                               id="sales_order_imei_scanner"
                               x-ref="searchInput"
                               x-model="searchQuery"
                               @input.debounce.250ms="onSearchInput()"
                               @keydown.enter.prevent="onSearchEnter()"
                               @keydown.escape="searchQuery = ''"
                               placeholder="Search product or scan barcode / IMEI..."
                               :placeholder="hasBranch ? 'Search product or scan barcode / IMEI...' : '⚠️ No branch assigned to your account...'"
                               :disabled="!hasBranch"
                               class="w-full rounded-2xl border border-line bg-surface px-4 py-3 pl-11 pr-36 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 disabled:bg-soft disabled:cursor-not-allowed transition-all">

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
                            <button type="button"
                                    @click="startScanner()"
                                    :disabled="!hasBranch"
                                    class="inline-flex items-center gap-1 rounded-lg border border-brand-500/30 bg-brand-500/10 px-2.5 py-1 text-[11px] font-semibold text-brand-500 hover:bg-brand-500 hover:text-on-brand disabled:opacity-40 disabled:cursor-not-allowed transition-colors cursor-pointer"
                                    title="Activate IMEI / barcode scanner — scanned products are added automatically">
                                <svg class="size-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 7V5a2 2 0 012-2h2M17 3h2a2 2 0 012 2v2M21 17v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2M7 12h10"/>
                                </svg>
                                <span>Scan IMEI</span>
                            </button>
                        </div>
                    </div>

                    {{-- Scan Feedback Banner --}}
                    <div x-show="scanFeedback.message !== ''" x-cloak
                         class="flex items-center justify-between gap-2 rounded-xl border px-3.5 py-2 text-xs font-semibold transition-all"
                         :class="{
                             'border-success/30 bg-success/10 text-success': scanFeedback.type === 'success',
                             'border-danger/30 bg-danger/10 text-danger': scanFeedback.type === 'error',
                             'border-brand-500/30 bg-brand-500/10 text-brand-500': scanFeedback.type === 'info'
                         }">
                        <span x-text="scanFeedback.message"></span>
                        <button type="button" @click="scanFeedback = { type: '', message: '' }" class="opacity-70 hover:opacity-100 cursor-pointer">&times;</button>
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

                        {{-- Catalogue: spacious modern product cards --}}
                        <div x-show="filteredUnits.length > 0"
                             class="max-h-[28rem] overflow-y-auto rounded-2xl border border-line bg-canvas/35 p-2.5 sm:p-3 custom-scrollbar">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <template x-for="unit in filteredUnits" :key="unit.id">
                                    <div class="group rounded-2xl border bg-surface p-3.5 shadow-2xs transition-all flex flex-col justify-between gap-3 hover:border-brand-500/40 hover:shadow-sm"
                                         :class="{
                                             'opacity-55': unit.stock <= 0,
                                             'border-brand-500/50 ring-1 ring-brand-500/15 bg-brand-500/[0.02]': rows.some(r => r.unit_id === unit.id),
                                             'border-line': !rows.some(r => r.unit_id === unit.id)
                                         }">
                                        <div class="min-w-0 space-y-1.5">
                                            <div class="flex items-start justify-between gap-2">
                                                <h4 class="text-sm font-bold text-ink leading-snug line-clamp-2" x-text="unit.display_name"></h4>
                                                <template x-if="unit.sku">
                                                    <span class="inline-flex shrink-0 items-center rounded-md bg-soft px-1.5 py-0.5 font-mono text-[10px] font-semibold text-muted border border-line/80" x-text="unit.sku"></span>
                                                </template>
                                            </div>

                                            <p x-show="productSpecsText(unit)" class="text-[11px] text-muted truncate" x-text="productSpecsText(unit)"></p>

                                            <template x-if="unit.imeis && unit.imeis.length > 0">
                                                <div class="flex flex-wrap gap-1 pt-0.5">
                                                    <template x-for="(imei, iIdx) in unit.imeis.slice(0, 2)" :key="imei">
                                                        <span class="inline-flex items-center rounded-md border border-brand-500/20 bg-brand-500/5 px-1.5 py-0.5 text-[10px] font-mono font-semibold text-ink"
                                                              x-text="'IMEI: ' + imei"></span>
                                                    </template>
                                                    <span x-show="unit.imeis.length > 2"
                                                          class="inline-flex items-center rounded-md bg-soft px-1.5 py-0.5 text-[10px] font-semibold text-muted"
                                                          x-text="'+' + (unit.imeis.length - 2) + ' more'"></span>
                                                </div>
                                            </template>
                                        </div>

                                        <div class="pt-2.5 border-t border-line/60 flex items-center justify-between gap-2">
                                            <div class="min-w-0 space-y-1">
                                                <div x-show="unit.sale_price > 0" class="text-sm font-extrabold text-brand-500 tabular-nums leading-none" x-text="formatMoney(unit.sale_price)"></div>
                                                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-bold ring-1"
                                                      :class="unit.stock <= 5 ? 'bg-warning/10 text-warning ring-warning/20' : 'bg-success/10 text-success ring-success/20'">
                                                    <span class="size-1.5 rounded-full" :class="unit.stock <= 5 ? 'bg-warning' : 'bg-success'"></span>
                                                    <span x-text="unit.stock + ' ' + unit.unit"></span>
                                                </span>
                                            </div>

                                            <button type="button"
                                                    @click="addRow(unit)"
                                                    :disabled="unit.stock <= 0"
                                                    class="btn-scale inline-flex items-center gap-1 whitespace-nowrap shrink-0 rounded-xl px-3 py-1.5 text-xs font-semibold shadow-2xs transition-all cursor-pointer"
                                                    :class="unit.stock > 0
                                                        ? (rows.some(r => r.unit_id === unit.id)
                                                            ? 'bg-success text-on-brand hover:bg-success/90'
                                                            : 'bg-brand-500 hover:bg-brand-600 text-on-brand')
                                                        : 'bg-soft text-muted cursor-not-allowed border border-line'">
                                                <x-icon name="plus" class="size-3.5 shrink-0" />
                                                <span x-text="unit.stock <= 0 ? 'Out' : (rows.some(r => r.unit_id === unit.id) ? 'Add (' + (rows.find(r => r.unit_id === unit.id)?.quantity || 1) + ')' : 'Add')"></span>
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
            </div>
        </div>

        {{-- Right Column (5 cols): Sticky Added Items Cart + Order Summary & Submit --}}
        <div id="order-cart-panel" class="lg:col-span-5 space-y-5 lg:sticky lg:top-4 min-w-0">

            {{-- Unified Order Cart & Summary Card --}}
            <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">

                {{-- Cart Header --}}
                <div class="px-4 sm:px-5 py-4 border-b border-line flex items-center justify-between gap-3 bg-canvas/25">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                            <x-icon name="cart" class="size-5" />
                        </div>
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <h3 class="text-base font-bold text-ink">Order Cart</h3>
                                <span class="inline-flex items-center rounded-full bg-brand-500/10 px-2 py-0.5 text-[11px] font-bold text-brand-500 tabular-nums"
                                      x-text="rows.length + ' ' + (rows.length === 1 ? 'item' : 'items')"></span>
                            </div>
                            <p class="text-xs text-muted">Adjust qty, rate, or discount live</p>
                        </div>
                    </div>

                    <button type="button"
                            x-show="rows.length > 0"
                            x-cloak
                            @click="rows = []"
                            class="text-[11px] font-semibold text-muted hover:text-danger transition-colors cursor-pointer shrink-0">
                        Clear all
                    </button>
                </div>

                {{-- Added Items List (No scrolling back down needed!) --}}
                <div x-show="rows.length > 0" x-cloak class="max-h-[42vh] overflow-y-auto divide-y divide-line custom-scrollbar">
                    <template x-for="(row, index) in rows" :key="row.unit_id">
                        <div class="p-3.5 sm:p-4 space-y-2.5 transition-colors hover:bg-soft/30"
                             :class="{'bg-danger/5': (parseFloat(row.quantity) || 0) > (parseFloat(row.stock) || 0)}">
                            <input type="hidden" :name="`items[${index}][unit_id]`" :value="row.unit_id">

                            {{-- Item Title + Stock + Remove --}}
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-1.5">
                                        <span class="inline-flex size-5 shrink-0 items-center justify-center rounded-md bg-soft text-[10px] font-bold text-muted tabular-nums" x-text="index + 1"></span>
                                        <h4 class="text-sm font-bold text-ink leading-snug truncate" x-text="row.product_name" :title="row.product_name"></h4>
                                    </div>
                                    <div class="mt-1 flex items-center gap-1.5 flex-wrap">
                                        <span x-show="row.specs_text" class="text-[11px] text-muted" x-text="row.specs_text"></span>
                                        <template x-if="typeof row.stock !== 'undefined'">
                                            <span class="inline-flex items-center gap-1 rounded-full px-1.5 py-0.5 text-[10px] font-bold tabular-nums"
                                                  :class="row.stock > 5 ? 'bg-success/10 text-success' : (row.stock > 0 ? 'bg-warning/10 text-warning' : 'bg-danger/10 text-danger')">
                                                <span x-text="'Stock: ' + row.stock + ' ' + (row.unit || 'Pcs')"></span>
                                            </span>
                                        </template>
                                    </div>

                                    {{-- Scanned / Selected IMEIs --}}
                                    <template x-if="row.selected_units && row.selected_units.length > 0">
                                        <div class="mt-1.5 flex flex-wrap gap-1">
                                            <template x-for="(pu, pIdx) in row.selected_units" :key="pu.id">
                                                <span class="inline-flex items-center gap-1 rounded-md border border-success/30 bg-success/10 px-1.5 py-0.5 text-[10px] font-mono font-semibold text-ink">
                                                    <span x-text="'IMEI: ' + pu.label"></span>
                                                    <button type="button"
                                                            @click="removeSelectedUnit(row, index, pIdx)"
                                                            class="text-muted hover:text-danger font-bold cursor-pointer leading-none"
                                                            title="Remove scanned IMEI">&times;</button>
                                                    <input type="hidden" :name="`items[${index}][product_unit_ids][${pIdx}]`" :value="pu.id">
                                                </span>
                                            </template>
                                        </div>
                                    </template>
                                    <template x-if="(!row.selected_units || row.selected_units.length === 0) && row.imeis && row.imeis.length > 0">
                                        <div class="mt-1 flex flex-wrap gap-1">
                                            <template x-for="imei in row.imeis.slice(0, 2)" :key="imei">
                                                <span class="inline-flex items-center rounded border border-brand-500/20 bg-brand-500/5 px-1.5 py-0.5 text-[10px] font-mono font-semibold text-ink"
                                                      x-text="'IMEI: ' + imei"></span>
                                            </template>
                                            <span x-show="row.imeis.length > 2"
                                                  class="inline-flex items-center rounded bg-soft px-1.5 py-0.5 text-[10px] font-semibold text-muted"
                                                  x-text="'+' + (row.imeis.length - 2) + ' more'"></span>
                                        </div>
                                    </template>
                                </div>

                                <button type="button"
                                        @click="rows.splice(index, 1)"
                                        class="p-1.5 rounded-lg text-muted hover:text-danger hover:bg-danger/10 transition-colors cursor-pointer shrink-0"
                                        title="Remove item">
                                    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                </button>
                            </div>

                            {{-- Compact Inline Controls: Qty | Rate | Discount --}}
                            <div class="grid grid-cols-12 gap-2 items-end">
                                {{-- Qty Stepper --}}
                                <div class="col-span-5">
                                    <label class="block text-[10px] font-semibold uppercase tracking-wider text-muted mb-1">Qty</label>
                                    <div class="flex items-center gap-1">
                                        <button type="button"
                                                @click="decrementQty(row)"
                                                :disabled="row.quantity <= 1"
                                                class="flex size-7 shrink-0 items-center justify-center rounded-lg border border-line bg-soft text-ink hover:bg-surface disabled:opacity-40 disabled:cursor-not-allowed transition-colors cursor-pointer">
                                            <span class="text-xs font-bold">−</span>
                                        </button>
                                        <input type="number"
                                               min="1"
                                               :max="row.stock"
                                               step="1"
                                               :name="`items[${index}][quantity]`"
                                               x-model.number="row.quantity"
                                               @input="validateStock(row)"
                                               class="w-full min-w-0 text-center rounded-lg border px-1.5 py-1 text-xs font-bold text-ink tabular-nums shadow-2xs focus:outline-hidden transition-all"
                                               :class="(parseFloat(row.quantity) || 0) > (parseFloat(row.stock) || 0) ? 'border-danger bg-danger/10 text-danger focus:ring-2 focus:ring-danger' : 'border-line bg-surface focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20'">
                                        <button type="button"
                                                @click="incrementQty(row)"
                                                :disabled="row.quantity >= row.stock"
                                                class="flex size-7 shrink-0 items-center justify-center rounded-lg border border-line bg-soft text-ink hover:bg-surface disabled:opacity-40 disabled:cursor-not-allowed transition-colors cursor-pointer"
                                                :title="row.quantity >= row.stock ? 'Max available stock reached' : 'Add 1'">
                                            <span class="text-xs font-bold">+</span>
                                        </button>
                                    </div>
                                </div>

                                {{-- Unit Rate --}}
                                <div class="col-span-4">
                                    <label class="block text-[10px] font-semibold uppercase tracking-wider text-muted mb-1">Rate (৳)</label>
                                    <input type="number"
                                           min="0"
                                           step="0.01"
                                           :name="`items[${index}][unit_price]`"
                                           x-model.number="row.unit_price"
                                           class="w-full min-w-0 rounded-lg border border-line bg-surface px-2 py-1 text-xs font-semibold text-ink tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                </div>

                                {{-- Line Discount --}}
                                <div class="col-span-3">
                                    <label class="block text-[10px] font-semibold uppercase tracking-wider text-muted mb-1">Disc (৳)</label>
                                    <input type="number"
                                           min="0"
                                           step="0.01"
                                           :name="`items[${index}][discount]`"
                                           x-model.number="row.discount"
                                           class="w-full min-w-0 rounded-lg border border-line bg-surface px-2 py-1 text-xs font-semibold text-ink tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                </div>
                            </div>

                            {{-- Line Subtotal & Stock Warning --}}
                            <div class="flex items-center justify-between gap-2 pt-0.5 text-xs">
                                <div>
                                    <template x-if="(parseFloat(row.quantity) || 0) > (parseFloat(row.stock) || 0)">
                                        <span class="text-[11px] font-bold text-danger inline-flex items-center gap-1">
                                            <x-icon name="alert-triangle" class="size-3" />
                                            <span x-text="'Max stock: ' + row.stock"></span>
                                        </span>
                                    </template>
                                </div>
                                <div class="text-xs font-extrabold text-ink tabular-nums whitespace-nowrap">
                                    <span class="text-muted font-medium mr-1">Subtotal:</span>
                                    <span x-text="formatMoney(Math.max(0, ((parseFloat(row.quantity) || 0) * (parseFloat(row.unit_price) || 0)) - (parseFloat(row.discount) || 0)))"></span>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                {{-- Empty Cart State --}}
                <div x-show="rows.length === 0" x-cloak class="py-8 px-5 text-center bg-canvas/10 border-b border-line">
                    <div class="flex size-12 mx-auto items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-line mb-2.5 shadow-2xs">
                        <x-icon name="cart" class="size-6" />
                    </div>
                    <h4 class="text-sm font-bold text-ink">No products added yet</h4>
                    <p class="text-xs text-muted mt-1 leading-relaxed">
                        Click <strong>+ Add</strong> on any product on the left or scan an IMEI to build this order.
                    </p>
                </div>

                {{-- Stock Conflict Alert Banner --}}
                <div x-show="hasStockErrors" x-cloak class="p-3.5 border-t border-danger/30 bg-danger/10">
                    <div class="flex items-start gap-2.5">
                        <div class="flex size-7 shrink-0 items-center justify-center rounded-lg bg-danger/20 text-danger">
                            <x-icon name="alert-triangle" class="size-4" />
                        </div>
                        <div class="min-w-0 flex-1">
                            <h5 class="text-xs font-bold text-danger">Stock Limit Exceeded!</h5>
                            <p class="text-[11px] text-danger/90 mt-0.5">
                                Adjust quantities exceeding stock at <span class="font-bold underline" x-text="branchName"></span>.
                            </p>
                        </div>
                    </div>
                </div>

                {{-- Backend Server Validation Errors for Items --}}
                @if($errors->has('items') || $errors->has('items.*'))
                    <div class="px-4 sm:px-5 py-3 border-t border-danger/20 bg-danger/5 space-y-1">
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

                {{-- Order Summary Totals & Actions --}}
                <div class="p-4 sm:p-5 border-t border-line bg-surface space-y-4">
                    {{-- Calculation rows --}}
                    <div class="space-y-2 text-xs sm:text-sm">
                        <div class="flex items-center justify-between text-muted">
                            <span>Units / Subtotal</span>
                            <span class="font-bold text-ink tabular-nums">
                                <span class="text-xs font-medium text-muted mr-1" x-text="'(' + totalUnits + ' units)'"></span>
                                <span x-text="formatMoney(subtotal)"></span>
                            </span>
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
                        <div class="pt-2.5 border-t border-line flex items-baseline justify-between">
                            <div>
                                <span class="text-xs font-semibold uppercase tracking-wider text-muted block">Grand Total</span>
                                <span class="text-[11px] text-muted">Inclusive of discounts &amp; tax</span>
                            </div>
                            <span class="text-2xl font-extrabold text-brand-500 tabular-nums" x-text="formatMoney(grandTotal)"></span>
                        </div>
                    </div>

                    {{-- Notice Box --}}
                    <div class="rounded-2xl border border-line bg-canvas/30 p-3 text-[11px] text-muted space-y-1">
                        <div class="flex items-center gap-1.5 font-bold text-ink">
                            <x-icon name="alert-triangle" class="size-3.5 text-brand-500 shrink-0" />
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
                    <div class="space-y-2 pt-1">
                        <button type="submit"
                                @click="validateBeforeSubmit($event)"
                                :disabled="rows.length === 0 || hasStockErrors"
                                class="btn-scale w-full inline-flex items-center justify-center gap-2 rounded-2xl bg-brand-500 hover:bg-brand-600 disabled:opacity-50 disabled:cursor-not-allowed px-5 py-3 text-sm font-bold text-on-brand shadow-sm transition-all cursor-pointer">
                            <x-icon name="check" class="size-4" />
                            <span>{{ $isEdit ? 'Save Changes' : 'Create Sales Order' }}</span>
                        </button>

                        <a href="{{ $cancelUrl ?? route('sales-orders.index') }}"
                           class="btn-scale w-full inline-flex items-center justify-center rounded-2xl border border-line bg-surface hover:bg-soft px-5 py-2.5 text-xs font-semibold text-ink transition-colors">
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
             class="fixed inset-0 bg-black/60 backdrop-blur-sm"></div>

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
                            <p class="text-sm font-bold text-ink break-words" x-text="modalCustomerName"></p>
                            <p class="text-xs text-muted tabular-nums break-all">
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

                    {{-- Order Discount (% or ৳) --}}
                    <div class="border-t border-line bg-soft/70 px-4 py-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                        <div class="flex items-center gap-2">
                            <label for="so_modal_discount_value" class="text-xs font-bold uppercase tracking-wider text-ink cursor-pointer">
                                Order Discount
                            </label>
                            <span class="inline-flex items-center rounded-md bg-surface px-1.5 py-0.5 text-[10px] font-semibold text-muted ring-1 ring-line">
                                % or ৳
                            </span>
                            <button type="button"
                                    x-show="discountValue > 0"
                                    x-cloak
                                    @click="clearDiscount()"
                                    title="Clear discount"
                                    aria-label="Clear discount"
                                    class="inline-flex items-center gap-0.5 rounded-full bg-danger/10 px-2 py-0.5 text-[10px] font-bold text-danger hover:bg-danger/20 transition-colors cursor-pointer">
                                <span>&times;</span>
                                <span>Clear</span>
                            </button>
                        </div>
                        <div class="flex items-center justify-between sm:justify-end gap-2.5">
                            <span x-show="cartDiscount > 0"
                                  x-cloak
                                  class="inline-flex items-center rounded-full bg-danger/10 px-2.5 py-1 text-xs font-bold text-danger ring-1 ring-danger/20 tabular-nums"
                                  x-text="'-' + formatMoney(cartDiscount)"></span>
                            <div class="inline-flex items-center rounded-xl border-2 border-brand-500/35 bg-surface overflow-hidden shadow-xs focus-within:border-brand-500 focus-within:ring-3 focus-within:ring-brand-500/20 transition-all">
                                <input type="number" id="so_modal_discount_value" step="0.01" min="0"
                                       x-model.number="discountValue"
                                       @input="syncExpectedPaymentAmount()"
                                       aria-label="Order Discount"
                                       placeholder="0.00"
                                       class="w-28 sm:w-32 bg-transparent px-3 py-2 text-sm font-bold text-ink text-right tabular-nums placeholder:text-muted/60 focus:outline-hidden">
                                <div class="flex items-center border-l border-line bg-soft p-1 gap-0.5">
                                    <button type="button" @click="setDiscountMode('percent')"
                                            class="rounded-lg px-2.5 py-1 text-xs font-extrabold transition-colors cursor-pointer"
                                            :class="discountMode === 'percent' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:text-ink hover:bg-surface'">%</button>
                                    <button type="button" @click="setDiscountMode('amount')"
                                            class="rounded-lg px-2.5 py-1 text-xs font-extrabold transition-colors cursor-pointer"
                                            :class="discountMode === 'amount' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:text-ink hover:bg-surface'">৳</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Grand Total Bar --}}
                    <div class="border-t border-line bg-brand-500/8 px-4 py-3 flex items-center justify-between gap-3">
                        <div>
                            <p class="text-xs font-bold text-ink">
                                Grand Total
                                <span class="font-medium text-muted"
                                      x-text="`(${rows.length} ${rows.length === 1 ? 'item' : 'items'}, ${totalUnits} ${totalUnits === 1 ? 'unit' : 'units'})`"></span>
                            </p>
                            <p x-show="totalSavings > 0 || taxAmount > 0" class="text-[11px] text-muted tabular-nums mt-0.5">
                                <span x-show="totalSavings > 0" x-text="'Discount: -' + formatMoney(totalSavings)"></span>
                                <span x-show="totalSavings > 0 && taxAmount > 0"> · </span>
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
                                        @click="selectPaymentMethod(methodKey)"
                                        class="btn-scale rounded-xl border px-2.5 py-2 text-xs font-semibold text-center transition-all cursor-pointer truncate"
                                        :class="paymentMethod === methodKey
                                            ? (methodKey === 'due' ? 'border-warning bg-warning text-white shadow-xs' : 'border-brand-500 bg-brand-500 text-on-brand shadow-xs')
                                            : 'border-line bg-surface text-ink hover:border-brand-500/40 hover:bg-soft'">
                                    <span x-text="methodLabel"></span>
                                </button>
                            </template>
                        </div>

                        {{-- Retailer Due Summary (visible when Due is selected or customer has existing due) --}}
                        <div x-show="isDueMethod || previousCustomerDue > 0"
                             x-cloak
                             class="rounded-xl border border-warning/30 bg-warning/10 p-3 space-y-1.5 text-xs">
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-bold text-ink">Retailer / Customer Due Tracker</span>
                                <span x-show="previousOpenInvoices > 0"
                                      class="rounded-full bg-surface px-2 py-0.5 text-[10px] font-bold text-muted ring-1 ring-line"
                                      x-text="previousOpenInvoices + (previousOpenInvoices === 1 ? ' open invoice' : ' open invoices')"></span>
                            </div>
                            <div class="grid grid-cols-3 gap-2 pt-1 text-[11px]">
                                <div class="rounded-lg bg-surface/80 px-2.5 py-1.5 border border-line">
                                    <p class="text-muted">Previous Due</p>
                                    <p class="font-bold text-ink tabular-nums" x-text="formatMoney(previousCustomerDue)"></p>
                                </div>
                                <div class="rounded-lg bg-surface/80 px-2.5 py-1.5 border border-line">
                                    <p class="text-muted">This Invoice Due</p>
                                    <p class="font-bold text-warning tabular-nums" x-text="formatMoney(thisInvoiceDue)"></p>
                                </div>
                                <div class="rounded-lg bg-surface/80 px-2.5 py-1.5 border border-warning/40">
                                    <p class="text-muted">Remaining Total Due</p>
                                    <p class="font-extrabold text-danger tabular-nums" x-text="formatMoney(cumulativeCustomerDue)"></p>
                                </div>
                            </div>

                            {{-- Option to settle previous due together with this new purchase --}}
                            <div x-show="previousCustomerDue > 0" class="pt-2 border-t border-warning/25 space-y-2">
                                <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                                    <input type="checkbox"
                                           x-model="settlePreviousDue"
                                           @change="onToggleSettlePreviousDue()"
                                           class="size-4 rounded border-line text-brand-500 focus:ring-brand-500">
                                    <span class="font-semibold text-ink">Pay previous due together with this order</span>
                                </label>
                                <div x-show="settlePreviousDue" x-cloak class="flex items-center justify-between gap-2 bg-surface/90 rounded-lg px-2.5 py-2 border border-line">
                                    <span class="text-[11px] text-muted">Previous due paying now (max <span class="font-semibold text-ink tabular-nums" x-text="formatMoney(previousCustomerDue)"></span>):</span>
                                    <input type="number"
                                           step="0.01"
                                           min="0"
                                           :max="previousCustomerDue"
                                           x-model="previousDuePayAmount"
                                           @input="syncExpectedPaymentAmount()"
                                           class="w-28 rounded-lg border border-line bg-surface px-2 py-1 text-xs font-bold text-ink text-right tabular-nums focus:border-brand-500 focus:outline-hidden">
                                </div>
                            </div>
                        </div>

                        {{-- Amount Received Input --}}
                        <div class="pt-1">
                            <div class="flex items-center justify-between gap-2 mb-1.5">
                                <label for="modal_amount_received" class="text-xs font-bold uppercase tracking-wider text-ink">
                                    <span x-text="isDueMethod ? 'Down Payment Received Now (BDT)' : 'Amount Received (BDT)'"></span>
                                    <span class="text-danger">*</span>
                                </label>
                                <span x-show="!isDueMethod && isExactPayment"
                                      class="inline-flex items-center gap-1 rounded-full bg-success/10 px-2 py-0.5 text-[10px] font-bold text-success ring-1 ring-success/20">
                                    <span class="size-1.5 rounded-full bg-success"></span>
                                    Exact Full Payment
                                </span>
                                <span x-show="isDueMethod"
                                      x-cloak
                                      class="inline-flex items-center gap-1 rounded-full bg-warning/15 px-2 py-0.5 text-[10px] font-bold text-warning ring-1 ring-warning/30">
                                    <span class="size-1.5 rounded-full bg-warning"></span>
                                    Credit / Due Sale
                                </span>
                                <button type="button"
                                        x-show="!isDueMethod && !isExactPayment"
                                        @click="amountReceived = totalPayableNow.toFixed(2); modalError = ''"
                                        class="text-[11px] font-bold text-brand-500 hover:underline cursor-pointer">
                                    Set Exact (<span x-text="formatMoney(totalPayableNow)"></span>)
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
                                       :class="isValidPayment ? 'border-success/50 focus:border-success focus:ring-success/20' : 'border-danger/50 focus:border-danger focus:ring-danger/20'">
                            </div>
                            <p class="mt-1.5 text-[11px] text-muted" x-show="!isDueMethod">
                                Full payment (<span class="font-semibold text-ink tabular-nums" x-text="formatMoney(totalPayableNow)"></span><span x-show="effectivePreviousDuePaid > 0" x-cloak> = <span x-text="formatMoney(expectedTotal)"></span> order + <span x-text="formatMoney(effectivePreviousDuePaid)"></span> previous due</span>) is required.
                            </p>
                            <p class="mt-1.5 text-[11px] text-muted" x-show="isDueMethod" x-cloak>
                                Leave as <span class="font-semibold text-ink">0.00</span> for full Due, or enter a partial payment received now. Remaining due (<span class="font-semibold text-danger tabular-nums" x-text="formatMoney(thisInvoiceDue)"></span>) will be tracked against this invoice &amp; retailer.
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
        imeis: Array.isArray(unit.imeis) ? unit.imeis : [],
        product_units: Array.isArray(unit.product_units) ? unit.product_units : []
    });

    const initialCatalogue = Array.isArray(state.initialUnits) ? state.initialUnits.map(mapUnit) : [];

    return {
        rows: (state.rows || []).map(r => ({
            unit_id: r.unit_id,
            product_name: r.product_name,
            unit: r.unit || 'Pcs',
            specs_text: r.specs_text || '',
            imeis: Array.isArray(r.imeis) ? r.imeis : [],
            selected_units: Array.isArray(r.selected_units) ? r.selected_units : [],
            stock: typeof r.stock !== 'undefined' ? parseFloat(r.stock) : (parseFloat(r.quantity) || 1),
            quantity: parseFloat(r.quantity) || 1,
            unit_price: parseFloat(r.unit_price) || 0,
            discount: parseFloat(r.discount) || 0
        })),
        taxRate: parseFloat(state.taxRate) || 0,
        discountMode: state.discountMode === 'amount' ? 'amount' : 'percent',
        discountValue: parseFloat(state.discountValue) || 0,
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
        customers: Array.isArray(state.customers) ? state.customers : [],
        customerName: String(state.initialCustomerName || ''),
        selectedCustomerId: state.initialCustomerId !== null && state.initialCustomerId !== undefined ? String(state.initialCustomerId) : '',
        mobileNo: String(state.initialMobileNo || ''),
        customerEmail: String(state.initialCustomerEmail || ''),
        customerPickerOpen: false,
        customerHighlight: 0,
        mobileAutofilled: false,
        previousCustomerDue: 0,
        previousOpenInvoices: 0,
        settlePreviousDue: false,
        previousDuePayAmount: 0,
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
        scanFeedback: { type: '', message: '' },

        init() {
            if (this.selectedCustomerId !== '') {
                this.mobileAutofilled = true;
            }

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

        // ── Customer picker (Select2-style combobox) ────────────────

        normalizeCustomerName(value) {
            return String(value || '').trim().replace(/\s+/g, ' ').toLowerCase();
        },

        get customerOptions() {
            const term = this.customerName.trim().toLowerCase();
            if (term === '') {
                return this.customers;
            }

            return this.customers
                .filter(c =>
                    String(c.name || '').toLowerCase().includes(term)
                    || String(c.mobile || '').toLowerCase().includes(term)
                    || String(c.tel_no || '').toLowerCase().includes(term));
        },

        get exactCustomerMatch() {
            const key = this.normalizeCustomerName(this.customerName);
            if (key === '') return null;
            return this.customers.find(c => this.normalizeCustomerName(c.name) === key) || null;
        },

        get canCreateCustomer() {
            return this.customerName.trim() !== '' && !this.exactCustomerMatch;
        },

        openCustomerPicker() {
            this.customerPickerOpen = true;
            this.customerHighlight = 0;
        },

        closeCustomerPicker() {
            this.customerPickerOpen = false;
        },

        onCustomerInput() {
            this.openCustomerPicker();
            this.clearClientError('customer_name');

            const exact = this.exactCustomerMatch;
            if (exact) {
                this.selectedCustomerId = String(exact.id);
                this.mobileNo = exact.mobile || exact.tel_no || '';
                this.customerEmail = exact.email || '';
                this.mobileAutofilled = true;
                return;
            }

            this.selectedCustomerId = '';
            if (this.mobileAutofilled) {
                this.mobileNo = '';
                this.customerEmail = '';
                this.mobileAutofilled = false;
            }
        },

        onCustomerKeydown(event) {
            const total = this.customerOptions.length + (this.canCreateCustomer ? 1 : 0);

            if (!this.customerPickerOpen) {
                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    this.openCustomerPicker();
                }
                return;
            }

            if (event.key === 'ArrowDown') {
                event.preventDefault();
                if (total > 0) {
                    this.customerHighlight = (this.customerHighlight + 1) % total;
                }
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                if (total > 0) {
                    this.customerHighlight = (this.customerHighlight - 1 + total) % total;
                }
            } else if (event.key === 'Enter') {
                if (total > 0) {
                    event.preventDefault();
                    if (this.customerHighlight < this.customerOptions.length) {
                        this.chooseCustomer(this.customerOptions[this.customerHighlight]);
                    } else if (this.canCreateCustomer) {
                        this.createCustomerFromInput();
                    }
                } else {
                    this.closeCustomerPicker();
                }
            } else if (event.key === 'Escape') {
                event.preventDefault();
                this.closeCustomerPicker();
            } else if (event.key === 'Tab') {
                this.closeCustomerPicker();
            }
        },

        chooseCustomer(item) {
            this.customerName = item.name;
            this.selectedCustomerId = String(item.id);
            this.mobileNo = item.mobile || item.tel_no || '';
            this.customerEmail = item.email || '';
            this.mobileAutofilled = true;
            this.clearClientError('customer_name');
            this.closeCustomerPicker();
        },

        createCustomerFromInput() {
            this.selectedCustomerId = '';
            if (this.mobileAutofilled) {
                this.mobileNo = '';
                this.customerEmail = '';
                this.mobileAutofilled = false;
            }
            this.clearClientError('customer_name');
            this.closeCustomerPicker();
            this.$nextTick(() => document.getElementById('mobile_no')?.focus());
        },

        clearCustomer() {
            this.customerName = '';
            this.selectedCustomerId = '';
            if (this.mobileAutofilled) {
                this.mobileNo = '';
                this.customerEmail = '';
                this.mobileAutofilled = false;
            }
            this.openCustomerPicker();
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

        get cartDiscount() {
            const value = parseFloat(this.discountValue) || 0;
            if (value <= 0) return 0;
            const amount = this.discountMode === 'percent' ? (this.subtotal * value / 100) : value;
            return Math.min(this.subtotal, Math.round(amount * 100) / 100);
        },

        get totalSavings() {
            return Math.round((this.discountTotal + this.cartDiscount) * 100) / 100;
        },

        get taxableBase() {
            return Math.max(0, Math.round((this.subtotal - this.cartDiscount) * 100) / 100);
        },

        get taxAmount() {
            return Math.round((this.taxableBase * (parseFloat(this.taxRate) || 0) / 100) * 100) / 100;
        },

        get grandTotal() {
            return Math.max(0, Math.round((this.taxableBase + this.taxAmount) * 100) / 100);
        },

        setDiscountMode(mode) {
            this.discountMode = mode === 'amount' ? 'amount' : 'percent';
            this.syncExpectedPaymentAmount();
        },

        clearDiscount() {
            this.discountValue = 0;
            this.syncExpectedPaymentAmount();
        },

        syncExpectedPaymentAmount() {
            if (this.isEditOrder) return;
            this.amountReceived = this.isDueMethod
                ? this.effectivePreviousDuePaid.toFixed(2)
                : this.totalPayableNow.toFixed(2);
        },

        get expectedTotal() {
            return Math.max(0, Math.round(this.grandTotal * 100) / 100);
        },

        get effectivePreviousDuePaid() {
            if (!this.settlePreviousDue || this.previousCustomerDue <= 0) return 0;
            const val = parseFloat(this.previousDuePayAmount);
            if (isNaN(val) || val <= 0) return 0;
            return Math.min(this.previousCustomerDue, Math.round(val * 100) / 100);
        },

        get totalPayableNow() {
            return Math.max(0, Math.round((this.expectedTotal + this.effectivePreviousDuePaid) * 100) / 100);
        },

        get isDueMethod() {
            return this.paymentMethod === 'due';
        },

        get isExactPayment() {
            const parsed = parseFloat(this.amountReceived);
            if (isNaN(parsed)) return false;
            return Math.abs(Math.round(parsed * 100) / 100 - this.totalPayableNow) <= 0.01;
        },

        get isValidPayment() {
            const parsed = parseFloat(this.amountReceived);
            if (isNaN(parsed)) return false;
            const rounded = Math.round(parsed * 100) / 100;
            if (this.isDueMethod) {
                return rounded >= this.effectivePreviousDuePaid && rounded <= this.totalPayableNow + 0.01;
            }
            return Math.abs(rounded - this.totalPayableNow) <= 0.01;
        },

        get thisInvoiceDue() {
            if (!this.isDueMethod) return 0;
            const parsed = parseFloat(this.amountReceived);
            const paid = isNaN(parsed) ? 0 : Math.max(0, Math.round(parsed * 100) / 100);
            const paidForNewOrder = Math.max(0, paid - this.effectivePreviousDuePaid);
            return Math.max(0, Math.round((this.expectedTotal - paidForNewOrder) * 100) / 100);
        },

        get cumulativeCustomerDue() {
            return Math.max(0, Math.round((this.previousCustomerDue - this.effectivePreviousDuePaid + this.thisInvoiceDue) * 100) / 100);
        },

        onToggleSettlePreviousDue() {
            this.previousDuePayAmount = this.settlePreviousDue ? this.previousCustomerDue.toFixed(2) : 0;
            this.syncExpectedPaymentAmount();
        },

        selectPaymentMethod(methodKey) {
            this.paymentMethod = methodKey;
            this.modalError = '';
            if (methodKey === 'due') {
                this.amountReceived = this.effectivePreviousDuePaid.toFixed(2);
            } else {
                this.amountReceived = this.totalPayableNow.toFixed(2);
            }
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

        async handleHardwareScan(code) {
            const trimmed = String(code || '').trim();
            if (!trimmed || !this.hasBranch) return;
            this.searchQuery = trimmed;
            await this.scanOrAddExactMatch();
        },

        /**
         * Arm the barcode/IMEI scanner: focus the scan input so the next
         * hardware (keyboard-wedge) scan lands here and auto-adds the exact
         * product with its IMEI. No camera preview is involved.
         */
        startScanner() {
            if (!this.hasBranch) return;
            this.scanFeedback = { type: 'info', message: 'Scanner ready — scan an IMEI / barcode with your device; the product will be added automatically.' };
            this.$nextTick(() => {
                this.$refs.searchInput?.focus();
                this.$refs.searchInput?.select();
            });
        },

        async scanOrAddExactMatch() {
            const term = this.searchQuery.trim();
            if (term === '' || !this.hasBranch) return;

            this.scanFeedback = { type: '', message: '' };
            const normalizedImei = term.replace(/[\s\-]+/g, '').toLowerCase();

            // 1. Check loaded catalogue for an exact IMEI 1 or IMEI 2 match.
            if (normalizedImei !== '') {
                for (const unit of this.catalogue) {
                    const matchedPu = (unit.product_units || []).find(pu =>
                        String(pu.imei_1 || '').replace(/[\s\-]+/g, '').toLowerCase() === normalizedImei
                        || String(pu.imei_2 || '').replace(/[\s\-]+/g, '').toLowerCase() === normalizedImei
                    );
                    if (matchedPu) {
                        this.addScannedProductUnit(unit, matchedPu);
                        return;
                    }
                }
            }

            // 2. Typed / scanned product barcode that is already listed: add it directly.
            const direct = this.filteredUnits.find(unit => String(unit.barcode || '').toLowerCase() === term.toLowerCase());
            if (direct) {
                this.addRow(direct);
                return;
            }

            // 3. Query exact IMEI lookup endpoint (covers products beyond initial catalogue limit).
            const imeiLookup = await this.lookupImei(term);
            if (imeiLookup.handled) {
                if (imeiLookup.success && imeiLookup.unit && imeiLookup.product_unit) {
                    this.addScannedProductUnit(mapUnit(imeiLookup.unit), imeiLookup.product_unit);
                } else {
                    this.scanFeedback = { type: 'error', message: imeiLookup.message || `IMEI ${term} is not available.` };
                    this.searchQuery = '';
                    this.$nextTick(() => this.$refs.searchInput?.focus());
                }
                return;
            }

            // 4. Fall back to general product search.
            const found = await this.fetchUnits(term);
            this.barcodeUnit = found.length > 0 ? found[0] : null;

            if (found.length === 1) {
                this.addRow(found[0]);
            } else if (found.length === 0) {
                this.scanFeedback = { type: 'error', message: `No product or in-stock IMEI found for "${term}".` };
                this.searchQuery = '';
                this.$nextTick(() => this.$refs.searchInput?.focus());
            }
        },

        async lookupImei(imei) {
            try {
                const params = new URLSearchParams({ imei: imei || '' });
                if (this.locationId) {
                    params.set('location_id', this.locationId);
                }
                const url = @js(route('sales-orders.lookup-imei')) + '?' + params.toString();
                const res = await fetch(url, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await res.json();
                if (res.status === 404) {
                    return { handled: false };
                }
                return { handled: true, ...data };
            } catch (error) {
                return { handled: false };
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

        addScannedProductUnit(unit, pu) {
            const stock = parseFloat(unit.stock) || 0;
            if (stock <= 0) {
                this.scanFeedback = { type: 'error', message: `"${unit.display_name}" is out of stock at ${this.branchName}.` };
                this.searchQuery = '';
                this.$nextTick(() => this.$refs.searchInput?.focus());
                return;
            }

            const puId = Number(pu.id);
            const alreadyScanned = this.rows.some(r => (r.selected_units || []).some(s => Number(s.id) === puId));
            if (alreadyScanned) {
                this.scanFeedback = { type: 'error', message: `IMEI ${pu.label} is already scanned in this order.` };
                this.searchQuery = '';
                this.$nextTick(() => this.$refs.searchInput?.focus());
                return;
            }

            let targetRow = this.rows.find(row => Number(row.unit_id) === Number(unit.id));
            if (targetRow) {
                const selected = Array.isArray(targetRow.selected_units) ? targetRow.selected_units : [];
                if (selected.length >= stock || (selected.length >= targetRow.quantity && targetRow.quantity >= stock)) {
                    this.scanFeedback = { type: 'error', message: `Cannot add more: "${targetRow.product_name}" has only ${stock} ${targetRow.unit} available at ${this.branchName}.` };
                    this.searchQuery = '';
                    this.$nextTick(() => this.$refs.searchInput?.focus());
                    return;
                }

                selected.push(pu);
                targetRow.selected_units = selected;
                targetRow.stock = stock;
                targetRow.imeis = Array.isArray(unit.imeis) ? unit.imeis : targetRow.imeis;
                if (selected.length > targetRow.quantity) {
                    targetRow.quantity = selected.length;
                }
            } else {
                targetRow = {
                    unit_id: unit.id,
                    product_name: unit.display_name,
                    unit: unit.unit,
                    specs_text: this.productSpecsText(unit),
                    imeis: Array.isArray(unit.imeis) ? unit.imeis : [],
                    selected_units: [pu],
                    stock: stock,
                    quantity: 1,
                    unit_price: parseFloat(unit.sale_price) || 0,
                    discount: 0
                };
                this.rows.push(targetRow);
            }

            this.scanFeedback = {
                type: 'success',
                message: `Added ${unit.display_name} (IMEI: ${pu.label}) — Qty: ${targetRow.quantity}/${stock}`
            };
            this.barcodeUnit = null;
            this.searchQuery = '';
            this.$nextTick(() => this.$refs.searchInput?.focus());
        },

        removeSelectedUnit(row, rowIndex, puIndex) {
            if (!Array.isArray(row.selected_units)) return;
            row.selected_units.splice(puIndex, 1);
            if (row.quantity > 1) {
                row.quantity--;
            } else if (row.selected_units.length === 0) {
                this.rows.splice(rowIndex, 1);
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
                    selected_units: [],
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

            const nameEl = document.getElementById('customer_picker_input');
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

            const selectedCustomerId = Number(document.getElementById('customer_id')?.value || 0);
            const matchedCustomer = selectedCustomerId > 0
                ? this.customers.find(c => Number(c.id) === selectedCustomerId)
                : this.customers.find(c => String(c.name || '').trim().toLowerCase() === customerName.toLowerCase());
            this.previousCustomerDue = matchedCustomer ? (parseFloat(matchedCustomer.outstanding_due) || 0) : 0;
            this.previousOpenInvoices = matchedCustomer ? (parseInt(matchedCustomer.open_invoices_count, 10) || 0) : 0;
            this.settlePreviousDue = false;
            this.previousDuePayAmount = 0;

            if (!this.isEditOrder) {
                if (!this.paymentMethod || !Object.prototype.hasOwnProperty.call(this.paymentMethods, this.paymentMethod)) {
                    this.paymentMethod = Object.prototype.hasOwnProperty.call(this.paymentMethods, 'cash')
                        ? 'cash'
                        : (Object.keys(this.paymentMethods)[0] || 'cash');
                }
                this.amountReceived = this.isDueMethod ? '0.00' : this.totalPayableNow.toFixed(2);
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

                const roundedAmount = Math.round(amount * 100) / 100;
                if (this.isDueMethod) {
                    if (isNaN(amount) || roundedAmount < this.effectivePreviousDuePaid || roundedAmount > this.totalPayableNow + 0.01) {
                        this.modalError = `Amount received must be between ${this.formatMoney(this.effectivePreviousDuePaid)} and ${this.formatMoney(this.totalPayableNow)}.`;
                        return;
                    }
                } else if (isNaN(amount) || Math.abs(roundedAmount - this.totalPayableNow) > 0.01) {
                    this.modalError = `Amount received must equal ${this.formatMoney(this.totalPayableNow)}.`;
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
