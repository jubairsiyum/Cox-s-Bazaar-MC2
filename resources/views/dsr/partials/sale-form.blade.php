<form method="POST" action="{{ route('dsrs.sales.store', $dsr) }}" class="space-y-6" x-data="dsrSaleForm(@js($units->mapWithKeys(fn ($unit) => [$unit->id => $unit->representative_available ?? 0])->all()))">
    @csrf
    <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
    <input type="hidden" name="invoice_date" value="{{ now()->format('Y-m-d H:i') }}">

    <div class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-brand-500">Step 1</p>
                <h2 class="mt-1 text-lg font-bold text-ink">Retailer and visit details</h2>
                <p class="mt-1 text-sm text-muted">Choose the retailer visited today. Route suggestions do not restrict field activity.</p>
            </div>
            <span class="inline-flex items-center gap-2 rounded-full bg-brand-500/10 px-3 py-1.5 text-xs font-semibold text-brand-600 ring-1 ring-brand-500/20"><span class="size-1.5 rounded-full bg-brand-500"></span>Draft sale</span>
        </div>
        <div class="mt-5 grid gap-4 md:grid-cols-2">
            <label class="block text-sm font-semibold text-ink md:col-span-2">Retailer <span class="text-danger">*</span>
                <select name="customer_id" required class="mt-1.5 w-full rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm text-ink focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20">
                    <option value="">Select retailer</option>
                    @foreach($customers as $customer)<option value="{{ $customer->id }}">{{ $customer->name }}{{ $customer->is_provisional ? ' (Provisional — full payment required)' : '' }}</option>@endforeach
                </select>
            </label>
            <label class="block text-sm font-semibold text-ink">Sale location <span class="text-danger">*</span>
                <select name="location_id" required class="mt-1.5 w-full rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm text-ink focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20">
                    @foreach($locations as $location)<option value="{{ $location->id }}">{{ $location->name }}</option>@endforeach
                </select>
            </label>
            <label class="block text-sm font-semibold text-ink">Visit note
                <input name="note" type="text" placeholder="Optional delivery or visit note" class="mt-1.5 w-full rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm text-ink focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20">
            </label>
        </div>
    </div>

    <div class="rounded-3xl border border-line bg-surface shadow-card">
        <div class="border-b border-line p-5 sm:p-6">
            <p class="text-xs font-bold uppercase tracking-wider text-brand-500">Step 2</p>
            <div class="mt-1 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"><div><h2 class="text-lg font-bold text-ink">Products sold</h2><p class="mt-1 text-sm text-muted">Add each product, quantity, price, and any line discount.</p></div><button type="button" @click="add()" class="btn-scale inline-flex items-center justify-center gap-2 rounded-xl border border-brand-500/30 bg-brand-500/10 px-3 py-2 text-xs font-bold text-brand-600 transition hover:bg-brand-500/20"><span class="text-base leading-none">+</span> Add product line</button></div>
        </div>
        <div class="overflow-x-auto p-5 sm:p-6">
            <div class="hidden min-w-[720px] grid-cols-12 gap-3 px-2 pb-2 text-[11px] font-bold uppercase tracking-wider text-muted md:grid"><span class="col-span-5">Product</span><span class="col-span-2">Quantity</span><span class="col-span-2">Unit price</span><span class="col-span-2">Discount</span><span class="col-span-1"></span></div>
            <div class="min-w-[720px] space-y-3">
                <template x-for="(item, index) in items" :key="item.key">
                    <div class="grid grid-cols-12 items-start gap-3 rounded-2xl border border-line bg-canvas p-3">
                        <label class="col-span-5"><span class="mb-1 block text-[11px] font-bold uppercase text-muted md:hidden">Product</span><select class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm" :name="`items[${index}][unit_id]`" x-model="item.unitId" required><option value="">Select product</option>@foreach($units as $unit)<option value="{{ $unit->id }}">{{ $unit->product?->name }} / {{ $unit->id }} · {{ $unit->representative_available ?? '—' }} available</option>@endforeach</select></label>
                        <label class="col-span-2"><span class="mb-1 block text-[11px] font-bold uppercase text-muted md:hidden">Quantity</span><input class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm" :name="`items[${index}][quantity]`" x-model.number="item.quantity" type="number" min="1" :max="availability(item.unitId)" required><small class="mt-1 block text-muted" x-show="item.unitId">Available: <span x-text="availability(item.unitId)"></span></small></label>
                        <label class="col-span-2"><span class="mb-1 block text-[11px] font-bold uppercase text-muted md:hidden">Unit price</span><input class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm" :name="`items[${index}][unit_price]`" x-model.number="item.unitPrice" type="number" min="0" step="0.01" required></label>
                        <label class="col-span-2"><span class="mb-1 block text-[11px] font-bold uppercase text-muted md:hidden">Discount</span><input class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm" :name="`items[${index}][discount]`" x-model.number="item.discount" type="number" min="0" step="0.01"></label>
                        <button type="button" x-show="items.length > 1" @click="remove(index)" class="col-span-1 mt-2 inline-flex size-9 items-center justify-center rounded-lg text-lg text-danger transition hover:bg-danger/10" aria-label="Remove product line">×</button>
                    </div>
                </template>
            </div>
            <div class="mt-4 flex justify-end border-t border-line pt-4"><div class="w-full max-w-sm space-y-2 text-sm"><div class="flex justify-between text-muted"><span>Subtotal</span><strong class="text-ink" x-text="formatBDT(subtotal())"></strong></div><div class="flex justify-between text-muted"><span>Line discounts</span><strong class="text-ink" x-text="formatBDT(discountTotal())"></strong></div><div class="flex justify-between border-t border-line pt-2 text-base font-bold"><span>Total sale value</span><strong class="text-brand-600" x-text="formatBDT(total())"></strong></div></div></div>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6"><p class="text-xs font-bold uppercase tracking-wider text-brand-500">Step 3</p><h2 class="mt-1 text-lg font-bold text-ink">Payment</h2><p class="mt-1 text-sm text-muted">For a provisional retailer, the initial payment must equal the full sale total.</p><label class="mt-5 block text-sm font-semibold text-ink">Initial payment<input name="paid_amount" type="number" min="0" step="0.01" placeholder="0.00" class="mt-1.5 w-full rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm text-ink focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20"></label><label class="mt-4 block text-sm font-semibold text-ink">Payment method<select name="initial_payment_method" class="mt-1.5 w-full rounded-xl border border-line bg-canvas px-3 py-2.5 text-sm">@foreach(\App\Enums\PaymentMethod::cases() as $method)<option value="{{ $method->value }}">{{ $method->label() }}</option>@endforeach</select></label></div>
        <div class="rounded-3xl border border-brand-500/20 bg-brand-500/5 p-5 sm:p-6"><h2 class="text-lg font-bold text-ink">Ready to post?</h2><p class="mt-1 text-sm text-muted">Posting creates the field invoice and applies any initial payment to the retailer account.</p><div class="mt-5 flex flex-wrap gap-2"><a href="{{ route('dsrs.index') }}" class="btn-scale inline-flex items-center justify-center rounded-xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-ink transition hover:bg-soft">Cancel</a><button type="submit" class="btn-scale inline-flex items-center justify-center rounded-xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-white shadow-sm transition hover:bg-brand-600">Post field sale</button></div></div>
    </div>
</form>
