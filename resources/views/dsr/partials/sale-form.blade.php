<form method="POST" action="{{ route('dsrs.sales.store', $dsr) }}"
      class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6 space-y-5"
      x-data="dsrSaleForm(@js($units->mapWithKeys(fn ($unit) => [$unit->id => $unit->representative_available ?? 0])->all()))"
      x-init="selectedCustomerId = @js((string) old('customer_id', request('customer_id', ''))); provisionalCustomers = @js($customers->filter(fn($c) => $c->is_provisional)->pluck('id')->toArray())">
    @csrf
    <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
    <input type="hidden" name="invoice_date" value="{{ now()->format('Y-m-d H:i') }}">

    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
        <div class="flex items-center gap-3">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                <x-icon name="cart" class="size-5" />
            </div>
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">Record field sale</h2>
                <p class="text-xs text-muted">Provisional retailers require full payment on their first transaction.</p>
            </div>
        </div>
    </div>

    {{-- Retailer --}}
    <div>
        <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
            Retailer <span class="text-danger">*</span>
        </label>
        <select name="customer_id" x-model="selectedCustomerId" required :disabled="!@js($canOperate ?? true)"
                class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all disabled:opacity-60">
            <option value="">Select retailer</option>
            @foreach($customers as $customer)
                <option value="{{ $customer->id }}" @selected((string) old('customer_id', request('customer_id', '')) === (string) $customer->id)>
                    {{ $customer->name }}{{ $customer->is_provisional ? ' (Provisional — full payment required)' : '' }}
                </option>
            @endforeach
        </select>
        <div x-show="selectedCustomerId && provisionalCustomers.includes(Number(selectedCustomerId))" x-cloak
             class="mt-2 rounded-xl border border-warning/30 bg-warning/10 px-3 py-2 text-xs text-warning">
            <strong>Provisional Retailer:</strong> Full payment is required on this first transaction.
        </div>
        @if($customers->isEmpty())
            <p class="mt-2 text-xs text-muted">
                No retailers found. <a href="{{ route('dsrs.retailers.create', $dsr) }}" class="font-semibold text-brand-500 hover:underline">Create a new retailer</a>.
            </p>
        @endif
    </div>

    {{-- Products Sold --}}
    <div class="border-t border-line pt-5 space-y-3">
        <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-semibold uppercase tracking-wider text-ink">Products sold</span>
            <button type="button" @click="add()" class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-brand-500/30 bg-brand-500/10 px-3 py-1.5 text-xs font-bold text-brand-500 hover:bg-brand-500/20 transition-colors cursor-pointer">
                <x-icon name="plus" class="size-3.5" />
                <span>Add product line</span>
            </button>
        </div>

        <div class="overflow-x-auto space-y-2.5">
            <div class="hidden min-w-[680px] grid-cols-12 gap-3 px-1 text-[11px] font-bold uppercase tracking-wider text-muted md:grid">
                <span class="col-span-5">Product</span>
                <span class="col-span-2">Quantity</span>
                <span class="col-span-2">Unit price (৳)</span>
                <span class="col-span-2">Discount (৳)</span>
                <span class="col-span-1 text-right">Remove</span>
            </div>

            <div class="min-w-[680px] space-y-2.5">
                <template x-for="(item, index) in items" :key="item.key">
                    <div class="grid grid-cols-12 items-start gap-3 rounded-2xl border border-line bg-soft/35 p-3">
                        <div class="col-span-5">
                            <span class="mb-1 block text-[11px] font-bold uppercase text-muted md:hidden">Product</span>
                            <select class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`items[${index}][unit_id]`" x-model="item.unitId" required>
                                <option value="">Select product</option>
                                @foreach($units as $unit)
                                    <option value="{{ $unit->id }}">{{ $unit->displayName() }} · {{ $unit->representative_available ?? '—' }} available</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-span-2">
                            <span class="mb-1 block text-[11px] font-bold uppercase text-muted md:hidden">Quantity</span>
                            <input class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`items[${index}][quantity]`" x-model.number="item.quantity" type="number" min="1" :max="availability(item.unitId) || null" required>
                            <small class="mt-1 block text-[11px] text-muted tabular-nums" x-show="item.unitId">Avail: <strong class="text-ink" x-text="availability(item.unitId)"></strong></small>
                        </div>
                        <div class="col-span-2">
                            <span class="mb-1 block text-[11px] font-bold uppercase text-muted md:hidden">Unit price</span>
                            <input class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`items[${index}][unit_price]`" x-model.number="item.unitPrice" type="number" min="0" step="0.01" required>
                        </div>
                        <div class="col-span-2">
                            <span class="mb-1 block text-[11px] font-bold uppercase text-muted md:hidden">Discount</span>
                            <input class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`items[${index}][discount]`" x-model.number="item.discount" type="number" min="0" step="0.01">
                        </div>
                        <div class="col-span-1 flex justify-end pt-0.5">
                            <button type="button" x-show="items.length > 1" @click="remove(index)" class="inline-flex size-9 items-center justify-center rounded-xl text-lg text-danger transition hover:bg-danger/10 cursor-pointer" aria-label="Remove product line">&times;</button>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    {{-- Payment, Note & Totals --}}
    <div class="grid gap-4 border-t border-line pt-5 sm:grid-cols-3">
        <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Initial payment (৳)</label>
            <input name="paid_amount" type="number" min="0" step="0.01" value="{{ old('paid_amount') }}" placeholder="0.00"
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
        </div>
        <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Payment method</label>
            <select name="initial_payment_method" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                @foreach(\App\Enums\PaymentMethod::cases() as $method)
                    <option value="{{ $method->value }}" @selected(old('initial_payment_method', 'cash') === $method->value)>{{ $method->label() }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Visit note</label>
            <input name="note" type="text" value="{{ old('note') }}" placeholder="Optional note"
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
        </div>
    </div>

    {{-- Inline Summary & Submit --}}
    <div class="flex flex-col gap-4 border-t border-line pt-4 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex flex-wrap items-center gap-4 text-xs sm:text-sm text-muted">
            <span>Subtotal: <strong class="text-ink tabular-nums" x-text="formatBDT(subtotal())"></strong></span>
            <span>Discount: <strong class="text-ink tabular-nums" x-text="formatBDT(discountTotal())"></strong></span>
            <span>Total: <strong class="text-base font-bold text-brand-500 tabular-nums" x-text="formatBDT(total())"></strong></span>
        </div>

        <div class="flex items-center justify-end gap-2.5">
            <a href="{{ route('dsrs.index') }}" class="btn-scale inline-flex items-center justify-center rounded-2xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-ink shadow-2xs transition hover:bg-soft">Cancel</a>
            <button type="submit" :disabled="hasStockError() || !@js($canOperate ?? true)" class="btn-scale inline-flex items-center justify-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm transition hover:bg-brand-600 cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                <x-icon name="check" class="size-4" />
                <span>Post field sale</span>
            </button>
        </div>
    </div>
</form>
