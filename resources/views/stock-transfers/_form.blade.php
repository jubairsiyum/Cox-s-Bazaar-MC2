@php
    $isEdit = $stockTransfer->exists;
    $dateValue = old('transfer_date', $isEdit ? $stockTransfer->transfer_date->format('Y-m-d\TH:i') : now()->format('Y-m-d\TH:i'));
    $statusValue = old('status', $stockTransfer->status?->value ?? '');
@endphp

<div x-data="transferForm({
        items: @js($items),
        shipping: {{ (float) old('shipping_charges', $isEdit ? $stockTransfer->shipping_charges : 0) }},
        editable: {{ $itemsEditable ? 'true' : 'false' }},
        transferId: {{ $isEdit ? (int) $stockTransfer->id : 'null' }}
    })" x-init="sourceChanged()" class="space-y-6">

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

    {{-- Card 1: Transfer Route & Metadata --}}
    <div class="rounded-3xl border border-line bg-surface p-6 shadow-card space-y-6">
        <div class="flex items-center gap-3 pb-4 border-b border-line">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                <x-icon name="truck" class="size-5" />
            </div>
            <div>
                <h2 class="text-base font-bold text-ink">Transfer Route & Details</h2>
                <p class="text-xs text-muted mt-0.5">Stock leaves the origin when dispatched (In Transit) and arrives once approved by the receiving location.</p>
            </div>
        </div>

        {{-- Visual From -> To Location Selector --}}
        <div class="grid grid-cols-1 md:grid-cols-11 gap-4 items-center rounded-2xl border border-line bg-canvas/40 p-4 sm:p-5">
            <div class="md:col-span-5">
                <label for="from_location_id" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Location (From) <span class="text-danger">*</span>
                </label>
                <select id="from_location_id" name="from_location_id" required
                        @change="sourceChanged()"
                        class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm font-medium text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('from_location_id') border-danger @enderror">
                    <option value="">Please Select</option>
                    @foreach($locations as $location)
                        <option value="{{ $location->id }}" @selected(old('from_location_id', $stockTransfer->from_location_id) == $location->id)>{{ $location->name }}</option>
                    @endforeach
                </select>
                @error('from_location_id')
                    <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div class="md:col-span-1 flex items-center justify-center pt-2 md:pt-5">
                <div class="flex size-9 items-center justify-center rounded-full bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20 rotate-90 md:rotate-0">
                    <x-svg.arrow-right class="size-4" />
                </div>
            </div>

            <div class="md:col-span-5">
                <label for="to_recipient" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Location (To) <span class="text-danger">*</span>
                </label>
                <select id="to_recipient" name="to_recipient" required
                        class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm font-medium text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('to_recipient') border-danger @enderror">
                    <option value="">Please Select</option>
                    <optgroup label="SR / DSR">
                        @foreach($representatives as $representative)
                            <option value="dsr:{{ $representative->id }}" @selected(old('to_recipient', $stockTransfer->to_dsr_profile_id ? 'dsr:'.$stockTransfer->to_dsr_profile_id : '') === 'dsr:'.$representative->id)>
                                {{ strtoupper($representative->representative_type) }} · {{ $representative->dsr_no }} · {{ $representative->user?->name }}
                            </option>
                        @endforeach
                    </optgroup>
                    <optgroup label="Branches / Brand Shops">
                    @foreach($destinationLocations as $location)
                        <option value="location:{{ $location->id }}" @selected(old('to_recipient', $stockTransfer->to_location_id ? 'location:'.$stockTransfer->to_location_id : '') === 'location:'.$location->id)>{{ $location->name }}</option>
                    @endforeach
                    </optgroup>
                </select>
                @error('to_recipient')
                    <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>
        </div>

        {{-- Date, Reference, Status --}}
        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
            <div>
                <label for="transfer_date" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Date <span class="text-danger">*</span>
                </label>
                <input type="datetime-local" id="transfer_date" name="transfer_date" value="{{ $dateValue }}" required
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('transfer_date') border-danger @enderror">
                @error('transfer_date')
                    <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="reference_no" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Reference No
                </label>
                <input type="text" id="reference_no" name="reference_no" value="{{ old('reference_no', $isEdit ? $stockTransfer->reference_no : '') }}"
                       placeholder="Leave blank to auto-generate"
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('reference_no') border-danger @enderror">
                @error('reference_no')
                    <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="status" class="flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    <span>Status <span class="text-danger">*</span></span>
                    <span title="Stock leaves the source location when the transfer is dispatched (In Transit) and arrives at the destination once Received."
                          class="inline-flex items-center justify-center size-4 rounded-full bg-brand-500/15 text-brand-500 text-[10px] font-bold cursor-help">i</span>
                </label>
                <select id="status" name="status" required
                        class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all cursor-pointer @error('status') border-danger @enderror">
                    <option value="">Please Select</option>
                    @foreach($statuses as $value => $label)
                        <option value="{{ $value }}" @selected($statusValue === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('status')
                    <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                @enderror
                @if($isEdit || $statusValue === \App\Enums\StockTransferStatus::InTransit->value)
                    <p class="mt-1.5 text-[11px] leading-relaxed text-muted">
                        In Transit means the source has already dispatched the stock. The receiving branch or SR/DSR must confirm the actual quantity before it becomes destination stock.
                    </p>
                @else
                    <p class="mt-1.5 text-[11px] leading-relaxed text-muted">
                        Choose Draft to review first. In Transit is applied when the source dispatches the transfer.
                    </p>
                @endif
            </div>
        </div>
    </div>

    {{-- Card 2: Products & Line Items --}}
    <div class="rounded-3xl border border-line bg-surface p-6 shadow-card">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 mb-5 border-b border-line">
            <div class="flex items-center gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="box" class="size-5" />
                </div>
                <div>
                    <h2 class="text-base font-bold text-ink">Products & Line Items</h2>
                    <p class="text-xs text-muted mt-0.5">
                        @if($itemsEditable)
                            Search a model or type an IMEI, then pick the exact units to include in this transfer.
                        @else
                            Line items are frozen once stock has been dispatched from the source location.
                        @endif
                    </p>
                </div>
            </div>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-soft px-3 py-1 text-xs font-semibold text-ink border border-line tabular-nums self-start sm:self-auto">
                <span x-text="items.length"></span>
                <span x-text="items.length === 1 ? 'line item' : 'line items'"></span>
            </span>
        </div>

        @if($itemsEditable)
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 max-w-5xl mx-auto mb-5">
                {{-- Model / IMEI search: grouped in-stock units of the source location --}}
                <div class="lg:col-span-7">
                    <label for="unit-search" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Search product (e.g. iPhone 13) or type IMEI
                    </label>
                    <div class="relative flex items-center">
                        <span class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-muted">
                            <x-icon name="search" class="size-4" />
                        </span>
                        <input type="text" id="unit-search"
                               x-model="unitSearch"
                               @input.debounce.300ms="searchUnits()"
                               @keydown.enter.prevent="searchUnits()"
                               @keydown.escape="clearUnitSearch()"
                               autocomplete="off"
                               placeholder="Search a model or an IMEI..."
                               class="w-full rounded-2xl border border-line bg-canvas/50 pl-11 pr-10 py-3 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:bg-surface focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                        <span x-show="unitSearching" x-cloak class="absolute inset-y-0 right-0 pr-3.5 flex items-center">
                            <span class="size-4 rounded-full border-2 border-brand-500 border-t-transparent animate-spin"></span>
                        </span>
                    </div>
                    <p x-show="unitSearchError" x-cloak x-text="unitSearchError" class="mt-1.5 text-xs font-medium text-danger"></p>
                    <p x-show="pickError" x-cloak x-text="pickError" class="mt-1.5 text-xs font-medium text-danger"></p>

                    <div x-show="unitSearching || unitGroups.length > 0 || unitSearch.length > 0" x-cloak class="mt-3 rounded-2xl border border-line bg-surface shadow-card max-h-96 overflow-auto p-2 space-y-2">
                        <div x-show="unitSearching" x-cloak class="flex items-center justify-center gap-2 px-3 py-6 text-xs font-medium text-muted">
                            <span class="size-4 rounded-full border-2 border-brand-500 border-t-transparent animate-spin"></span>
                            Loading available products...
                        </div>

                        <div x-show="!unitSearching && unitGroups.length === 0" x-cloak class="px-3 py-6 text-center text-xs text-muted">
                            No available products match your search.
                        </div>

                        <template x-for="group in unitGroups" :key="group.product_id">
                            <div class="rounded-xl border border-line overflow-hidden">
                                <div class="flex flex-wrap items-center justify-between gap-2 bg-canvas/40 px-3.5 py-2.5">
                                    <button type="button" @click="toggleGroup(group.product_id)"
                                            class="min-w-0 flex-1 text-left cursor-pointer">
                                        <span class="block text-sm font-semibold text-ink truncate" x-text="groupTitle(group)"></span>
                                        <span x-show="group.has_imei" x-cloak class="block text-[11px] text-muted tabular-nums"
                                              x-text="`${group.available_count} in stock here · ${isGroupOpen(group.product_id) ? 'Hide IMEIs' : 'Show IMEIs'}`"></span>
                                        <span x-show="!group.has_imei" x-cloak class="block text-[11px] text-muted tabular-nums"
                                              x-text="group.available_count + ' ' + (group.unit || 'Pcs') + ' available here'"></span>
                                    </button>
                                    <button type="button" @click="group.has_imei ? selectAllInGroup(group) : addQuantityGroup(group)"
                                            class="shrink-0 rounded-lg border border-line bg-surface px-2.5 py-1 text-xs font-semibold text-brand-500 hover:bg-soft transition-colors cursor-pointer">
                                        <span x-text="group.has_imei ? 'Select all IMEIs' : 'Add product'"></span>
                                    </button>
                                </div>

                                <div x-show="group.has_imei && isGroupOpen(group.product_id)" x-cloak class="divide-y divide-line">
                                    <template x-for="unit in group.units" :key="unit.id">
                                        <label class="flex items-center gap-3 px-3.5 py-2 cursor-pointer hover:bg-soft/50 transition-colors"
                                               :class="isInTransfer(unit.id) ? 'opacity-60' : ''">
                                            <input type="checkbox" class="size-4 rounded border-line text-brand-500 focus:ring-brand-500/20"
                                                   :disabled="isInTransfer(unit.id)"
                                                   :checked="isInTransfer(unit.id) || isPending(unit.id)"
                                                   @change="togglePending(group, unit, $event.target.checked)">
                                            <span class="min-w-0 flex-1 text-xs tabular-nums text-ink">
                                                <span class="block font-semibold" x-text="'IMEI 1: ' + (unit.imei_1 || '—')"></span>
                                                <span class="block text-muted" x-text="'IMEI 2: ' + (unit.imei_2 || '—')"></span>
                                            </span>
                                            <span class="shrink-0 text-[11px] text-muted" x-text="unit.location_name"></span>
                                            <span x-show="isInTransfer(unit.id)" x-cloak class="shrink-0 text-[11px] font-bold text-success">Added</span>
                                        </label>
                                    </template>
                                </div>
                            </div>
                        </template>

                        <div class="flex items-center justify-between gap-3 px-1.5 pt-1">
                            <span class="text-xs text-muted tabular-nums" x-text="`${pending.length} selected`"></span>
                            <button type="button" @click="addPending()" :disabled="pending.length === 0"
                                    class="inline-flex items-center gap-1.5 rounded-xl bg-brand-500 hover:bg-brand-600 px-3.5 py-2 text-xs font-semibold text-on-brand shadow-sm transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                                Add selected
                            </button>
                        </div>
                    </div>
                </div>

                {{-- Exact IMEI entry: type it, or scan with a barcode reader (it sends Enter) --}}
                <div class="lg:col-span-5">
                    <label for="imei-input" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Enter IMEI
                    </label>
                    <div class="relative flex items-center">
                        <span class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none text-muted">
                            <x-icon name="search" class="size-4" />
                        </span>
                        <input type="text" id="imei-input"
                               x-model="imeiInput"
                               @input="imeiError = ''"
                               @keydown.enter.prevent="lookupImei()"
                               inputmode="numeric"
                               autocomplete="off"
                               placeholder="Type or scan an IMEI, then press Enter"
                               class="w-full rounded-2xl border border-line bg-canvas/50 pl-11 pr-10 py-3 text-sm font-semibold text-ink tabular-nums placeholder:text-muted placeholder:font-normal shadow-2xs focus:border-brand-500 focus:bg-surface focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                        <span x-show="imeiLooking" x-cloak class="absolute inset-y-0 right-0 pr-3.5 flex items-center">
                            <span class="size-4 rounded-full border-2 border-brand-500 border-t-transparent animate-spin"></span>
                        </span>
                    </div>
                    <p x-show="imeiError" x-cloak x-text="imeiError" class="mt-1.5 text-xs font-medium text-danger"></p>
                    <p class="mt-1.5 text-[11px] text-muted">The unit is added to the transfer straight away. Duplicates are refused.</p>
                </div>
            </div>
        @endif

        {{-- Line Items Table --}}
        <div class="rounded-2xl border border-line overflow-hidden">
            <div class="overflow-x-auto">
                <table class="data-table w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-line bg-canvas/40 text-xs font-bold text-muted uppercase tracking-wider">
                            <th class="py-3.5 px-4">Product</th>
                            <th class="py-3.5 px-4">Quantity</th>
                            <th class="py-3.5 px-4">Unit Price (৳)</th>
                            <th class="py-3.5 px-4 text-end">Subtotal</th>
                            @if($itemsEditable)
                                <th class="py-3.5 px-4 text-center w-14">
                                    <span class="sr-only">Remove</span>
                                    <x-svg.trash-bin class="size-4 inline-block text-muted" />
                                </th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-surface">
                        @if($itemsEditable)
                            <template x-for="(item, index) in items" :key="`${item.unit_id}-${index}`">
                                <tr class="hover:bg-soft/30 transition-colors">
                                    <td class="py-3.5 px-4">
                                        <div class="text-sm font-semibold text-ink" x-text="item.product_name"></div>
                                        <div class="mt-0.5 flex items-center gap-2 text-xs text-muted">
                                            <span class="rounded-md bg-soft px-1.5 py-0.5 text-[11px] font-medium text-ink border border-line" x-text="item.unit || 'Unit'"></span>
                                            <template x-if="item.stock !== undefined && item.stock !== null">
                                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold tabular-nums"
                                                      :class="(parseInt(item.quantity, 10) || 0) > item.stock ? 'bg-danger/10 text-danger' : 'bg-success/10 text-success'"
                                                      x-text="`Available: ${item.stock}`"></span>
                                            </template>
                                        </div>
                                        <input type="hidden" :name="`items[${index}][unit_id]`" :value="item.unit_id">
                                        <template x-if="item.product_units.length > 0">
                                            <div class="mt-2 flex flex-wrap gap-1.5">
                                                <template x-for="productUnit in item.product_units" :key="productUnit.id">
                                                    <span class="inline-flex items-center gap-1.5 rounded-lg border border-line bg-canvas px-2 py-0.5 text-[11px] font-medium text-ink tabular-nums">
                                                        <input type="hidden" :name="`items[${index}][product_unit_ids][]`" :value="productUnit.id">
                                                        <span x-text="imeiLabel(productUnit)"></span>
                                                        <button type="button" @click="removeUnit(index, productUnit.id)"
                                                                class="inline-flex size-4 items-center justify-center rounded text-danger hover:bg-danger/10 cursor-pointer"
                                                                title="Remove this unit">
                                                            <x-svg.trash-bin class="size-3" />
                                                        </button>
                                                    </span>
                                                </template>
                                            </div>
                                        </template>
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <template x-if="item.product_units.length > 0">
                                            <span class="inline-flex items-center rounded-xl bg-soft px-3 py-2 text-sm font-bold text-ink tabular-nums border border-line"
                                                  x-text="item.product_units.length"></span>
                                        </template>
                                        <template x-if="item.product_units.length === 0">
                                            <input type="number" min="1" step="1"
                                                   :max="item.stock ?? null"
                                                   :name="`items[${index}][quantity]`"
                                                   x-model="item.quantity"
                                                   :class="item.error ? 'border-danger' : 'border-line'"
                                                   class="w-28 rounded-xl border bg-surface px-3 py-2 text-sm font-semibold text-ink tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                        </template>
                                        <p x-show="item.error" x-cloak x-text="item.error" class="mt-1 max-w-xs text-xs font-medium text-danger"></p>
                                    </td>
                                    <td class="py-3.5 px-4">
                                        <input type="number" min="0" step="0.01"
                                               :name="`items[${index}][unit_price]`"
                                               x-model="item.unit_price"
                                               class="w-36 rounded-xl border border-line bg-surface px-3 py-2 text-sm font-semibold text-ink tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                                    </td>
                                    <td class="py-3.5 px-4 text-end text-sm font-bold text-ink tabular-nums money whitespace-nowrap"
                                        x-text="'৳' + formatMoney(lineSubtotal(item))"></td>
                                    <td class="py-3.5 px-4 text-center">
                                        <button type="button" @click="removeItem(index)"
                                                class="inline-flex size-8 items-center justify-center rounded-xl text-danger hover:bg-danger/10 transition-colors cursor-pointer"
                                                title="Remove row">
                                            <x-svg.trash-bin class="size-4" />
                                        </button>
                                    </td>
                                </tr>
                            </template>
                        @else
                            <template x-for="(item, index) in items" :key="`${item.unit_id}-${index}`">
                                <tr class="hover:bg-soft/30 transition-colors">
                                    <td class="py-3.5 px-4">
                                        <div class="text-sm font-semibold text-ink" x-text="item.product_name"></div>
                                        <span class="mt-0.5 inline-block rounded-md bg-soft px-1.5 py-0.5 text-[11px] font-medium text-muted border border-line" x-text="item.unit || 'Unit'"></span>
                                        <template x-if="item.product_units.length > 0">
                                            <div class="mt-2 flex flex-wrap gap-1.5">
                                                <template x-for="productUnit in item.product_units" :key="productUnit.id">
                                                    <span class="inline-flex items-center rounded-lg border border-line bg-canvas px-2 py-0.5 text-[11px] font-medium text-ink tabular-nums" x-text="imeiLabel(productUnit)"></span>
                                                </template>
                                            </div>
                                        </template>
                                    </td>
                                    <td class="py-3.5 px-4 text-sm font-bold text-ink tabular-nums" x-text="lineQuantity(item)"></td>
                                    <td class="py-3.5 px-4 text-sm text-muted tabular-nums money" x-text="'৳' + formatMoney(item.unit_price)"></td>
                                    <td class="py-3.5 px-4 text-end text-sm font-bold text-ink tabular-nums money"
                                        x-text="'৳' + formatMoney(lineSubtotal(item))"></td>
                                </tr>
                            </template>
                        @endif

                        <tr x-show="items.length === 0">
                            <td colspan="{{ $itemsEditable ? 5 : 4 }}" class="py-10 px-6 text-center text-xs text-muted">
                                @if($itemsEditable)
                                    No units added yet. Search a model or enter an IMEI above to add units to this transfer.
                                @else
                                    No products on this transfer.
                                @endif
                            </td>
                        </tr>
                    </tbody>
                    <tfoot x-show="items.length > 0">
                        <tr class="border-t border-line bg-soft/60">
                            <td colspan="3" class="py-3.5 px-4 text-xs font-semibold uppercase tracking-wider text-muted text-end">
                                Items Subtotal
                            </td>
                            <td class="py-3.5 px-4 text-end text-sm font-bold text-ink tabular-nums money whitespace-nowrap"
                                x-text="'৳' + formatMoney(itemsTotal)"></td>
                            @if($itemsEditable)<td></td>@endif
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>

        @error('items')
            <p class="mt-2 text-xs font-medium text-danger">{{ $message }}</p>
        @enderror
        @foreach ($errors->get('items.*') as $messages)
            @foreach ($messages as $message)
                <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
            @endforeach
        @endforeach
    </div>

    {{-- Card 3: Shipping, Notes & Grand Total --}}
    <div class="rounded-3xl border border-line bg-surface p-6 shadow-card">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <div class="lg:col-span-7 grid grid-cols-1 sm:grid-cols-2 gap-5">
                <div>
                    <label for="shipping_charges" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Shipping Charges (৳)
                    </label>
                    <input type="number" id="shipping_charges" name="shipping_charges" step="0.01" min="0"
                           x-model="shippingCharges"
                           value="{{ old('shipping_charges', $isEdit ? $stockTransfer->shipping_charges : 0) }}"
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm font-semibold text-ink tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all @error('shipping_charges') border-danger @enderror">
                    @error('shipping_charges')
                        <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>

                <div class="sm:col-span-2">
                    <label for="additional_notes" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Additional Notes
                    </label>
                    <textarea id="additional_notes" name="additional_notes" rows="3"
                              placeholder="Delivery instructions, courier details, or handling notes (optional)"
                              class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all resize-none @error('additional_notes') border-danger @enderror">{{ old('additional_notes', $isEdit ? $stockTransfer->additional_notes : '') }}</textarea>
                    @error('additional_notes')
                        <p class="mt-1 text-xs font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            {{-- Live Cost Summary Box --}}
            <div class="lg:col-span-5 rounded-2xl border border-line bg-soft/60 p-5 space-y-3 text-sm">
                <div class="flex items-center justify-between text-muted">
                    <span>Items Subtotal</span>
                    <span class="font-semibold text-ink tabular-nums money" x-text="'৳' + formatMoney(itemsTotal)"></span>
                </div>
                <div class="flex items-center justify-between text-muted">
                    <span>Shipping Charges</span>
                    <span class="font-semibold text-ink tabular-nums money" x-text="'৳' + formatMoney(shippingCharges)"></span>
                </div>
                <div class="pt-3 border-t border-line flex items-center justify-between">
                    <span class="font-bold text-ink">Total Amount</span>
                    <span class="text-xl font-extrabold text-brand-500 tabular-nums money" x-text="'৳' + formatMoney(totalAmount)"></span>
                </div>
            </div>
        </div>

        {{-- Action Buttons --}}
        <div class="mt-6 pt-5 border-t border-line flex items-center justify-end gap-3">
            <a href="{{ route('stock-transfers.index') }}"
               class="btn-scale rounded-2xl border border-line bg-surface px-5 py-2.5 text-xs sm:text-sm font-semibold text-ink hover:bg-soft transition-colors">
                Cancel
            </a>
            <button type="submit"
                    class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 hover:bg-brand-600 px-6 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm transition-colors cursor-pointer">
                <x-icon name="check" class="size-4" />
                <span>{{ $isEdit ? 'Update Transfer' : 'Save Transfer' }}</span>
            </button>
        </div>
    </div>
</div>

<script>
function transferForm(state) {
    return {
        items: (state.items || []).map(item => ({ ...item, product_units: item.product_units || [] })),
        editable: state.editable !== false,
        transferId: state.transferId,
        shippingCharges: parseFloat(state.shipping) || 0,
        unitSearch: '',
        unitGroups: [],
        unitSearching: false,
        searchRequestId: 0,
        searchController: null,
        lastSourceLocationId: '',
        unitSearchError: '',
        openGroups: {},
        pending: [],
        pickError: '',
        imeiInput: '',
        imeiLooking: false,
        imeiError: '',

        formatMoney(val) {
            const num = parseFloat(val) || 0;
            return num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        sourceLocationId() {
            return document.getElementById('from_location_id')?.value || '';
        },

        requestParams(extra) {
            const params = new URLSearchParams({ from_location_id: this.sourceLocationId(), ...extra });

            if (this.transferId) {
                params.set('stock_transfer_id', this.transferId);
            }

            return params.toString();
        },

        clearUnitSearch() {
            this.unitSearch = '';
            this.unitGroups = [];
            this.unitSearchError = '';
        },

        sourceChanged() {
            const sourceLocationId = this.sourceLocationId();

            if (this.lastSourceLocationId !== '' && this.lastSourceLocationId !== sourceLocationId) {
                this.items = [];
                this.pending = [];
                this.pickError = '';
            }

            this.lastSourceLocationId = sourceLocationId;
            this.clearUnitSearch();

            if (sourceLocationId !== '') {
                this.searchUnits();
            }
        },

        async searchUnits() {
            const query = this.unitSearch.trim();
            this.unitSearchError = '';

            if (this.sourceLocationId() === '') {
                this.unitGroups = [];
                this.unitSearchError = 'Select the Location (From) first.';
                return;
            }

            const requestId = ++this.searchRequestId;
            this.searchController?.abort();
            this.searchController = new AbortController();
            this.unitSearching = true;
            try {
                const response = await fetch(@js(route('stock-transfers.product-units.search')) + '?' + this.requestParams({ q: query }), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    signal: this.searchController.signal
                });
                const data = await response.json();

                if (requestId !== this.searchRequestId) {
                    return;
                }

                if (!response.ok) {
                    this.unitGroups = [];
                    this.unitSearchError = data.message || 'Search failed. Try again.';
                    return;
                }

                this.unitGroups = data.groups || [];
                this.openGroups = Object.fromEntries(this.unitGroups.map(group => [group.product_id, true]));
            } catch (error) {
                if (error.name === 'AbortError') {
                    return;
                }

                if (requestId !== this.searchRequestId) {
                    return;
                }

                this.unitGroups = [];
                this.unitSearchError = 'Search failed. Try again.';
            } finally {
                if (requestId === this.searchRequestId) {
                    this.unitSearching = false;
                }
            }
        },

        async lookupImei() {
            const imei = this.imeiInput.trim();
            this.imeiError = '';

            if (imei === '') {
                return;
            }

            if (this.sourceLocationId() === '') {
                this.imeiError = 'Select the Location (From) first.';
                return;
            }

            this.imeiLooking = true;
            try {
                const response = await fetch(@js(route('stock-transfers.product-units.lookup')) + '?' + this.requestParams({ imei }), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await response.json();

                if (!response.ok || !data.success) {
                    this.imeiError = data.message || 'No unit found for this IMEI.';
                    return;
                }

                const error = this.addUnit(data.unit);

                if (error) {
                    this.imeiError = error;
                    return;
                }

                this.imeiInput = '';
            } catch (error) {
                this.imeiError = 'Lookup failed. Try again.';
            } finally {
                this.imeiLooking = false;
            }
        },

        groupTitle(group) {
            return group.variant ? `${group.product_name} (${group.variant})` : group.product_name;
        },

        isGroupOpen(productId) {
            return !!this.openGroups[productId];
        },

        toggleGroup(productId) {
            this.openGroups = { ...this.openGroups, [productId]: !this.openGroups[productId] };
        },

        isInTransfer(unitId) {
            return this.items.some(item => item.product_units.some(unit => unit.id === unitId));
        },

        isPending(unitId) {
            return this.pending.some(unit => unit.id === unitId);
        },

        unitPayload(group, unit) {
            return {
                ...unit,
                unit_id: group.unit_id,
                product_name: group.product_name,
                variant: group.variant,
                unit: group.unit,
                purchase_price: group.purchase_price
            };
        },

        togglePending(group, unit, checked) {
            if (!checked) {
                this.pending = this.pending.filter(item => item.id !== unit.id);
                return;
            }

            if (!this.isPending(unit.id) && !this.isInTransfer(unit.id)) {
                this.pending.push(this.unitPayload(group, unit));
            }
        },

        addPending() {
            this.pickError = '';

            const errors = [];
            this.pending.forEach(unit => {
                const error = this.addUnit(unit);

                if (error) {
                    errors.push(error);
                }
            });

            this.pending = [];
            this.pickError = errors[0] || '';
        },

        selectAllInGroup(group) {
            this.pickError = '';

            const errors = [];
            group.units.forEach(unit => {
                if (this.isInTransfer(unit.id)) {
                    return;
                }

                const error = this.addUnit(this.unitPayload(group, unit));

                if (error) {
                    errors.push(error);
                }
            });

            this.pending = this.pending.filter(item => !this.isInTransfer(item.id));
            this.pickError = errors[0] || '';
        },

        addQuantityGroup(group) {
            this.pickError = '';

            if (this.items.some(item => item.unit_id === group.unit_id)) {
                return;
            }

            this.items.push({
                unit_id: group.unit_id,
                product_name: group.variant ? group.product_name + ' (' + group.variant + ')' : group.product_name,
                unit: group.unit || 'Pcs',
                stock: group.stock_quantity,
                quantity: 1,
                unit_price: parseFloat(group.purchase_price) || 0,
                product_units: [],
                error: null
            });
        },

        addUnit(unit) {
            if (this.isInTransfer(unit.id)) {
                return 'This unit is already on the transfer.';
            }

            const line = this.items.find(item => item.unit_id === unit.unit_id);

            if (line && line.product_units.length === 0) {
                return `${unit.product_name} is already on this transfer as a quantity line. Remove that line first.`;
            }

            const productUnit = { id: unit.id, imei_1: unit.imei_1, imei_2: unit.imei_2 };

            if (line) {
                line.product_units.push(productUnit);

                return '';
            }

            this.items.push({
                unit_id: unit.unit_id,
                product_name: unit.variant ? `${unit.product_name} (${unit.variant})` : unit.product_name,
                unit: unit.unit || 'Pcs',
                stock: null,
                quantity: 1,
                unit_price: parseFloat(unit.purchase_price) || 0,
                product_units: [productUnit],
                error: null
            });

            return '';
        },

        removeUnit(index, unitId) {
            const item = this.items[index];
            item.product_units = item.product_units.filter(unit => unit.id !== unitId);

            if (item.product_units.length === 0) {
                this.items.splice(index, 1);
            }
        },

        imeiLabel(unit) {
            const parts = [];

            if (unit.imei_1) {
                parts.push(`IMEI 1: ${unit.imei_1}`);
            }

            if (unit.imei_2) {
                parts.push(`IMEI 2: ${unit.imei_2}`);
            }

            return parts.length > 0 ? parts.join(' / ') : `Unit #${unit.id}`;
        },

        lineQuantity(item) {
            return item.product_units.length > 0 ? item.product_units.length : (parseInt(item.quantity, 10) || 0);
        },

        lineSubtotal(item) {
            return this.lineQuantity(item) * (parseFloat(item.unit_price) || 0);
        },

        removeItem(index) {
            this.items.splice(index, 1);
        },

        get itemsTotal() {
            return this.items.reduce((sum, item) => sum + this.lineSubtotal(item), 0);
        },

        get totalAmount() {
            return this.itemsTotal + (parseFloat(this.shippingCharges) || 0);
        }
    };
}
</script>
