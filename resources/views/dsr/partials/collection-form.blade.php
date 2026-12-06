@php
    $collectionInvoiceOptions = $collectionInvoices->map(fn ($inv) => [
        'id' => $inv->id,
        'customer_id' => $inv->customer_id,
        'grand_total' => (float) $inv->grand_total,
        'paid_amount' => (float) $inv->paid_amount,
        'due_amount' => (float) $inv->due_amount,
        'label' => $inv->invoice_no.' — '.number_format((float) $inv->due_amount, 2).' due',
    ])->values();
@endphp
<div class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6 space-y-6">
    <form method="POST" action="{{ route('dsrs.collections.store', $dsr) }}"
          class="space-y-5"
          x-data="dsrCollectionForm(@js($collectionInvoiceOptions), @js((string) old('customer_id', request('customer_id', ''))), @js(old('allocations', [])))">
    @csrf
    <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
    <input type="hidden" name="collection_date" value="{{ now()->format('Y-m-d H:i') }}">

    <div class="flex items-center gap-3 border-b border-line pb-4">
        <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
            <x-icon name="payments" class="size-5" />
        </div>
        <div>
            <h2 class="text-base sm:text-lg font-bold text-ink">Record field collection</h2>
            <p class="text-xs text-muted">Select retailer, allocate across open field invoices, and save payment.</p>
        </div>
    </div>

    {{-- Retailer --}}
    <div>
        <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
            Retailer <span class="text-danger">*</span>
        </label>
        <select name="customer_id" x-model="selectedCustomerId" @change="customerChanged()" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            <option value="">Select retailer</option>
            @foreach($customers as $customer)
                <option value="{{ $customer->id }}" @selected((string) old('customer_id', request('customer_id', '')) === (string) $customer->id)>{{ $customer->name }}</option>
            @endforeach
        </select>
    </div>

    {{-- Invoice Allocations --}}
    <div class="border-t border-line pt-5 space-y-3">
        <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-semibold uppercase tracking-wider text-ink">Invoice allocations</span>
            <button type="button" @click="add()" :disabled="!selectedCustomerId || allocations.length >= filteredInvoices().length"
                    class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-brand-500/30 bg-brand-500/10 px-3 py-1.5 text-xs font-bold text-brand-500 hover:bg-brand-500/20 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                <x-icon name="plus" class="size-3.5" />
                <span>Add invoice</span>
            </button>
        </div>

        <template x-for="(allocation, index) in allocations" :key="allocation.key">
            <div class="rounded-2xl border border-line bg-soft/35 p-3 space-y-2.5">
                <div class="grid grid-cols-12 items-end gap-3">
                    <div class="col-span-12 sm:col-span-7">
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Outstanding Field Invoice</label>
                        <select class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 disabled:opacity-60"
                                :name="`allocations[${index}][sales_invoice_id]`"
                                x-model="allocation.salesInvoiceId"
                                @change="invoiceChanged(allocation)"
                                :disabled="!selectedCustomerId"
                                required>
                            <option value="" x-text="!selectedCustomerId ? 'Select a retailer first' : (filteredInvoices().length === 0 ? 'No due invoices for this retailer' : 'Select outstanding field invoice')"></option>
                            <template x-for="inv in filteredInvoices()" :key="inv.id">
                                <option :value="String(inv.id)" :disabled="isInvoiceChosenElsewhere(inv.id, index)" x-text="inv.label"></option>
                            </template>
                        </select>
                    </div>
                    <div class="col-span-10 sm:col-span-4">
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Allocated Amount (৳)</label>
                        <input class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 disabled:bg-soft/60 disabled:cursor-not-allowed"
                               :name="`allocations[${index}][amount]`"
                               x-model="allocation.amount"
                               @input="clampAllocation(allocation)"
                               :disabled="!allocation.salesInvoiceId"
                               :max="invoiceById(allocation.salesInvoiceId)?.due_amount ?? null"
                               type="number" min="0.01" step="0.01" placeholder="0.00" required>
                    </div>
                    <div class="col-span-2 sm:col-span-1 flex justify-end pb-0.5">
                        <button type="button" x-show="allocations.length > 1" @click="remove(index)" class="inline-flex size-9 items-center justify-center rounded-xl text-lg text-danger transition hover:bg-danger/10 cursor-pointer" aria-label="Remove allocation">&times;</button>
                    </div>
                </div>
                <template x-if="invoiceById(allocation.salesInvoiceId)">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 border-t border-line/70 pt-2 text-[11px] text-muted tabular-nums">
                        <span>Invoice Total: <strong class="text-ink" x-text="`৳${formatAmount(invoiceById(allocation.salesInvoiceId).grand_total)}`"></strong></span>
                        <span>Cleared So Far: <strong class="text-success" x-text="`৳${formatAmount(rowClearedTotal(allocation))}`"></strong></span>
                        <span>Remaining Due: <strong class="text-danger" x-text="`৳${formatAmount(rowRemainingDue(allocation))}`"></strong></span>
                    </div>
                </template>
            </div>
        </template>
    </div>

    {{-- Payment Summary --}}
    <div class="grid gap-4 border-t border-line pt-5 sm:grid-cols-3">
        <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Total collection (৳) <span class="text-danger">*</span>
            </label>
            <input name="amount" type="number" min="0.01" step="0.01" :value="totalCollectionValue()" readonly tabindex="-1" required
                   class="w-full rounded-xl border border-line bg-soft/70 px-3.5 py-2.5 text-sm font-bold text-ink shadow-2xs tabular-nums cursor-not-allowed focus:outline-hidden">
            <template x-if="totalInvoicedAcrossSelected() > 0">
                <p class="mt-1.5 text-[11px] text-muted tabular-nums">
                    Total Inv: <strong class="text-ink" x-text="`৳${formatAmount(totalInvoicedAcrossSelected())}`"></strong>
                    · Cleared: <strong class="text-success" x-text="`৳${formatAmount(totalClearedAcrossSelected())}`"></strong>
                    · Due: <strong class="text-danger" x-text="`৳${formatAmount(totalRemainingDueAcrossSelected())}`"></strong>
                </p>
            </template>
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
            <button type="submit" :disabled="totalCollection() <= 0" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                <x-icon name="check" class="size-4" />
                <span>Save field collection</span>
            </button>
        </div>
    </form>

    {{-- Recent Due Collections Track --}}
    <div class="border-t border-line pt-5 space-y-3">
        <div class="flex items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-bold text-ink">Recent Due Collections</h3>
                <p class="text-xs text-muted">Track every collection and which invoice due was cleared.</p>
            </div>
            <a href="{{ route('dsrs.ledger', ['dsr' => $dsr, 'tab' => 'collections']) }}" class="text-xs font-semibold text-brand-500 hover:underline">Full ledger &rarr;</a>
        </div>

        <div class="divide-y divide-line text-sm">
            @forelse(($collections ?? collect()) as $collection)
                <div class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-semibold text-ink tabular-nums">{{ $collection->collection_no }}</span>
                            <span class="text-xs text-muted">· {{ $collection->customer?->name ?? 'Retailer' }}</span>
                            <span class="text-xs text-muted tabular-nums">· {{ $collection->collection_date?->format('d/m/Y H:i') }}</span>
                        </div>
                        @if($collection->allocations->isNotEmpty())
                            <div class="flex flex-wrap items-center gap-1.5 text-xs">
                                @foreach($collection->allocations as $allocation)
                                    @php $allocInv = $allocation->salesInvoice; @endphp
                                    @if($allocInv)
                                        <span class="inline-flex items-center gap-1.5">
                                            <a href="{{ route('dsrs.invoices.show', [$dsr, $allocInv]) }}"
                                               class="inline-flex items-center gap-1 rounded-lg border border-line bg-soft/60 px-2 py-0.5 text-[11px] tabular-nums hover:border-brand-500/40 hover:bg-brand-500/5 transition-colors">
                                                <span class="font-semibold text-brand-500 underline-offset-2 hover:underline">{{ $allocInv->invoice_no }}</span>
                                                <span class="text-muted">@bdt($allocation->amount)</span>
                                                @if((float) $allocInv->due_amount <= 0)
                                                    <span class="font-bold text-success">· Cleared</span>
                                                @else
                                                    <span class="font-semibold text-warning">· Due @bdt($allocInv->due_amount)</span>
                                                @endif
                                            </a>
                                            <a href="{{ route('dsrs.invoices.print', [$dsr, $allocInv]) }}" target="_blank"
                                               class="inline-flex items-center rounded-lg border border-line bg-surface px-2 py-0.5 text-[11px] font-semibold text-muted hover:text-brand-500 hover:border-brand-500/40 transition-colors">
                                                Print
                                            </a>
                                        </span>
                                    @endif
                                @endforeach
                            </div>
                        @endif
                    </div>
                    <div class="shrink-0 flex items-center gap-2.5">
                        <span class="font-bold text-success tabular-nums">@bdt($collection->amount)</span>
                        <span class="inline-flex rounded-full bg-soft px-2.5 py-0.5 text-xs font-semibold text-ink">{{ $collection->method->label() }}</span>
                    </div>
                </div>
            @empty
                <p class="py-5 text-center text-xs text-muted">No due collections recorded yet.</p>
            @endforelse
        </div>
    </div>
</div>
