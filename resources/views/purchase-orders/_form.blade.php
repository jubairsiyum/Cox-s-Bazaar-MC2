@php
    $isEdit = $order->exists;
    $dateValue = old('order_date', $isEdit ? $order->order_date->format('Y-m-d\TH:i') : now()->format('Y-m-d\TH:i'));
    $taxRateValue = (float) old('tax_rate', $isEdit ? $order->tax_rate : 0);
@endphp

<div x-data="purchaseOrderForm({
        items: @js($items),
        taxRate: {{ $taxRateValue }}
    })"
    @barcode-scanned.window="handleHardwareScan($event.detail?.code)"
    class="space-y-6">

    {{-- Validation Errors Alert --}}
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

    {{-- Card 1: Order Details --}}
    <div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card">
        <div class="flex items-center gap-3 pb-4 mb-5 border-b border-line">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                <x-icon name="enquiries" class="size-5" />
            </div>
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">Order Details</h2>
                <p class="text-xs text-muted">Assign the supplier, receiving location, and reference number.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div>
                <label for="supplier_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Supplier<span class="text-danger">*</span>
                </label>
                <select id="supplier_id" name="supplier_id" required
                        class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('supplier_id') border-danger @enderror">
                    <option value="">Please Select</option>
                    @foreach($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" @selected(old('supplier_id', $isEdit ? $order->supplier_id : null) == $supplier->id)>
                            {{ $supplier->name }}
                        </option>
                    @endforeach
                </select>
                @error('supplier_id')
                    <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>

            @php
                $isPOAdmin = auth()->user()?->hasRole('Super Admin') ?? false;
                $userAssignedLocId = (int) (auth()->user()?->branch_id ?? auth()->user()?->location_id ?? 0);
                if (!$isPOAdmin && !$userAssignedLocId) {
                    $userAssignedLocId = (int) (\App\Models\Location::where('status', 'active')
                        ->where('type', '!=', \App\Enums\LocationType::Warehouse->value ?? 'warehouse')
                        ->value('id') ?? 1);
                }
            @endphp
            <div>
                <label for="location_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Business Location<span class="text-danger">*</span>
                </label>
                @if (!$isPOAdmin && $userAssignedLocId && !$isEdit)
                    <div class="w-full rounded-xl border border-line bg-soft/50 px-3.5 py-2.5 text-sm text-ink shadow-2xs flex items-center gap-2">
                        <x-icon name="store" class="size-4 text-brand-500" />
                        <span class="font-semibold">{{ $locations->firstWhere('id', $userAssignedLocId)?->name ?? 'Assigned Outlet' }}</span>
                    </div>
                    <input type="hidden" id="location_id" name="location_id" value="{{ $userAssignedLocId }}">
                @else
                    <select id="location_id" name="location_id" required
                            class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('location_id') border-danger @enderror">
                        <option value="">Please Select</option>
                        @foreach($locations as $location)
                            <option value="{{ $location->id }}" @selected(old('location_id', $order->location_id) == $location->id)>
                                {{ $location->name }}
                            </option>
                        @endforeach
                    </select>
                @endif
                @error('location_id')
                    <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="reference_no" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Reference No
                </label>
                <input type="text" id="reference_no" name="reference_no"
                       value="{{ old('reference_no', $isEdit ? $order->reference_no : '') }}"
                       placeholder="Leave blank to auto-generate"
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('reference_no') border-danger @enderror">
                @error('reference_no')
                    <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="order_date" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Purchase Date<span class="text-danger">*</span>
                </label>
                <input type="datetime-local" id="order_date" name="order_date" value="{{ $dateValue }}" required
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('order_date') border-danger @enderror">
                @error('order_date')
                    <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-5 mt-5 pt-5 border-t border-line">
            <div class="lg:col-span-2">
                <label for="document" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Attach Document
                </label>
                <input type="file" id="document" name="document"
                       accept=".pdf,.csv,.zip,.doc,.docx,.jpeg,.jpg,.png"
                       class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-xs sm:text-sm text-ink file:mr-3 file:rounded-lg file:border-0 file:bg-brand-500/10 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-brand-500 hover:file:bg-brand-500/15 shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('document') border-danger @enderror">
                @if($isEdit && $order->document)
                    <div class="mt-2 inline-flex items-center gap-2 rounded-xl bg-soft px-3 py-1.5 text-xs border border-line">
                        <x-svg.paper-clip class="size-3.5 text-brand-500" />
                        <span class="text-muted">Current:</span>
                        <a href="{{ route('purchase-invoices.document', $order) }}" target="_blank"
                           class="font-semibold text-brand-500 hover:underline">View document</a>
                    </div>
                @endif
                <p class="mt-1.5 text-xs text-muted">
                    Max 5MB · Allowed: PDF, CSV, ZIP, DOC, DOCX, JPEG, PNG
                </p>
                @error('document')
                    <p class="mt-1.5 text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>
        </div>
    </div>

    {{-- Card 2: Interactive Line Items Builder --}}
    <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between px-5 sm:px-6 py-4 sm:py-5 border-b border-line bg-surface">
            <div class="flex items-center gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="box" class="size-5" />
                </div>
                <div>
                    <h2 class="text-base sm:text-lg font-bold text-ink">Products Received</h2>
                    <p class="text-xs text-muted">
                        @if($itemsEditable)
                            Type the brand, model and variant of each product received. A product that is not in the catalog yet is created automatically, and its units are added to stock as soon as you save.
                        @else
                            Line items are locked once a receipt is saved. Products are already in stock.
                        @endif
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums"
                      x-text="items.length + (items.length === 1 ? ' line item' : ' line items')"></span>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-soft px-3 py-1 text-xs font-semibold text-ink border border-line tabular-nums"
                      x-text="totalQuantity + (totalQuantity === 1 ? ' unit' : ' units')"></span>
                @if($itemsEditable)
                    <span x-show="totalScannedImeis > 0" x-cloak
                          class="inline-flex items-center gap-1.5 rounded-full bg-success/10 px-3 py-1 text-xs font-semibold text-success ring-1 ring-success/20 tabular-nums"
                          x-text="totalScannedImeis + ' IMEI 1 scanned'"></span>
                    <button type="button" @click="addItem()"
                            class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors cursor-pointer">
                        <x-icon name="box" class="size-3.5" />
                        <span>Add Product</span>
                    </button>
                @endif
            </div>
        </div>

        {{-- Line Items Table --}}
        <div class="max-w-full overflow-x-auto">
            <table class="w-full text-left border-collapse">
                @if(! $itemsEditable)
                    <thead>
                        <tr class="border-b border-line bg-canvas/40 text-xs font-semibold uppercase tracking-wider text-muted">
                            <th class="py-3.5 px-5 w-12">#</th>
                            <th class="py-3.5 px-5">Product</th>
                            <th class="py-3.5 px-5 w-36">Quantity</th>
                            <th class="py-3.5 px-5 w-44">Unit Price (৳)</th>
                            <th class="py-3.5 px-5 text-right w-40">Subtotal</th>
                        </tr>
                    </thead>
                @endif
                <tbody class="divide-y divide-line bg-surface">
                    @if($itemsEditable)
                        <template x-for="(item, index) in items" :key="index">
                            <tr class="hover:bg-soft/20 transition-colors">
                                <td colspan="9" class="p-3 sm:p-4">
                                    <div class="rounded-2xl border border-line bg-canvas/25 p-3 sm:p-3.5 space-y-2.5">
                                        {{-- Top Row: Compact Product Fields --}}
                                        <div class="grid grid-cols-2 sm:grid-cols-6 lg:grid-cols-12 gap-2 items-end">
                                            <div class="col-span-2 sm:col-span-3 lg:col-span-2">
                                                <label class="block text-[10px] font-semibold uppercase tracking-wider text-muted mb-1">
                                                    <span class="mr-1 text-brand-500 font-bold" x-text="'#' + (index + 1)"></span>Brand<span class="text-danger">*</span>
                                                </label>
                                                <input type="text" list="purchase-brand-options" autocomplete="off" maxlength="100"
                                                       placeholder="e.g. Samsung"
                                                       :name="`items[${index}][brand_name]`"
                                                       x-model="item.brand_name"
                                                       @focus="activeImeiRow = index"
                                                       class="w-full rounded-xl border border-line bg-surface px-2.5 py-1.5 text-xs sm:text-sm font-semibold text-ink placeholder:font-normal placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                                <input type="hidden" :name="`items[${index}][unit_id]`" :value="item.unit_id || ''">
                                            </div>

                                            <div class="col-span-2 sm:col-span-3 lg:col-span-2">
                                                <label class="block text-[10px] font-semibold uppercase tracking-wider text-muted mb-1">
                                                    Model<span class="text-danger">*</span>
                                                </label>
                                                <input type="text" maxlength="100" placeholder="e.g. Galaxy S24"
                                                       :name="`items[${index}][model]`"
                                                       x-model="item.model"
                                                       @focus="activeImeiRow = index"
                                                       class="w-full rounded-xl border border-line bg-surface px-2.5 py-1.5 text-xs sm:text-sm font-semibold text-ink placeholder:font-normal placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                            </div>

                                            <div class="col-span-1 sm:col-span-2 lg:col-span-2">
                                                <label class="block text-[10px] font-semibold uppercase tracking-wider text-muted mb-1">Storage</label>
                                                <input type="text" maxlength="100" placeholder="e.g. 256GB"
                                                       :name="`items[${index}][storage]`"
                                                       x-model="item.storage"
                                                       @focus="activeImeiRow = index"
                                                       class="w-full rounded-xl border border-line bg-surface px-2.5 py-1.5 text-xs sm:text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                            </div>

                                            <div class="col-span-1 sm:col-span-2 lg:col-span-2">
                                                <label class="block text-[10px] font-semibold uppercase tracking-wider text-muted mb-1">Color</label>
                                                <input type="text" maxlength="100" placeholder="e.g. Black"
                                                       :name="`items[${index}][color]`"
                                                       x-model="item.color"
                                                       @focus="activeImeiRow = index"
                                                       class="w-full rounded-xl border border-line bg-surface px-2.5 py-1.5 text-xs sm:text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                            </div>

                                            <div class="col-span-1 sm:col-span-1 lg:col-span-1">
                                                <label class="block text-[10px] font-semibold uppercase tracking-wider text-muted mb-1">Qty</label>
                                                <input type="number" :min="Math.max(1, (item.imeis || []).length)" step="1"
                                                       :name="`items[${index}][quantity]`"
                                                       x-model.number="item.quantity"
                                                       @focus="activeImeiRow = index"
                                                       class="w-full rounded-xl border border-line bg-surface px-2.5 py-1.5 text-xs sm:text-sm font-semibold text-ink tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                            </div>

                                            <div class="col-span-1 sm:col-span-2 lg:col-span-2">
                                                <label class="block text-[10px] font-semibold uppercase tracking-wider text-muted mb-1">Unit Price (৳)</label>
                                                <div class="relative flex items-center">
                                                    <span class="absolute left-2.5 text-xs font-bold text-muted pointer-events-none">৳</span>
                                                    <input type="number" min="0" step="0.01"
                                                           :name="`items[${index}][unit_price]`"
                                                           x-model.number="item.unit_price"
                                                           @focus="activeImeiRow = index"
                                                           class="w-full rounded-xl border border-line bg-surface pl-6 pr-2.5 py-1.5 text-xs sm:text-sm font-semibold text-ink tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                                </div>
                                            </div>

                                            <div class="col-span-2 sm:col-span-3 lg:col-span-1 flex items-center justify-between lg:justify-end gap-1.5 pb-0.5">
                                                <span class="text-xs sm:text-sm font-bold text-ink tabular-nums whitespace-nowrap"
                                                      x-text="formatMoney((parseFloat(item.quantity) || 0) * (parseFloat(item.unit_price) || 0))"></span>
                                                <button type="button" @click="removeItem(index)"
                                                        class="inline-flex size-7 shrink-0 items-center justify-center rounded-lg border border-line bg-surface text-danger hover:bg-danger/10 hover:border-danger/30 transition-colors cursor-pointer"
                                                        title="Remove line item">
                                                    <x-svg.trash-bin class="size-3.5" />
                                                </button>
                                            </div>
                                        </div>

                                        {{-- Attached Compact IMEI 1 Scanner Bar (Single + Multi-Quantity Bulk Paste) --}}
                                        <div class="pt-2.5 border-t border-line/70 space-y-2">
                                            <div class="flex flex-col md:flex-row md:items-center gap-2">
                                                <div class="flex items-center gap-2 shrink-0">
                                                    <span class="inline-flex size-5 items-center justify-center rounded-md bg-brand-500/15 text-brand-500">
                                                        <svg class="size-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                            <path d="M3 7V5a2 2 0 0 1 2-2h2" />
                                                            <path d="M17 3h2a2 2 0 0 1 2 2v2" />
                                                            <path d="M21 17v2a2 2 0 0 1-2 2h-2" />
                                                            <path d="M7 21H5a2 2 0 0 1-2-2v-2" />
                                                            <path d="M7 8v8" />
                                                            <path d="M11 8v8" />
                                                            <path d="M15 8v8" />
                                                            <path d="M17 8v8" />
                                                        </svg>
                                                    </span>
                                                    <label :for="`po_imei_scanner_${index}`" class="text-[11px] font-bold uppercase tracking-wider text-ink whitespace-nowrap">
                                                        IMEI 1 Scanner
                                                    </label>
                                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold tabular-nums whitespace-nowrap"
                                                          :class="(item.imeis || []).length >= (parseInt(item.quantity, 10) || 1)
                                                              ? 'bg-success/15 text-success'
                                                              : ((item.imeis || []).length > 0 ? 'bg-brand-500/15 text-brand-500' : 'bg-soft text-muted')"
                                                          x-text="(item.imeis || []).length >= (parseInt(item.quantity, 10) || 1)
                                                              ? ('✓ ' + (item.imeis || []).length + ' / ' + (parseInt(item.quantity, 10) || 1) + ' IMEI 1')
                                                              : ((item.imeis || []).length + ' / ' + (parseInt(item.quantity, 10) || 1) + ' IMEI 1')"></span>
                                                </div>

                                                <div class="flex flex-1 items-center gap-1.5 min-w-0">
                                                    <div class="relative flex-1 min-w-0">
                                                        <input :id="`po_imei_scanner_${index}`"
                                                               type="text"
                                                               inputmode="numeric"
                                                               autocomplete="off"
                                                               x-model="item.imei_input"
                                                               @focus="activeImeiRow = index"
                                                               @keydown.enter.prevent="addImei(index)"
                                                               @paste.prevent="handlePasteImeis(index, $event)"
                                                               placeholder="Scan or paste IMEI 1 (Enter to add, auto-counts Qty)..."
                                                               class="w-full rounded-xl border border-line bg-surface px-3 py-1.5 pr-7 text-xs font-mono text-ink placeholder:font-sans placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                                        <button type="button"
                                                                x-show="(item.imei_input || '').trim() !== ''"
                                                                x-cloak
                                                                @click="item.imei_input = ''; item.imei_feedback = null"
                                                                aria-label="Clear IMEI 1 input"
                                                                class="absolute right-1.5 top-1/2 -translate-y-1/2 rounded p-0.5 text-muted hover:bg-soft hover:text-ink transition-colors cursor-pointer">
                                                            <x-svg.x class="size-3" />
                                                        </button>
                                                    </div>

                                                    <button type="button"
                                                            @click="addImei(index)"
                                                            :disabled="(item.imei_input || '').trim() === ''"
                                                            class="btn-scale inline-flex items-center justify-center rounded-xl bg-brand-500 hover:bg-brand-600 disabled:opacity-50 disabled:cursor-not-allowed px-3 py-1.5 text-xs font-semibold text-on-brand shadow-2xs transition-colors cursor-pointer shrink-0">
                                                        Add IMEI 1
                                                    </button>

                                                    <button type="button"
                                                            @click="item.show_bulk = !item.show_bulk"
                                                            class="inline-flex items-center rounded-xl border border-line bg-surface px-2.5 py-1.5 text-[11px] font-semibold text-muted hover:text-brand-500 hover:border-brand-500/40 transition-colors cursor-pointer shrink-0"
                                                            :class="item.show_bulk ? 'border-brand-500/40 text-brand-500 bg-brand-500/5' : ''"
                                                            x-text="item.show_bulk ? 'Close Bulk' : 'Bulk Paste'"></button>

                                                    <button type="button"
                                                            x-show="(item.imeis || []).length > 0"
                                                            x-cloak
                                                            @click="clearItemImeis(index)"
                                                            class="text-[11px] font-semibold text-danger hover:underline cursor-pointer shrink-0 px-1">
                                                        Clear
                                                    </button>
                                                </div>
                                            </div>

                                            {{-- Optional Multi-Line Bulk Paste Box for High-Quantity Models --}}
                                            <div x-show="item.show_bulk" x-cloak class="flex flex-col sm:flex-row gap-2 pt-1">
                                                <textarea rows="2"
                                                          x-model="item.bulk_input"
                                                          @focus="activeImeiRow = index"
                                                          placeholder="Paste multiple IMEI 1 numbers separated by new lines, commas, or spaces..."
                                                          class="flex-1 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-mono text-ink placeholder:font-sans placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20"></textarea>
                                                <button type="button"
                                                        @click="addBulkImeis(index)"
                                                        :disabled="(item.bulk_input || '').trim() === ''"
                                                        class="btn-scale self-end sm:self-stretch inline-flex items-center justify-center rounded-xl bg-ink hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed px-3.5 py-1.5 text-xs font-semibold text-surface transition-opacity cursor-pointer shrink-0">
                                                    Add All
                                                </button>
                                            </div>

                                            <template x-if="item.imei_feedback">
                                                <p class="text-[11px] font-medium"
                                                   :class="{
                                                       'text-success': item.imei_feedback.type === 'success',
                                                       'text-warning': item.imei_feedback.type === 'warning',
                                                       'text-danger': item.imei_feedback.type === 'error'
                                                   }"
                                                   x-text="item.imei_feedback.message"></p>
                                            </template>

                                            {{-- Compact Scrollable Scanned IMEI 1 Chip Tray --}}
                                            <div x-show="(item.imeis || []).length > 0" x-cloak
                                                 class="max-h-24 overflow-y-auto flex flex-wrap gap-1.5 pt-0.5 custom-scrollbar">
                                                <template x-for="(imei, imeiIdx) in (item.imeis || [])" :key="imei">
                                                    <span class="inline-flex items-center gap-1 rounded-lg border border-brand-500/25 bg-surface px-2 py-0.5 text-[11px] font-mono font-semibold text-ink shadow-2xs">
                                                        <input type="hidden" :name="`items[${index}][imeis][]`" :value="imei">
                                                        <span class="text-[10px] font-sans font-bold text-brand-500 tabular-nums" x-text="'#' + (imeiIdx + 1)"></span>
                                                        <span x-text="imei"></span>
                                                        <button type="button"
                                                                @click="removeImei(index, imeiIdx)"
                                                                aria-label="Remove IMEI 1"
                                                                class="rounded p-0.5 text-muted hover:bg-danger/15 hover:text-danger transition-colors cursor-pointer">
                                                            <x-svg.x class="size-2.5" />
                                                        </button>
                                                    </span>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    @else
                        <template x-for="(item, index) in items" :key="index">
                            <tr class="hover:bg-soft/40 transition-colors">
                                <td class="py-3.5 px-5 text-xs font-semibold text-muted tabular-nums" x-text="index + 1"></td>
                                <td class="py-3.5 px-5">
                                    <div class="text-sm font-semibold text-ink" x-text="productLabel(item)"></div>
                                    <div class="mt-0.5 text-[11px] font-medium text-muted" x-show="variantLabel(item)" x-text="variantLabel(item)"></div>
                                </td>
                                <td class="py-3.5 px-5 text-sm font-semibold text-ink tabular-nums" x-text="item.quantity"></td>
                                <td class="py-3.5 px-5 text-sm font-medium text-ink tabular-nums" x-text="formatMoney(item.unit_price)"></td>
                                <td class="py-3.5 px-5 text-right text-sm font-bold text-ink tabular-nums whitespace-nowrap"
                                    x-text="formatMoney((parseFloat(item.quantity) || 0) * (parseFloat(item.unit_price) || 0))"></td>
                            </tr>
                        </template>
                    @endif
                </tbody>
            </table>
        </div>

        @if($itemsEditable)
            <datalist id="purchase-brand-options">
                @foreach($brands ?? [] as $brand)
                    <option value="{{ $brand->name }}"></option>
                @endforeach
            </datalist>
        @endif

        {{-- Empty State --}}
        <div x-show="items.length === 0" x-cloak class="py-12 px-6 text-center bg-canvas/20">
            <div class="max-w-sm mx-auto flex flex-col items-center">
                <div class="flex size-14 items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-line mb-3.5">
                    <x-icon name="cart" class="size-7" />
                </div>
                <p class="text-sm font-bold text-ink">No products added yet</p>
                <p class="text-xs text-muted mt-1 leading-relaxed">
                    @if($itemsEditable)
                        Use "Add Product" above to add each product you received, with its brand, model and variant.
                    @else
                        No products on this purchase receipt.
                    @endif
                </p>
            </div>
        </div>

        {{-- Line Item Validation Errors --}}
        @if($errors->has('items') || $errors->has('items.*'))
            <div class="px-5 sm:px-6 py-3 border-t border-danger/20 bg-danger/5 space-y-1">
                @error('items')
                    <p class="text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
                @foreach ($errors->get('items.*') as $messages)
                    @foreach ($messages as $message)
                        <p class="text-xs font-medium text-danger">{{ $message }}</p>
                    @endforeach
                @endforeach
            </div>
        @endif
    </div>

    {{-- Card 3: Financial Summary & Payment --}}
    <div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card">
        <div class="flex items-center gap-3 pb-4 mb-5 border-b border-line">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                <x-icon name="wallet" class="size-5" />
            </div>
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">Tax &amp; Totals</h2>
                <p class="text-xs text-muted">Configure applicable purchase tax. This receipt is invoiced and paid from the Supplier Due section.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            {{-- Left: Tax Input --}}
            <div class="lg:col-span-7 space-y-5">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <div>
                        <label for="tax_rate" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                            Purchase Tax
                        </label>
                        <select id="tax_rate" name="tax_rate" x-model.number="taxRate"
                                class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                            <option value="0">None (0%)</option>
                            <option value="5">5%</option>
                            <option value="7.5">7.5%</option>
                            <option value="10">10%</option>
                            <option value="15">15%</option>
                        </select>
                        <p class="mt-1.5 text-xs text-muted">Applied automatically on the receipt subtotal.</p>
                    </div>
                </div>
            </div>

            {{-- Right: Live Grand Total Highlight Panel --}}
            <div class="lg:col-span-5 rounded-2xl border border-brand-500/20 bg-soft/60 p-5 space-y-3">
                <div class="flex items-center justify-between text-xs font-semibold uppercase tracking-wider text-muted">
                    <span>Receipt Summary</span>
                </div>

                <div class="space-y-2 pt-1 text-sm">
                    <div class="flex items-center justify-between text-muted">
                        <span>Subtotal</span>
                        <span class="font-semibold text-ink tabular-nums" x-text="formatMoney(itemsTotal)"></span>
                    </div>
                    <div class="flex items-center justify-between text-muted">
                        <span>Purchase Tax (<span x-text="taxRate"></span>%)</span>
                        <span class="font-semibold text-ink tabular-nums" x-text="formatMoney(taxAmount)"></span>
                    </div>
                </div>

                <div class="pt-3 border-t border-line flex items-baseline justify-between gap-2">
                    <span class="text-sm font-bold text-ink">Grand Total</span>
                    <span class="text-2xl font-extrabold tracking-tight text-brand-500 tabular-nums" x-text="formatMoney(grandTotal)"></span>
                </div>
            </div>
        </div>

        {{-- Action Footer --}}
        <div class="mt-6 pt-5 border-t border-line flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <p class="text-xs text-muted">
                @if($isEdit)
                    Saving updates the purchase receipt header only. Products and payments are not changed here.
                @else
                    Products are received and added to stock as pending IMEI units as soon as you save. Invoices and payments for this receipt are handled from the Supplier Due section.
                @endif
            </p>
            <div class="flex items-center justify-end gap-2.5">
                <a href="{{ route('purchase-invoices.index') }}"
                   class="btn-scale inline-flex items-center justify-center rounded-2xl border border-line bg-surface px-5 py-2.5 text-xs sm:text-sm font-semibold text-ink hover:bg-soft transition-colors">
                    Cancel
                </a>
                <button type="submit"
                        class="btn-scale inline-flex items-center justify-center gap-2 rounded-2xl bg-brand-500 hover:bg-brand-600 px-6 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm transition-colors cursor-pointer">
                    <x-icon name="check" class="size-4" />
                    <span>{{ $isEdit ? 'Save Changes' : 'Save Receipt' }}</span>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function purchaseOrderForm(state) {
    const normalizeItems = (rows) => (Array.isArray(rows) ? rows : []).map((row) => ({
        ...row,
        imeis: Array.isArray(row.imeis) ? [...row.imeis] : [],
        imei_input: '',
        bulk_input: '',
        show_bulk: false,
        imei_feedback: null,
    }));

    return {
        items: normalizeItems(state.items),
        taxRate: parseFloat(state.taxRate) || 0,
        activeImeiRow: 0,

        formatMoney(value) {
            if (typeof window.formatBDT === 'function') {
                return window.formatBDT(value);
            }
            return '৳' + (parseFloat(value) || 0).toFixed(2);
        },

        normalizeImei(value) {
            return String(value || '').replace(/[\s\-]+/g, '').trim();
        },

        addItem() {
            this.items.push({
                unit_id: null,
                brand_name: '',
                model: '',
                storage: '',
                color: '',
                quantity: 1,
                unit_price: 0,
                imeis: [],
                imei_input: '',
                bulk_input: '',
                show_bulk: false,
                imei_feedback: null,
            });
            this.activeImeiRow = this.items.length - 1;
        },

        ingestImeiList(index, rawText) {
            const item = this.items[index];
            if (!item) return { added: 0, duplicates: 0, invalid: 0, lastCode: '' };

            const tokens = String(rawText || '')
                .split(/[\r\n,;\t\s]+/)
                .map((token) => this.normalizeImei(token))
                .filter(Boolean);

            if (!Array.isArray(item.imeis)) {
                item.imeis = [];
            }

            let added = 0;
            let duplicates = 0;
            let invalid = 0;
            let lastCode = '';

            for (const code of tokens) {
                if (code.length < 8 || code.length > 30) {
                    invalid++;
                    continue;
                }

                const isDuplicate = this.items.some((row) => (row.imeis || []).includes(code));
                if (isDuplicate) {
                    duplicates++;
                    continue;
                }

                item.imeis.push(code);
                added++;
                lastCode = code;
            }

            const currentQty = parseInt(item.quantity, 10) || 1;
            if (item.imeis.length > currentQty) {
                item.quantity = item.imeis.length;
            }

            return { added, duplicates, invalid, lastCode };
        },

        addImei(index, overrideCode = null) {
            const item = this.items[index];
            if (!item) return;

            const raw = overrideCode !== null ? overrideCode : item.imei_input;
            if (!String(raw || '').trim()) {
                return;
            }

            const result = this.ingestImeiList(index, raw);
            item.imei_input = '';

            if (result.added > 1) {
                const extras = [];
                if (result.duplicates > 0) extras.push(`${result.duplicates} duplicate skipped`);
                if (result.invalid > 0) extras.push(`${result.invalid} invalid skipped`);
                item.imei_feedback = {
                    type: 'success',
                    message: `Added ${result.added} IMEI 1 codes` + (extras.length ? ` (${extras.join(', ')})` : '') + '.'
                };
            } else if (result.added === 1) {
                item.imei_feedback = { type: 'success', message: `Added IMEI 1: ${result.lastCode}` };
                window.Alpine?.store('toast')?.show(`Added IMEI 1: ${result.lastCode}`, 'success', 1800);
            } else if (result.duplicates > 0) {
                item.imei_feedback = { type: 'warning', message: 'Duplicate IMEI 1 skipped — already scanned in this order.' };
            } else if (result.invalid > 0) {
                item.imei_feedback = { type: 'error', message: 'IMEI 1 must be between 8 and 30 characters.' };
            }

            this.$nextTick(() => document.getElementById(`po_imei_scanner_${index}`)?.focus());
        },

        handlePasteImeis(index, event) {
            const text = (event.clipboardData || window.clipboardData)?.getData('text') || '';
            if (!text.trim()) return;

            if (/[\r\n,;\t\s]/.test(text.trim())) {
                this.addImei(index, text);
            } else {
                const item = this.items[index];
                if (item) {
                    item.imei_input = this.normalizeImei(text);
                }
            }
        },

        addBulkImeis(index) {
            const item = this.items[index];
            if (!item || !(item.bulk_input || '').trim()) return;

            const result = this.ingestImeiList(index, item.bulk_input);
            item.bulk_input = '';

            if (result.added > 0) {
                const extras = [];
                if (result.duplicates > 0) extras.push(`${result.duplicates} duplicate skipped`);
                if (result.invalid > 0) extras.push(`${result.invalid} invalid skipped`);
                item.imei_feedback = {
                    type: 'success',
                    message: `Added ${result.added} IMEI 1 ${result.added === 1 ? 'code' : 'codes'}` + (extras.length ? ` (${extras.join(', ')})` : '') + '.'
                };
                item.show_bulk = false;
            } else if (result.duplicates > 0) {
                item.imei_feedback = { type: 'warning', message: 'All pasted IMEI 1 codes are already scanned in this order.' };
            } else {
                item.imei_feedback = { type: 'error', message: 'No valid IMEI 1 codes found (8–30 characters each).' };
            }
        },

        handleHardwareScan(code) {
            const normalized = this.normalizeImei(code);
            if (!normalized || this.items.length === 0) {
                return;
            }

            const targetIndex = (this.activeImeiRow >= 0 && this.activeImeiRow < this.items.length)
                ? this.activeImeiRow
                : this.items.length - 1;

            this.addImei(targetIndex, normalized);
        },

        removeImei(rowIndex, imeiIndex) {
            const item = this.items[rowIndex];
            if (!item || !Array.isArray(item.imeis)) return;
            item.imeis.splice(imeiIndex, 1);
            item.imei_feedback = null;
        },

        clearItemImeis(rowIndex) {
            const item = this.items[rowIndex];
            if (!item) return;
            item.imeis = [];
            item.imei_feedback = null;
        },

        productLabel(item) {
            return [item.brand_name, item.model].filter(Boolean).join(' ');
        },

        variantLabel(item) {
            return [item.storage, item.color].filter(Boolean).join(' / ');
        },

        removeItem(index) {
            this.items.splice(index, 1);
            if (this.activeImeiRow >= this.items.length) {
                this.activeImeiRow = Math.max(0, this.items.length - 1);
            }
        },

        get totalQuantity() {
            return this.items.reduce((sum, item) => sum + (parseInt(item.quantity, 10) || 0), 0);
        },

        get totalScannedImeis() {
            return this.items.reduce((sum, item) => sum + ((item.imeis || []).length), 0);
        },

        get itemsTotal() {
            return this.items.reduce((sum, item) => {
                return sum + (parseFloat(item.quantity) || 0) * (parseFloat(item.unit_price) || 0);
            }, 0);
        },

        get taxAmount() {
            return this.itemsTotal * (parseFloat(this.taxRate) || 0) / 100;
        },

        get grandTotal() {
            return this.itemsTotal + this.taxAmount;
        }
    };
}
</script>
