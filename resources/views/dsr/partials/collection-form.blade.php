<form method="POST" action="{{ route('dsrs.collections.store', $dsr) }}" class="space-y-6" x-data="dsrCollectionForm()">
    @csrf
    <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
    <input type="hidden" name="collection_date" value="{{ now()->format('Y-m-d H:i') }}">

    {{-- Step 1: Retailer Selection --}}
    <div class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6 space-y-4">
        <div class="flex items-center gap-3 border-b border-line pb-4">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                <x-icon name="payments" class="size-5" />
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-brand-500">Step 1</p>
                <h2 class="text-base sm:text-lg font-bold text-ink">Record field collection</h2>
                <p class="text-xs text-muted">Allocate payment across this retailer’s outstanding field invoices. Each invoice’s originating representative remains unchanged.</p>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Retailer <span class="text-danger">*</span>
                </label>
                <select name="customer_id" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    <option value="">Select retailer</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" @selected((string) old('customer_id') === (string) $customer->id)>{{ $customer->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Collection Location <span class="text-danger">*</span>
                </label>
                <select name="location_id" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    @foreach($locations as $location)
                        <option value="{{ $location->id }}" @selected((string) old('location_id') === (string) $location->id)>{{ $location->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    {{-- Step 2: Invoice Allocations --}}
    <div class="rounded-3xl border border-line bg-surface shadow-card">
        <div class="flex flex-col gap-3 border-b border-line p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
            <div class="flex items-center gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="taxes" class="size-5" />
                </div>
                <div>
                    <p class="text-[11px] font-bold uppercase tracking-wider text-brand-500">Step 2</p>
                    <h2 class="text-base sm:text-lg font-bold text-ink">Invoice Allocations</h2>
                    <p class="text-xs text-muted">Match collected amounts against specific open field invoices.</p>
                </div>
            </div>
            <button type="button" @click="add()" class="btn-scale inline-flex items-center justify-center gap-2 rounded-2xl border border-brand-500/30 bg-brand-500/10 px-3.5 py-2 text-xs font-bold text-brand-500 transition hover:bg-brand-500/20 cursor-pointer">
                <x-icon name="plus" class="size-3.5" />
                <span>Add invoice</span>
            </button>
        </div>

        <div class="p-5 sm:p-6 space-y-3">
            <template x-for="(allocation, index) in allocations" :key="allocation.key">
                <div class="grid grid-cols-12 items-end gap-3 rounded-2xl border border-line bg-soft/35 p-3.5">
                    <div class="col-span-12 sm:col-span-7">
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Outstanding Field Invoice</label>
                        <select class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`allocations[${index}][sales_invoice_id]`" required>
                            <option value="">Select outstanding field invoice</option>
                            @foreach($collectionInvoices as $invoice)
                                <option value="{{ $invoice->id }}">{{ $invoice->invoice_no }} — {{ $invoice->customer?->name }} — {{ number_format((float) $invoice->due_amount, 2) }} due</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-span-10 sm:col-span-4">
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Allocated Amount (৳)</label>
                        <input class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`allocations[${index}][amount]`" type="number" min="0.01" step="0.01" placeholder="0.00" required>
                    </div>
                    <div class="col-span-2 sm:col-span-1 flex justify-end pb-1">
                        <button type="button" x-show="allocations.length > 1" @click="remove(index)" class="inline-flex size-9 items-center justify-center rounded-xl text-lg text-danger transition hover:bg-danger/10 cursor-pointer" aria-label="Remove allocation">&times;</button>
                    </div>
                </div>
            </template>
        </div>
    </div>

    {{-- Step 3: Total Payment & Submit --}}
    <div class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6 space-y-5">
        <div class="flex items-center gap-3 border-b border-line pb-4">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                <x-icon name="wallet" class="size-5" />
            </div>
            <div>
                <p class="text-[11px] font-bold uppercase tracking-wider text-brand-500">Step 3</p>
                <h2 class="text-base sm:text-lg font-bold text-ink">Payment Summary</h2>
                <p class="text-xs text-muted">Total collection must equal the sum of all allocated invoice amounts.</p>
            </div>
        </div>

        <div class="grid gap-4 sm:grid-cols-3">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Total collection (৳) <span class="text-danger">*</span>
                </label>
                <input name="amount" type="number" min="0.01" step="0.01" value="{{ old('amount') }}" placeholder="0.00" required
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Payment method <span class="text-danger">*</span>
                </label>
                <select name="method" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    @foreach(\App\Enums\PaymentMethod::cases() as $method)
                        <option value="{{ $method->value }}" @selected(old('method', 'cash') === $method->value)>{{ $method->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Payment reference
                </label>
                <input name="reference_no" value="{{ old('reference_no') }}" placeholder="Receipt or bKash/Bank ref"
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-end gap-2.5 border-t border-line pt-4">
            <a href="{{ route('dsrs.index') }}" class="btn-scale rounded-2xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors">Cancel</a>
            <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                <x-icon name="check" class="size-4" />
                <span>Save field collection</span>
            </button>
        </div>
    </div>
</form>
