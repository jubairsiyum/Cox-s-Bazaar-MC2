@php
    $collectionMethods = collect(\App\Enums\PaymentMethod::options())
        ->reject(fn ($label, $key) => $key === \App\Enums\PaymentMethod::Due->value)
        ->all();
@endphp

<div x-data="collectDueModal()"
     @open-collect-due.window="openModal($event.detail)"
     @keydown.escape.window="if (open) closeModal()"
     x-show="open"
     x-cloak
     class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6"
     role="dialog"
     aria-modal="true"
     aria-labelledby="collect-due-modal-title">

    {{-- High-contrast Backdrop --}}
    <div x-show="open"
         x-transition:enter="ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         @click="closeModal()"
         class="fixed inset-0 bg-black/60 backdrop-blur-sm"></div>

    {{-- Modal Panel --}}
    <div x-show="open"
         x-transition:enter="ease-out duration-200"
         x-transition:enter-start="opacity-0 translate-y-3 sm:scale-95"
         x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
         x-transition:leave="ease-in duration-150"
         x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
         x-transition:leave-end="opacity-0 translate-y-2 sm:scale-95"
         @click.stop
         class="relative w-full max-w-xl rounded-3xl border border-line bg-surface shadow-2xl overflow-hidden flex flex-col max-h-[92vh]">

        {{-- Header --}}
        <div class="flex items-start justify-between gap-3 px-5 sm:px-6 py-4 border-b border-line bg-surface">
            <div class="flex items-center gap-3 min-w-0">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-warning/15 text-warning ring-1 ring-warning/25">
                    <x-icon name="wallet" class="size-5" />
                </div>
                <div class="min-w-0">
                    <h3 id="collect-due-modal-title" class="text-base sm:text-lg font-bold text-ink">
                        Collect Due Payment
                    </h3>
                    <p class="text-xs text-muted mt-0.5 truncate">
                        Record payment directly against <span class="font-semibold text-ink tabular-nums" x-text="invoiceNo"></span>
                    </p>
                </div>
            </div>
            <button type="button"
                    @click="closeModal()"
                    :disabled="submitting"
                    class="flex size-8 shrink-0 items-center justify-center rounded-xl text-muted hover:text-ink hover:bg-soft transition-colors cursor-pointer disabled:opacity-40"
                    aria-label="Close modal">
                <x-svg.x class="size-4" />
            </button>
        </div>

        {{-- Form --}}
        <form method="POST" action="{{ route('customer-collections.store') }}" @submit="handleSubmit($event)" class="flex flex-col flex-1 min-h-0">
            @csrf
            <input type="hidden" name="return_back" value="1">
            <input type="hidden" name="submission_key" :value="submissionKey">
            <input type="hidden" name="customer_id" :value="customerId">
            <input type="hidden" name="location_id" :value="locationId">
            <input type="hidden" name="allocations[0][sales_invoice_id]" :value="invoiceId">
            <input type="hidden" name="allocations[0][amount]" :value="formattedAmount">

            <div class="px-5 sm:px-6 py-4 space-y-4 overflow-y-auto custom-scrollbar">
                {{-- Customer + Locked Branch + Invoice Summary --}}
                <div class="rounded-2xl border border-line bg-soft/60 p-4 space-y-3">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-brand-500/15 text-brand-500 font-extrabold text-sm"
                                 x-text="(customerName || 'C').charAt(0).toUpperCase()"></div>
                            <div class="min-w-0">
                                <p class="text-sm font-bold text-ink" x-text="customerName || 'Customer'"></p>
                                <p class="text-xs text-muted tabular-nums" x-text="customerMobile || invoiceNo"></p>
                            </div>
                        </div>

                        {{-- Locked Branch Pill --}}
                        <div class="inline-flex items-center gap-1.5 rounded-xl border border-brand-500/25 bg-brand-500/10 px-3 py-1.5 text-xs shrink-0"
                             title="Branch is automatically locked to the invoice's branch">
                            <svg class="size-3.5 text-brand-500 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                            <span class="text-muted">Branch:</span>
                            <span class="font-bold text-ink" x-text="locationName || 'Locked'"></span>
                        </div>
                    </div>

                    <div class="grid grid-cols-3 gap-2.5 pt-3 border-t border-line/80">
                        <div class="rounded-xl bg-surface px-3 py-2 border border-line/60">
                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-muted">Invoice Total</span>
                            <span class="block text-sm font-bold text-ink tabular-nums mt-0.5" x-text="formatMoney(grandTotal)"></span>
                        </div>
                        <div class="rounded-xl bg-surface px-3 py-2 border border-line/60">
                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-muted">Already Paid</span>
                            <span class="block text-sm font-bold text-success tabular-nums mt-0.5" x-text="formatMoney(paidAmount)"></span>
                        </div>
                        <div class="rounded-xl bg-danger/5 px-3 py-2 border border-danger/20">
                            <span class="block text-[10px] font-semibold uppercase tracking-wider text-danger">Current Due</span>
                            <span class="block text-sm font-extrabold text-danger tabular-nums mt-0.5" x-text="formatMoney(dueAmount)"></span>
                        </div>
                    </div>
                </div>

                {{-- Collection Amount + Quick Fill --}}
                <div>
                    <div class="flex items-center justify-between gap-2 mb-1.5">
                        <label for="cdm_amount" class="block text-xs font-semibold uppercase tracking-wider text-ink">
                            Amount Collecting Now<span class="text-danger">*</span>
                        </label>
                        <div class="flex items-center gap-1.5">
                            <button type="button" @click="setAmount(dueAmount)"
                                    class="rounded-lg border border-brand-500/30 bg-brand-500/10 px-2.5 py-0.5 text-[11px] font-semibold text-brand-500 hover:bg-brand-500/15 transition-colors cursor-pointer">
                                Full Due
                            </button>
                            <button type="button" @click="setAmount(Math.round((dueAmount / 2) * 100) / 100)"
                                    class="rounded-lg border border-line bg-soft px-2.5 py-0.5 text-[11px] font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors cursor-pointer">
                                50%
                            </button>
                        </div>
                    </div>
                    <div class="relative flex items-center">
                        <span class="absolute left-3.5 text-sm font-bold text-muted pointer-events-none">৳</span>
                        <input type="number"
                               id="cdm_amount"
                               name="amount"
                               step="0.01"
                               min="0.01"
                               :max="dueAmount"
                               required
                               x-model="amount"
                               @input="errorMessage = ''"
                               class="w-full rounded-xl border border-line bg-surface pl-8 pr-4 py-2.5 text-base font-extrabold text-ink tabular-nums shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                    </div>

                    {{-- Live Remaining Balance Preview --}}
                    <div class="mt-2 flex items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold"
                         :class="remainingAfter <= 0.009 ? 'bg-success/10 text-success border border-success/20' : 'bg-warning/10 text-warning border border-warning/20'">
                        <span x-text="remainingAfter <= 0.009 ? 'Status after payment: Paid in Full' : 'Remaining due after payment'"></span>
                        <span class="tabular-nums font-bold" x-text="formatMoney(remainingAfter)"></span>
                    </div>
                </div>

                {{-- Payment Method & Collection Date --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="cdm_method" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                            Payment Method<span class="text-danger">*</span>
                        </label>
                        <select id="cdm_method"
                                name="method"
                                required
                                x-model="method"
                                @change="onMethodChange()"
                                class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm font-medium text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                            @foreach($collectionMethods as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="cdm_date" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                            Payment Date<span class="text-danger">*</span>
                        </label>
                        <input type="datetime-local"
                               id="cdm_date"
                               name="collection_date"
                               required
                               x-model="collectionDate"
                               class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                    </div>
                </div>

                {{-- Improved Reference Dropdown + Smart Reference Input --}}
                <div>
                    <div class="flex items-center justify-between gap-2 mb-1.5">
                        <label for="cdm_reference_no" class="block text-xs font-semibold uppercase tracking-wider text-ink">
                            Payment Reference / TrxID
                        </label>
                        <button type="button"
                                @click="generateReference()"
                                class="inline-flex items-center gap-1 rounded-lg border border-line bg-soft px-2.5 py-0.5 text-[11px] font-semibold text-brand-500 hover:border-brand-500 transition-colors cursor-pointer">
                            <span>Auto-Generate</span>
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                        <div class="sm:col-span-5">
                            <select x-ref="refPresetSelect"
                                    x-model="refPreset"
                                    @change="applyRefPreset()"
                                    aria-label="Reference Type"
                                    class="w-full rounded-xl border border-line bg-soft/50 px-3 py-2.5 text-xs font-semibold text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20 transition-all">
                                <option value="">Reference Type...</option>
                                <option value="CASH">Cash Receipt (CASH-)</option>
                                <option value="BKASH">bKash TrxID (BKASH-)</option>
                                <option value="NAGAD">Nagad TrxID (NAGAD-)</option>
                                <option value="ROCKET">Rocket TrxID (ROCKET-)</option>
                                <option value="BANK">Bank Deposit (BANK-)</option>
                                <option value="CHQ">Cheque No (CHQ-)</option>
                                <option value="CARD">Card Auth (CARD-)</option>
                            </select>
                        </div>
                        <div class="sm:col-span-7">
                            <input type="text"
                                   id="cdm_reference_no"
                                   name="reference_no"
                                   maxlength="100"
                                   x-model="referenceNo"
                                   :placeholder="referencePlaceholder"
                                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                        </div>
                    </div>
                </div>

                {{-- Note --}}
                <div>
                    <label for="cdm_note" class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Note <span class="text-muted font-normal normal-case">(Optional)</span>
                    </label>
                    <input type="text"
                           id="cdm_note"
                           name="note"
                           maxlength="1000"
                           x-model="note"
                           placeholder="e.g. Second installment collected at counter"
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                </div>

                <p x-show="errorMessage" x-cloak x-text="errorMessage"
                   class="rounded-xl border border-danger/30 bg-danger/10 px-3.5 py-2.5 text-xs font-semibold text-danger"></p>
            </div>

            {{-- Footer --}}
            <div class="flex items-center justify-end gap-2.5 px-5 sm:px-6 py-4 border-t border-line bg-canvas/30">
                <button type="button"
                        @click="closeModal()"
                        :disabled="submitting"
                        class="btn-scale inline-flex items-center justify-center rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink hover:bg-soft transition-colors cursor-pointer disabled:opacity-40">
                    Cancel
                </button>
                <button type="submit"
                        :disabled="submitting"
                        class="btn-scale inline-flex items-center justify-center gap-2 rounded-2xl bg-brand-500 hover:bg-brand-600 px-5 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm transition-colors cursor-pointer disabled:opacity-50">
                    <x-icon name="check" class="size-4" />
                    <span x-text="submitting ? 'Recording...' : 'Confirm & Collect Payment'"></span>
                </button>
            </div>
        </form>
    </div>
</div>

@once
<script>
function collectDueModal() {
    return {
        open: false,
        submitting: false,
        errorMessage: '',
        submissionKey: '',
        invoiceId: null,
        invoiceNo: '',
        customerId: null,
        customerName: '',
        customerMobile: '',
        locationId: null,
        locationName: '',
        grandTotal: 0,
        paidAmount: 0,
        dueAmount: 0,
        amount: '',
        method: 'cash',
        collectionDate: '',
        refPreset: '',
        referenceNo: '',
        note: '',

        openModal(detail) {
            this.invoiceId = detail.invoiceId;
            this.invoiceNo = detail.invoiceNo || '';
            this.customerId = detail.customerId;
            this.customerName = detail.customerName || 'Customer';
            this.customerMobile = detail.customerMobile || '';
            this.locationId = detail.locationId;
            this.locationName = detail.locationName || 'Assigned Branch';
            this.grandTotal = parseFloat(detail.grandTotal) || 0;
            this.paidAmount = parseFloat(detail.paidAmount) || 0;
            this.dueAmount = Math.max(0, Math.round((parseFloat(detail.dueAmount) || 0) * 100) / 100);
            this.amount = this.dueAmount.toFixed(2);
            this.method = 'cash';
            this.refPreset = 'CASH';
            this.referenceNo = '';
            this.note = '';
            this.errorMessage = '';
            this.submitting = false;
            this.submissionKey = (typeof crypto !== 'undefined' && crypto.randomUUID)
                ? crypto.randomUUID()
                : 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, c => {
                    const r = Math.random() * 16 | 0;
                    return (c === 'x' ? r : (r & 0x3 | 0x8)).toString(16);
                });

            const now = new Date();
            const pad = n => String(n).padStart(2, '0');
            this.collectionDate = `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}T${pad(now.getHours())}:${pad(now.getMinutes())}`;
            this.open = true;

            this.$nextTick(() => {
                document.getElementById('cdm_amount')?.focus();
            });
        },

        closeModal() {
            if (this.submitting) return;
            this.open = false;
        },

        setAmount(val) {
            const clamped = Math.min(this.dueAmount, Math.max(0.01, parseFloat(val) || 0));
            this.amount = clamped.toFixed(2);
            this.errorMessage = '';
        },

        onMethodChange() {
            const map = {
                cash: 'CASH',
                bkash: 'BKASH',
                nagad: 'NAGAD',
                rocket: 'ROCKET',
                bank: 'BANK',
                cheque: 'CHQ',
                card: 'CARD',
            };
            this.refPreset = map[this.method] || '';
            this.$nextTick(() => {
                this.$refs.refPresetSelect?.dispatchEvent(new Event('change', { bubbles: true }));
            });
        },

        applyRefPreset() {
            if (!this.refPreset) return;
            const current = (this.referenceNo || '').trim();
            if (!current || /^(CASH|BKASH|NAGAD|ROCKET|BANK|CHQ|CARD)-$/i.test(current)) {
                this.referenceNo = `${this.refPreset}-`;
                this.$nextTick(() => document.getElementById('cdm_reference_no')?.focus());
            }
        },

        generateReference() {
            const prefix = this.refPreset || 'PAY';
            const now = new Date();
            const stamp = `${now.getFullYear()}${String(now.getMonth() + 1).padStart(2, '0')}${String(now.getDate()).padStart(2, '0')}`;
            const suffix = Math.random().toString(36).substring(2, 6).toUpperCase();
            this.referenceNo = `${prefix}-${stamp}-${suffix}`;
        },

        get referencePlaceholder() {
            const placeholders = {
                CASH: 'e.g. CASH-20261215-A1B2',
                BKASH: 'e.g. bKash TrxID (9H3K2L...)',
                NAGAD: 'e.g. Nagad TrxID',
                ROCKET: 'e.g. Rocket TrxID',
                BANK: 'e.g. Deposit slip / transfer ref',
                CHQ: 'e.g. Cheque number',
                CARD: 'e.g. POS approval code',
            };
            return placeholders[this.refPreset] || 'Optional TrxID / receipt / cheque ref';
        },

        get numericAmount() {
            return Math.max(0, Math.round((parseFloat(this.amount) || 0) * 100) / 100);
        },

        get formattedAmount() {
            return this.numericAmount.toFixed(2);
        },

        get remainingAfter() {
            return Math.max(0, Math.round((this.dueAmount - this.numericAmount) * 100) / 100);
        },

        formatMoney(value) {
            if (typeof window.formatBDT === 'function') {
                return window.formatBDT(value);
            }
            return '৳' + (parseFloat(value) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        },

        handleSubmit(event) {
            if (this.submitting) {
                event.preventDefault();
                return;
            }
            if (this.numericAmount < 0.01) {
                event.preventDefault();
                this.errorMessage = 'Please enter a valid payment amount greater than ৳0.00.';
                return;
            }
            if (this.numericAmount > this.dueAmount + 0.01) {
                event.preventDefault();
                this.errorMessage = `Amount cannot exceed the current due of ${this.formatMoney(this.dueAmount)}.`;
                return;
            }
            this.submitting = true;
        },
    };
}
</script>
@endonce
