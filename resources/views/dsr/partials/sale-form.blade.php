<form method="POST" action="{{ route('dsrs.sales.store', $dsr) }}" class="space-y-6"
      x-data="dsrSaleForm(@js($units->mapWithKeys(fn ($unit) => [$unit->id => $unit->representative_available ?? 0])->all()))"
      x-init="selectedCustomerId = @js((string) old('customer_id', request('customer_id', ''))); provisionalCustomers = @js($customers->filter(fn($c) => $c->is_provisional)->pluck('id')->toArray())">
    @csrf
    <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
    <input type="hidden" name="invoice_date" value="{{ now()->format('Y-m-d H:i') }}">

    {{-- Step 1: Retailer & Visit Details --}}
    <div class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6">
        <div class="flex flex-col gap-3 border-b border-line pb-4 sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-center gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="store" class="size-5" />
                </div>
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-brand-500">Step 1</p>
                    <h2 class="text-base sm:text-lg font-bold text-ink">Retailer and visit details</h2>
                    <p class="text-xs text-muted">Choose the retailer visited today. Route suggestions do not restrict field activity.</p>
                </div>
            </div>
            <span class="inline-flex items-center gap-2 self-start sm:self-center rounded-full bg-brand-500/10 px-3 py-1.5 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20">
                <span class="size-1.5 rounded-full bg-brand-500"></span>
                Draft sale
            </span>
        </div>

        <div class="mt-5 grid gap-4 md:grid-cols-2">
            <div class="md:col-span-2">
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Retailer <span class="text-danger">*</span>
                </label>
                <select name="customer_id" x-model="selectedCustomerId" required :disabled="!@js($canOperate ?? true)" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all disabled:opacity-60">
                    <option value="">Select retailer</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" @selected((string) old('customer_id', request('customer_id', '')) === (string) $customer->id)>
                            {{ $customer->name }}{{ $customer->is_provisional ? ' (Provisional — full payment required)' : '' }}
                        </option>
                    @endforeach
                </select>
                <div x-show="selectedCustomerId && provisionalCustomers.includes(Number(selectedCustomerId))" x-cloak
                     class="mt-2.5 rounded-2xl border border-warning/30 bg-warning/10 p-3 text-xs sm:text-sm text-warning">
                    <strong>Provisional Retailer:</strong> This is the retailer's first transaction. <strong>Full payment is required.</strong> Admin verification must be completed before extending credit on future sales.
                </div>
                @if($customers->isEmpty())
                    <p class="mt-2 text-xs text-muted">
                        No retailers in your scope yet. <a href="{{ route('dsrs.retailers.create', $dsr) }}" class="font-semibold text-brand-500 hover:underline">Create a new retailer</a> or ask admin to assign retailers.
                    </p>
                @endif
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Sale location <span class="text-danger">*</span>
                </label>
                <select name="location_id" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                    @foreach($locations as $location)
                        <option value="{{ $location->id }}" @selected((string) old('location_id') === (string) $location->id)>{{ $location->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Visit note
                </label>
                <input name="note" type="text" value="{{ old('note') }}" placeholder="Optional delivery or visit note"
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
            </div>
        </div>
    </div>

    {{-- Step 2: Products Sold --}}
    <div class="rounded-3xl border border-line bg-surface shadow-card">
        <div class="border-b border-line p-5 sm:p-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-3">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                        <x-icon name="box" class="size-5" />
                    </div>
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-wider text-brand-500">Step 2</p>
                        <h2 class="text-base sm:text-lg font-bold text-ink">Products sold</h2>
                        <p class="text-xs text-muted">Add each product, quantity, unit price, and any line discount.</p>
                    </div>
                </div>
                <button type="button" @click="add()" class="btn-scale inline-flex items-center justify-center gap-2 rounded-2xl border border-brand-500/30 bg-brand-500/10 px-3.5 py-2 text-xs font-bold text-brand-500 transition hover:bg-brand-500/20 cursor-pointer">
                    <x-icon name="plus" class="size-3.5" />
                    <span>Add product line</span>
                </button>
            </div>
        </div>

        <div class="overflow-x-auto p-5 sm:p-6">
            <div class="hidden min-w-[720px] grid-cols-12 gap-3 px-2 pb-2 text-[11px] font-bold uppercase tracking-wider text-muted md:grid">
                <span class="col-span-5">Product</span>
                <span class="col-span-2">Quantity</span>
                <span class="col-span-2">Unit price (৳)</span>
                <span class="col-span-2">Discount (৳)</span>
                <span class="col-span-1 text-right">Remove</span>
            </div>

            <div class="min-w-[720px] space-y-3">
                <template x-for="(item, index) in items" :key="item.key">
                    <div class="grid grid-cols-12 items-start gap-3 rounded-2xl border border-line bg-soft/35 p-3.5">
                        <div class="col-span-5">
                            <span class="mb-1 block text-[11px] font-bold uppercase text-muted md:hidden">Product</span>
                            <select class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`items[${index}][unit_id]`" x-model="item.unitId" required>
                                <option value="">Select product</option>
                                @foreach($units as $unit)
                                    <option value="{{ $unit->id }}">{{ $unit->product?->name }} / {{ $unit->id }} · {{ $unit->representative_available ?? '—' }} available</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-span-2">
                            <span class="mb-1 block text-[11px] font-bold uppercase text-muted md:hidden">Quantity</span>
                            <input class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`items[${index}][quantity]`" x-model.number="item.quantity" type="number" min="1" :max="availability(item.unitId) || null" required>
                            <small class="mt-1 block text-[11px] text-muted tabular-nums" x-show="item.unitId">Available: <strong class="text-ink" x-text="availability(item.unitId)"></strong></small>
                        </div>
                        <div class="col-span-2">
                            <span class="mb-1 block text-[11px] font-bold uppercase text-muted md:hidden">Unit price</span>
                            <input class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`items[${index}][unit_price]`" x-model.number="item.unitPrice" type="number" min="0" step="0.01" required>
                        </div>
                        <div class="col-span-2">
                            <span class="mb-1 block text-[11px] font-bold uppercase text-muted md:hidden">Discount</span>
                            <input class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`items[${index}][discount]`" x-model.number="item.discount" type="number" min="0" step="0.01">
                        </div>
                        <div class="col-span-1 flex justify-end pt-1">
                            <button type="button" x-show="items.length > 1" @click="remove(index)" class="inline-flex size-9 items-center justify-center rounded-xl text-lg text-danger transition hover:bg-danger/10 cursor-pointer" aria-label="Remove product line">&times;</button>
                        </div>
                    </div>
                </template>
            </div>

            <div class="mt-5 flex justify-end border-t border-line pt-4">
                <div class="w-full max-w-sm space-y-2 rounded-2xl border border-line bg-soft/35 p-4 text-sm">
                    <div class="flex justify-between text-muted">
                        <span>Subtotal</span>
                        <strong class="font-semibold text-ink tabular-nums" x-text="formatBDT(subtotal())"></strong>
                    </div>
                    <div class="flex justify-between text-muted">
                        <span>Line discounts</span>
                        <strong class="font-semibold text-ink tabular-nums" x-text="formatBDT(discountTotal())"></strong>
                    </div>
                    <div class="flex justify-between border-t border-line pt-2 text-base font-bold">
                        <span class="text-ink">Total sale value</span>
                        <strong class="text-brand-500 tabular-nums" x-text="formatBDT(total())"></strong>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Step 3: Payment & Confirmation --}}
    <div class="grid gap-6 lg:grid-cols-2">
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6 space-y-4">
            <div class="flex items-center gap-3 border-b border-line pb-4">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                    <x-icon name="wallet" class="size-5" />
                </div>
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-brand-500">Step 3</p>
                    <h2 class="text-base sm:text-lg font-bold text-ink">Initial Payment</h2>
                    <p class="text-xs text-muted">Provisional retailers must pay the full sale total on their first transaction.</p>
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Initial payment (৳)
                    </label>
                    <input name="paid_amount" type="number" min="0" step="0.01" value="{{ old('paid_amount') }}" placeholder="0.00"
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Payment method
                    </label>
                    <select name="initial_payment_method" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                        @foreach(\App\Enums\PaymentMethod::cases() as $method)
                            <option value="{{ $method->value }}" @selected(old('initial_payment_method', 'cash') === $method->value)>{{ $method->label() }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="flex flex-col justify-between rounded-3xl border border-brand-500/25 bg-surface p-5 shadow-card sm:p-6">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">Ready to post?</h2>
                <p class="mt-1 text-xs sm:text-sm text-muted">Posting creates the field invoice, deducts assigned representative stock, and applies any initial payment to the retailer account.</p>
            </div>
            <div class="mt-5 flex flex-wrap items-center justify-end gap-2.5">
                <a href="{{ route('dsrs.index') }}" class="btn-scale inline-flex items-center justify-center rounded-2xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-ink shadow-2xs transition hover:bg-soft">Cancel</a>
                <button type="submit" :disabled="hasStockError() || !@js($canOperate ?? true)" class="btn-scale inline-flex items-center justify-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm transition hover:bg-brand-600 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                    <x-icon name="check" class="size-4" />
                    <span>Post field sale</span>
                </button>
            </div>
        </div>
    </div>
</form>
