@extends('layouts.app')

@section('title', ($dsr->user?->name ?? $dsr->dsr_no) . ' — My Workspace')
@section('page_title', 'My Workspace')

@section('content')
@php
    $repType = strtoupper($dsr->representative_type ?? 'dsr');
    $canSale = auth()->user()->can('dsr-sales.manage');
    $canIssueStock = ($dsr->isDsr() || $dsr->isSr()) && auth()->user()->can('dsr-stock.manage');
    $canHandStock = $dsr->isDsr() || $dsr->isSr();
    $canDeposit = ($dsr->isDsr() || $dsr->isSr()) && (auth()->user()->can('dsr-deposits.submit') || auth()->user()->can('dsr-settlements.manage'));
    $defaultTab = $canSale ? 'sale' : ($canIssueStock ? 'stock' : ($canHandStock ? 'hand_stock' : 'deposit'));
    $allowedTabs = array_values(array_filter([
        $canSale ? 'sale' : null,
        $canSale ? 'collection' : null,
        $canSale ? 'retailer' : null,
        $canHandStock ? 'hand_stock' : null,
        $canIssueStock ? 'stock' : null,
        $canDeposit ? 'deposit' : null,
    ]));
    $activeWorkspaceTab = isset($initialSection) && in_array($initialSection, $allowedTabs, true)
        ? $initialSection
        : $defaultTab;
    $activeLedgerTab = request('tab') === 'collections' || request()->has('collection_page') || ($initialLedgerTab ?? null) === 'collections'
        ? 'collections'
        : (request('tab') === 'movements' ? 'movements' : 'sales');
    $sectionRoutes = [
        'sale' => route('dsrs.ledger', ['dsr' => $dsr, 'section' => 'sale'], false),
        'collection' => route('dsrs.ledger', ['dsr' => $dsr, 'section' => 'collection'], false),
        'retailer' => route('dsrs.ledger', ['dsr' => $dsr, 'section' => 'retailer'], false),
        'hand_stock' => route('dsrs.ledger', ['dsr' => $dsr, 'section' => 'hand-stock'], false),
        'stock' => route('dsrs.ledger', ['dsr' => $dsr, 'section' => 'stock'], false),
        'deposit' => route('dsrs.ledger', ['dsr' => $dsr, 'section' => 'deposit'], false),
    ];
    $collectionInvoiceOptions = $collectionInvoices->map(fn ($inv) => [
        'id' => $inv->id,
        'customer_id' => $inv->customer_id,
        'grand_total' => (float) $inv->grand_total,
        'paid_amount' => (float) $inv->paid_amount,
        'due_amount' => (float) $inv->due_amount,
        'label' => $inv->invoice_no.' — '.number_format((float) $inv->due_amount, 2).' due',
    ])->values();
@endphp
<div class="space-y-6"
     x-data="{
        activeTab: '{{ $activeWorkspaceTab }}',
        ledgerTab: '{{ $activeLedgerTab }}',
        sectionRoutes: @js($sectionRoutes),
        syncUrl(tab = this.activeTab, ledger = this.ledgerTab) {
            const base = this.sectionRoutes[tab];
            if (!base) return;
            const url = new URL(base, window.location.origin);
            const currentParams = new URLSearchParams(window.location.search);
            currentParams.forEach((value, key) => url.searchParams.set(key, value));
            if (ledger === 'sales') {
                url.searchParams.delete('tab');
            } else {
                url.searchParams.set('tab', ledger);
            }
            window.history.replaceState({}, '', url.pathname + url.search);
        },
        setActiveTab(tab) {
            this.activeTab = tab;
            this.syncUrl(tab, this.ledgerTab);
        },
        setLedgerTab(tab) {
            this.ledgerTab = tab;
            this.syncUrl(this.activeTab, tab);
        },
        init() {
            const hash = window.location.hash;
            if (!@js(filled($initialSection ?? null))) {
                if (hash === '#stock-actions') this.setActiveTab('stock');
                else if (hash === '#hand-stock') this.setActiveTab('hand_stock');
                else if (hash === '#retailer-onboarding') this.setActiveTab('retailer');
                else if (hash === '#cash-actions') this.setActiveTab('deposit');
            }
        }
     }">
    {{-- Clean Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <div class="flex items-center gap-3 flex-wrap">
                <x-avatar :name="$dsr->user?->name ?? 'Rep'" size="md" />
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">
                    {{ $dsr->user?->name }} — {{ $dsr->dsr_no }}
                </h1>
                <span class="inline-flex items-center rounded-full bg-brand-500/10 px-3 py-1 text-xs font-bold uppercase tracking-wider text-brand-500 ring-1 ring-brand-500/20">
                    {{ $repType }}
                </span>
                <span class="inline-flex items-center rounded-full bg-soft px-3 py-1 text-xs font-semibold text-muted ring-1 ring-line">
                    {{ $dsr->settlement_frequency_label }} settlement
                </span>
            </div>
            @if($dsr->territory)
                <p class="mt-1 text-xs sm:text-sm text-muted">
                    Territory: <strong class="text-ink">{{ $dsr->territory }}</strong>
                </p>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            <a href="{{ route('dsrs.index') }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors">
                <x-svg.arrow-left class="size-4 text-muted" />
                <span>Dashboard</span>
            </a>
            <a href="{{ route('dsrs.settlement', $dsr) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                <x-icon name="taxes" class="size-4" />
                <span>Settlement</span>
            </a>
        </div>
    </div>

    {{-- Alerts --}}
    @if(session('success'))
        <div x-data="{ show: true }" x-show="show" class="flex items-center justify-between gap-3 rounded-2xl border border-success/30 bg-success/10 px-4 py-3.5 text-sm font-medium text-success">
            <div class="flex items-center gap-2.5"><x-icon name="check" class="size-4 shrink-0" /><span>{{ session('success') }}</span></div>
            <button type="button" @click="show = false" class="cursor-pointer" aria-label="Dismiss">&times;</button>
        </div>
    @endif
    @if(session('error'))
        <div x-data="{ show: true }" x-show="show" class="flex items-center justify-between gap-3 rounded-2xl border border-danger/30 bg-danger/10 px-4 py-3.5 text-sm font-medium text-danger">
            <div class="flex items-center gap-2.5"><x-icon name="alert-triangle" class="size-4 shrink-0" /><span>{{ session('error') }}</span></div>
            <button type="button" @click="show = false" class="cursor-pointer" aria-label="Dismiss">&times;</button>
        </div>
    @endif
    @if($errors->any())
        <div class="rounded-2xl border border-danger/30 bg-danger/10 p-4 text-sm text-danger">
            <strong class="font-bold">Please correct the highlighted operation:</strong>
            <ul class="mt-1 list-disc list-inside space-y-0.5 text-xs sm:text-sm">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @if(!($canOperate ?? true))
        <div class="rounded-2xl border border-danger/30 bg-danger/10 p-4 text-sm text-danger flex items-start gap-3">
            <x-icon name="alert-triangle" class="size-5 shrink-0 mt-0.5" />
            <div>
                <strong class="font-bold">This representative is inactive.</strong>
                <p class="mt-0.5 text-xs sm:text-sm">No operations can be performed until this profile is reactivated by administration.</p>
            </div>
        </div>
    @endif

    {{-- Card 1: Unified Field Action Workspace --}}
    @if($canSale || $canIssueStock || $canHandStock || $canDeposit)
        <section class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
            {{-- Tab Bar --}}
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line bg-soft/40 px-4 py-3 sm:px-6" role="tablist" aria-label="Workspace actions">
                <div class="flex flex-wrap items-center gap-1.5">
                    @if($canSale)
                        <button type="button" @click="setActiveTab('sale')"
                                :class="activeTab === 'sale' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:bg-surface hover:text-ink'"
                                class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer">
                            <x-icon name="cart" class="size-4" />
                            <span>Record Sale</span>
                        </button>
                        <button type="button" @click="setActiveTab('collection')"
                                :class="activeTab === 'collection' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:bg-surface hover:text-ink'"
                                class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer">
                            <x-icon name="payments" class="size-4" />
                            <span>Collection</span>
                        </button>
                        <button type="button" @click="setActiveTab('retailer')"
                                :class="activeTab === 'retailer' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:bg-surface hover:text-ink'"
                                class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer">
                            <x-icon name="store" class="size-4" />
                            <span>New Retailer</span>
                        </button>
                    @endif
                    @if($canHandStock)
                        <button type="button" @click="setActiveTab('hand_stock')"
                                :class="activeTab === 'hand_stock' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:bg-surface hover:text-ink'"
                                class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer">
                            <x-icon name="box" class="size-4" />
                            <span>Hand Stock</span>
                            <span class="rounded-full bg-surface/20 px-1.5 py-0.5 text-[10px] font-bold tabular-nums leading-none">{{ number_format((int) $stock->sum('quantity')) }}</span>
                        </button>
                    @endif
                    @if($canIssueStock)
                        <button type="button" @click="setActiveTab('stock')"
                                :class="activeTab === 'stock' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:bg-surface hover:text-ink'"
                                class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer">
                            <x-icon name="truck" class="size-4" />
                            <span>Issue Stock</span>
                        </button>
                    @endif
                    @if($canDeposit)
                        <button type="button" @click="setActiveTab('deposit')"
                                :class="activeTab === 'deposit' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:bg-surface hover:text-ink'"
                                class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer">
                            <x-icon name="wallet" class="size-4" />
                            <span>Office Deposit</span>
                        </button>
                    @endif
                </div>

                @if(($incomingTransfers ?? collect())->isNotEmpty())
                    <a href="{{ route('dsrs.stock-transfers', $dsr) }}"
                       class="inline-flex items-center gap-1.5 rounded-xl bg-warning/15 px-3 py-1.5 text-xs font-bold text-warning ring-1 ring-warning/25 hover:bg-warning/25 transition-colors">
                        <x-icon name="truck" class="size-3.5" />
                        <span>{{ $incomingTransfers->count() }} incoming</span>
                    </a>
                @endif
            </div>

            <div class="p-5 sm:p-6">
                {{-- Tab 1: Record Sale --}}
                @if($canSale)
                    <form x-show="activeTab === 'sale'" x-cloak method="POST" action="{{ route('dsrs.sales.store', $dsr) }}" class="space-y-5"
                          x-data="dsrSaleForm(@js($units->mapWithKeys(fn ($unit) => [$unit->id => $unit->representative_available ?? 0])->all()))"
                          x-init="selectedCustomerId = @js((string) old('customer_id', request('customer_id', ''))); provisionalCustomers = @js($customers->filter(fn($c) => $c->is_provisional)->pluck('id')->toArray())">
                        @csrf
                        <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
                        <input type="hidden" name="invoice_date" value="{{ now()->format('Y-m-d H:i') }}">

                        <div>
                            <h2 class="text-base sm:text-lg font-bold text-ink">Record field sale</h2>
                            <p class="text-xs text-muted">Provisional retailers must pay their first transaction in full.</p>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                Retailer <span class="text-danger">*</span>
                            </label>
                            <select name="customer_id" x-model="selectedCustomerId" required :disabled="!@js($canOperate ?? true)" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all disabled:opacity-60">
                                <option value="">Select retailer</option>
                                @foreach($customers as $customer)
                                    <option value="{{ $customer->id }}" @selected((string) old('customer_id', request('customer_id', '')) === (string) $customer->id)>{{ $customer->name }}{{ $customer->is_provisional ? ' (Provisional — full payment required)' : '' }}</option>
                                @endforeach
                            </select>
                            @if($customers->isEmpty())
                                <p class="mt-2 text-xs text-muted">
                                    No retailers found. <button type="button" @click="activeTab = 'retailer'" class="font-semibold text-brand-500 hover:underline cursor-pointer">Create New Retailer</button>.
                                </p>
                            @endif
                            <div x-show="selectedCustomerId && provisionalCustomers.includes(Number(selectedCustomerId))" x-cloak
                                 class="mt-2 rounded-xl border border-warning/30 bg-warning/10 px-3 py-2 text-xs text-warning">
                                <strong>Provisional Retailer:</strong> Full payment is required on this first transaction.
                            </div>
                        </div>

                        <div class="border-t border-line pt-5 space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-semibold uppercase tracking-wider text-ink">Products Sold</span>
                                <button type="button" @click="add()" class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-brand-500/30 bg-brand-500/10 px-3 py-1.5 text-xs font-bold text-brand-500 hover:bg-brand-500/20 transition-colors cursor-pointer">
                                    <x-icon name="plus" class="size-3.5" />
                                    <span>Add product line</span>
                                </button>
                            </div>

                            <template x-for="(item, index) in items" :key="item.key">
                                <div class="grid grid-cols-12 items-start gap-3 rounded-2xl border border-line bg-soft/35 p-3">
                                    <div class="col-span-12 sm:col-span-5">
                                        <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Product</label>
                                        <select class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`items[${index}][unit_id]`" x-model="item.unitId" required>
                                            <option value="">Select product</option>
                                            @foreach($units as $unit)
                                                <option value="{{ $unit->id }}">{{ $unit->displayName() }} · {{ $unit->representative_available ?? 0 }} available</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-span-4 sm:col-span-2">
                                        <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Qty</label>
                                        <input class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20"
                                               :class="item.unitId && item.quantity > availability(item.unitId) ? 'border-danger bg-danger/5' : ''"
                                               :name="`items[${index}][quantity]`" x-model.number="item.quantity" type="number" min="1" :max="availability(item.unitId)" placeholder="1" required>
                                        <p class="mt-1 text-[11px] text-danger font-semibold" x-show="item.unitId && item.quantity > availability(item.unitId)" x-cloak>Exceeds stock!</p>
                                    </div>
                                    <div class="col-span-4 sm:col-span-3">
                                        <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Price (৳)</label>
                                        <input class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`items[${index}][unit_price]`" x-model.number="item.unitPrice" type="number" min="0" step="0.01" placeholder="0.00" required>
                                    </div>
                                    <div class="col-span-4 sm:col-span-2">
                                        <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Discount</label>
                                        <input class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`items[${index}][discount]`" x-model.number="item.discount" type="number" min="0" step="0.01" placeholder="0.00">
                                    </div>
                                    <div class="col-span-12 flex items-center justify-between text-xs" x-show="items.length > 1 || item.unitId">
                                        <span class="text-muted" x-show="item.unitId">In hand stock: <strong class="text-ink tabular-nums" x-text="availability(item.unitId)"></strong></span>
                                        <button type="button" x-show="items.length > 1" @click="remove(index)" class="text-danger font-semibold hover:underline cursor-pointer">Remove line</button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="grid gap-4 border-t border-line pt-5 sm:grid-cols-3">
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Initial Payment (৳)</label>
                                <input name="paid_amount" type="number" min="0" step="0.01" placeholder="0.00"
                                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Payment Method</label>
                                <select name="initial_payment_method" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                                    @foreach(\App\Enums\PaymentMethod::cases() as $method)
                                        <option value="{{ $method->value }}">{{ $method->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Visit Note</label>
                                <input name="note" type="text" placeholder="Optional note"
                                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                            </div>
                        </div>

                        <div class="flex flex-col gap-3 border-t border-line pt-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="text-sm">
                                <span class="text-muted">Estimated Total:</span>
                                <strong class="ml-1.5 text-lg font-bold text-brand-500 tabular-nums" x-text="formatBDT(total())"></strong>
                            </div>
                            <button type="submit" :disabled="items.some(item => item.unitId && item.quantity > availability(item.unitId)) || !@js($canOperate ?? true)"
                                    class="btn-scale inline-flex items-center justify-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                                <x-icon name="check" class="size-4" />
                                <span>Post field sale</span>
                            </button>
                        </div>
                    </form>

                    {{-- Tab 2: Record Collection --}}
                    <form x-show="activeTab === 'collection'" x-cloak method="POST" action="{{ route('dsrs.collections.store', $dsr) }}" class="space-y-5"
                          x-data="dsrCollectionForm(@js($collectionInvoiceOptions), @js((string) old('customer_id', request('customer_id', ''))), @js(old('allocations', [])))">
                        @csrf
                        <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
                        <input type="hidden" name="collection_date" value="{{ now()->format('Y-m-d H:i') }}">

                        <div>
                            <h2 class="text-base sm:text-lg font-bold text-ink">Record field collection</h2>
                            <p class="text-xs text-muted">Select retailer, allocate payments against open field invoices, and save.</p>
                        </div>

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

                        <div class="border-t border-line pt-5 space-y-3">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-semibold uppercase tracking-wider text-ink">Invoice Allocations</span>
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
                                                <option value="" x-text="!selectedCustomerId ? 'Select a retailer first' : (filteredInvoices().length === 0 ? 'No due invoices for this retailer' : 'Select outstanding invoice')"></option>
                                                <template x-for="inv in filteredInvoices()" :key="inv.id">
                                                    <option :value="String(inv.id)" :disabled="isInvoiceChosenElsewhere(inv.id, index)" x-text="inv.label"></option>
                                                </template>
                                            </select>
                                        </div>
                                        <div class="col-span-10 sm:col-span-4">
                                            <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Allocated Amount (৳)</label>
                                            <input class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 disabled:bg-soft/60 disabled:cursor-not-allowed"
                                                   :name="`allocations[${index}][amount]`"
                                                   x-model="allocation.amount"
                                                   @input="clampAllocation(allocation)"
                                                   :disabled="!allocation.salesInvoiceId"
                                                   :max="invoiceById(allocation.salesInvoiceId)?.due_amount ?? null"
                                                   type="number" min="0.01" step="0.01" placeholder="0.00" required>
                                        </div>
                                        <div class="col-span-2 sm:col-span-1 flex justify-end pb-0.5">
                                            <button type="button" x-show="allocations.length > 1" @click="remove(index)" class="inline-flex size-9 items-center justify-center rounded-xl text-lg text-danger hover:bg-danger/10 cursor-pointer" aria-label="Remove invoice">&times;</button>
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

                        <div class="grid gap-4 border-t border-line pt-5 sm:grid-cols-3">
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Total Collection (৳) <span class="text-danger">*</span>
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
                                    Payment Method <span class="text-danger">*</span>
                                </label>
                                <select name="method" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                                    @foreach(\App\Enums\PaymentMethod::cases() as $method)
                                        <option value="{{ $method->value }}">{{ $method->label() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Payment Reference
                                </label>
                                <input name="reference_no" placeholder="Receipt or transaction ref" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                            </div>
                        </div>

                        <div class="flex justify-end border-t border-line pt-4">
                            <button type="submit" :disabled="totalCollection() <= 0 || !@js($canOperate ?? true)"
                                    class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                                <x-icon name="check" class="size-4" />
                                <span>Save field collection</span>
                            </button>
                        </div>
                    </form>

                    {{-- Tab 3: New Provisional Retailer --}}
                    <form x-show="activeTab === 'retailer'" x-cloak id="retailer-onboarding" method="POST" action="{{ route('dsrs.customers.quick-create', $dsr) }}" class="space-y-5">
                        @csrf
                        <div>
                            <h2 class="text-base sm:text-lg font-bold text-ink">New retailer encountered</h2>
                            <p class="text-xs text-muted">Creates a provisional retailer. First transaction requires full payment until office verification.</p>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Shop / Retailer Name <span class="text-danger">*</span>
                                </label>
                                <input name="name" placeholder="e.g. Cox Telecom" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Mobile Number <span class="text-danger">*</span>
                                </label>
                                <input name="mobile" type="tel" inputmode="tel" pattern="(?:0|\+?880)1[3-9][0-9]{8}" placeholder="017XXXXXXXX" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Address
                                </label>
                                <input name="address" placeholder="Market, road, or landmark" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Notes from Field Visit
                                </label>
                                <input name="note" placeholder="Owner details or route notes" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                            </div>
                        </div>

                        <div class="flex justify-end border-t border-line pt-4">
                            <button type="submit" :disabled="!@js($canOperate ?? true)"
                                    class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                                <x-icon name="plus" class="size-4" />
                                <span>Create provisional retailer</span>
                            </button>
                        </div>
                    </form>
                @endif

                {{-- Tab 4: Issue Stock to DSR (Admin / Warehouse) --}}
                @if($canIssueStock)
                    <form x-show="activeTab === 'stock'" x-cloak method="POST" action="{{ route('dsrs.issues.store', $dsr) }}" class="space-y-5">
                        @csrf
                        <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
                        <input type="hidden" name="movement" value="issue">

                        <div class="flex items-center justify-between gap-3">
                            <div>
                                <h2 class="text-base sm:text-lg font-bold text-ink">Issue hand stock</h2>
                                <p class="text-xs text-muted">Issues stock from the selected warehouse to this representative.</p>
                            </div>
                            <a href="{{ route('dsrs.stock', $dsr) }}" class="text-xs font-semibold text-brand-500 hover:underline">Full stock ledger &rarr;</a>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-3">
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Product <span class="text-danger">*</span>
                                </label>
                                <select name="unit_id" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                                    <option value="">Select product</option>
                                    @foreach(($issueUnits ?? $units) as $unit)
                                        <option value="{{ $unit->id }}">{{ $unit->displayName() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Quantity <span class="text-danger">*</span>
                                </label>
                                <input name="quantity" type="number" min="1" placeholder="Qty" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Source Warehouse
                                </label>
                                <select name="location_id" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                                    @foreach($locations as $location)
                                        <option value="{{ $location->id }}">{{ $location->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="flex justify-end border-t border-line pt-4">
                            <button type="submit" :disabled="!@js($canOperate ?? true)"
                                    class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                                <x-icon name="plus" class="size-4" />
                                <span>Issue stock to {{ strtoupper($dsr->representative_type ?? 'dsr') }}</span>
                            </button>
                        </div>
                    </form>
                @endif

                {{-- Tab: Hand Stock --}}
                @if($canHandStock)
                    <div x-show="activeTab === 'hand_stock'" x-cloak class="space-y-5">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 class="text-base sm:text-lg font-bold text-ink">{{ $dsr->isDsr() ? 'DSR Hand Stock' : 'SR Assigned Stock' }}</h2>
                                <p class="text-xs text-muted">Held products, IMEIs, and return requests.</p>
                            </div>
                            <a href="{{ route('dsrs.stock', $dsr) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-brand-500 hover:text-brand-600">
                                <span>Open full hand stock</span>
                                <x-icon name="arrow-up-right" class="size-3.5" />
                            </a>
                        </div>

                        <div class="divide-y divide-line text-sm">
                            @forelse($stock as $row)
                                <div class="py-2.5 space-y-1">
                                    <div class="flex items-center justify-between gap-3">
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-ink">{{ $row->unit?->displayName() ?? $row->unit?->product?->displayName() ?? $row->unit?->product?->name }}</p>
                                            <p class="text-xs text-muted tabular-nums">Value: @bdt((float) ($row->value ?? 0))</p>
                                        </div>
                                        <span class="inline-flex items-center rounded-xl bg-soft px-3 py-1 text-xs font-bold text-ink tabular-nums">
                                            {{ number_format((int) $row->quantity) }} {{ $row->unit?->unit ?? 'Pcs' }}
                                        </span>
                                    </div>
                                    @if(($row->held_imeis ?? collect())->isNotEmpty())
                                        <p class="text-[11px] text-muted tabular-nums">
                                            IMEIs: {{ $row->held_imeis->map(fn ($pu) => $pu->imei_1 ?: $pu->imei_2)->filter()->implode(', ') }}
                                        </p>
                                    @endif
                                </div>
                            @empty
                                <p class="py-6 text-center text-xs text-muted">No hand stock currently held.</p>
                            @endforelse
                        </div>

                        @if((auth()->id() === $dsr->user_id || auth()->user()->can('dsr-stock.manage')) && $stock->isNotEmpty())
                            <form method="POST" action="{{ route('dsrs.stock-returns.store', $dsr) }}" class="space-y-4 border-t border-line pt-5" x-data="dsrIssueForm()">
                                @csrf
                                <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
                                <div class="flex items-center justify-between gap-2">
                                    <div>
                                        <h3 class="text-sm font-bold text-ink">Request return to Main Warehouse</h3>
                                        <p class="text-xs text-muted">Stock stays on your ledger until warehouse confirms physical receipt.</p>
                                    </div>
                                    <button type="button" @click="add()" class="inline-flex items-center gap-1 rounded-xl border border-warning/40 bg-warning/10 px-2.5 py-1.5 text-xs font-bold text-warning hover:bg-warning/20 cursor-pointer">
                                        <x-icon name="plus" class="size-3.5" />
                                        <span>Add line</span>
                                    </button>
                                </div>

                                <div class="space-y-2.5">
                                    <template x-for="(item, index) in items" :key="item.key">
                                        <div class="grid gap-2.5 sm:grid-cols-[1fr_130px_auto] items-end">
                                            <select :name="`items[${index}][unit_id]`" required class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden">
                                                <option value="">Select held product</option>
                                                @foreach($stock as $row)
                                                    <option value="{{ $row->unit_id }}">{{ $row->unit?->displayName() ?? $row->unit?->product?->name }} · {{ $row->quantity }} held</option>
                                                @endforeach
                                            </select>
                                            <input :name="`items[${index}][quantity]`" type="number" min="1" required placeholder="Qty" class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden">
                                            <button type="button" x-show="items.length > 1" @click="remove(index)" class="rounded-xl px-2.5 py-2 text-xs font-semibold text-danger hover:bg-danger/10 cursor-pointer">Remove</button>
                                        </div>
                                    </template>
                                </div>

                                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                    <input name="note" placeholder="Optional return note for warehouse" class="w-full sm:flex-1 rounded-xl border border-line bg-surface px-3 py-2 text-xs text-ink placeholder:text-muted focus:border-brand-500 focus:outline-hidden">
                                    <button type="submit" :disabled="!@js($canOperate ?? true)" class="btn-scale inline-flex items-center justify-center gap-1.5 rounded-xl bg-brand-500 px-4 py-2 text-xs font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer disabled:opacity-50">
                                        <x-icon name="check" class="size-3.5" />
                                        <span>Submit return request</span>
                                    </button>
                                </div>
                            </form>
                        @endif
                    </div>
                @endif

                {{-- Tab: Submit Office Deposit --}}
                @if($canDeposit)
                    <form x-show="activeTab === 'deposit'" x-cloak id="cash-actions" method="POST" action="{{ route('dsrs.deposits.store', $dsr) }}" class="space-y-5">
                        @csrf
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 class="text-base sm:text-lg font-bold text-ink">Submit office deposit</h2>
                                <p class="text-xs text-muted">Deposit remains pending until Accounts approves custody transfer.</p>
                            </div>
                            <div class="grid w-full gap-2 sm:w-auto sm:grid-cols-3">
                                <span class="inline-flex items-center justify-between gap-2 rounded-xl bg-brand-500/10 px-3.5 py-2 text-xs font-bold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                                    <span>Cash held</span>
                                    <strong>@bdt($cashHeld ?? 0)</strong>
                                </span>
                                <span class="inline-flex items-center justify-between gap-2 rounded-xl bg-warning/10 px-3.5 py-2 text-xs font-bold text-warning ring-1 ring-warning/20 tabular-nums">
                                    <span>Outstanding due</span>
                                    <strong>@bdt($dueBalance ?? 0)</strong>
                                </span>
                                <span class="inline-flex items-center justify-between gap-2 rounded-xl bg-success/10 px-3.5 py-2 text-xs font-bold text-success ring-1 ring-success/20 tabular-nums">
                                    <span>Available to deposit</span>
                                    <strong>@bdt($availableCash ?? 0)</strong>
                                </span>
                            </div>
                        </div>

                        <p class="text-xs text-muted">
                            You cannot deposit more than your available cash. Any undeposited cash becomes your due balance automatically.
                        </p>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Destination Office Account <span class="text-danger">*</span>
                                </label>
                                <select name="account_id" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                                    @foreach($accounts as $account)
                                        <option value="{{ $account->id }}">{{ $account->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Amount (৳) <span class="text-danger">*</span>
                                </label>
                                <input name="amount" type="number" min="0.01" step="0.01" max="{{ $availableCash ?? '' }}" placeholder="0.00" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                                @error('amount')
                                    <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Deposit Date <span class="text-danger">*</span>
                                </label>
                                <input name="deposit_date" type="datetime-local" value="{{ now()->format('Y-m-d\TH:i') }}" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Deposit Reference <span class="text-danger">*</span>
                                </label>
                                <input name="reference_no" placeholder="Slip number or bank transfer reference" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                            </div>
                        </div>

                        <div class="flex justify-end border-t border-line pt-4">
                            <button type="submit" :disabled="!@js($canOperate ?? true)"
                                    class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                                <x-icon name="check" class="size-4" />
                                <span>Submit deposit for approval</span>
                            </button>
                        </div>
                    </form>

                    @if(($recentDueMovements ?? collect())->isNotEmpty())
                        <div class="border-t border-line pt-4">
                            <div class="flex items-center justify-between gap-2 pb-2">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-muted">Recent due movements</h3>
                                <span class="text-xs text-muted tabular-nums">Due: @bdt($dueBalance ?? 0)</span>
                            </div>
                            <div class="divide-y divide-line text-sm">
                                @foreach($recentDueMovements as $movement)
                                    <div class="flex items-center justify-between gap-3 py-2">
                                        <div class="min-w-0">
                                            <p class="truncate font-semibold text-ink">
                                                {{ $movement->type === 'carry_forward' ? 'Cash carried forward to due' : ($movement->type === 'deposit_settlement' ? 'Due settled by deposit' : ucfirst(str_replace('_', ' ', $movement->type))) }}
                                            </p>
                                            <p class="truncate text-xs text-muted">
                                                {{ $movement->movement_date?->format('d M Y') }}
                                                @if($movement->creator) · {{ $movement->creator->name }} @endif
                                                @if($movement->note) · {{ $movement->note }} @endif
                                            </p>
                                        </div>
                                        <span class="shrink-0 font-bold tabular-nums {{ (float) $movement->amount < 0 ? 'text-success' : 'text-warning' }}">
                                            @bdt($movement->amount)
                                        </span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endif
            </div>
        </section>
    @endif

    {{-- Card 2: Single Unified Activity & Ledgers Card --}}
    <section class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
        <div class="flex flex-col gap-3 border-b border-line p-4 sm:p-5 lg:flex-row lg:items-center lg:justify-between">
            <div class="flex flex-wrap items-center gap-1.5">
                <button type="button" @click="setLedgerTab('sales')"
                        :class="ledgerTab === 'sales' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'bg-soft text-muted hover:text-ink'"
                        class="rounded-xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer">
                    Sales Ledger ({{ $invoices->total() }})
                </button>
                <button type="button" @click="setLedgerTab('collections')"
                        :class="ledgerTab === 'collections' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'bg-soft text-muted hover:text-ink'"
                        class="rounded-xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer">
                    Collections ({{ $collections->total() }})
                </button>
                <button type="button" @click="setLedgerTab('movements')"
                        :class="ledgerTab === 'movements' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'bg-soft text-muted hover:text-ink'"
                        class="rounded-xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer">
                    Stock Movements ({{ ($movementTimeline ?? collect())->count() }})
                </button>
            </div>

            <form method="GET" class="flex items-center gap-2">
                <input type="hidden" name="tab" :value="ledgerTab">
                <select name="customer_id" class="min-w-[180px] rounded-xl border border-line bg-surface px-3 py-1.5 text-xs sm:text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden">
                    <option value="">All retailers</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}{{ $customer->is_provisional ? ' (Provisional)' : '' }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn-scale rounded-xl bg-brand-500 px-3.5 py-1.5 text-xs sm:text-sm font-semibold text-on-brand shadow-2xs hover:bg-brand-600 transition-colors cursor-pointer">Filter</button>
                @if(request()->filled('customer_id'))
                    <a href="{{ url()->current() }}{{ request('tab') ? '?tab='.urlencode((string) request('tab')) : '' }}" class="rounded-xl border border-line bg-surface px-3 py-1.5 text-xs sm:text-sm font-semibold text-muted hover:text-ink transition-colors">Clear</a>
                @endif
            </form>
        </div>

        {{-- Sales Ledger --}}
        <div x-show="ledgerTab === 'sales'" class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-5 py-3">Invoice</th>
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Retailer</th>
                        <th class="px-4 py-3 text-right">Total</th>
                        <th class="px-4 py-3 text-right">Paid</th>
                        <th class="px-4 py-3 text-right">Due</th>
                        <th class="px-5 py-3 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse($invoices as $invoice)
                        <tr class="hover:bg-soft/40 transition-colors">
                            <td class="px-5 py-3.5 font-semibold tabular-nums">
                                <a href="{{ route('dsrs.invoices.show', [$dsr, $invoice]) }}" class="text-brand-500 hover:underline">
                                    {{ $invoice->invoice_no }}
                                </a>
                            </td>
                            <td class="px-4 py-3.5 text-muted tabular-nums">{{ $invoice->invoice_date?->format('d/m/Y') }}</td>
                            <td class="px-4 py-3.5">
                                <span class="font-medium text-ink">{{ $invoice->customer?->name }}</span>
                                @if($invoice->customer?->is_provisional)
                                    <span class="ml-1 inline-flex rounded-full bg-warning/15 px-2 py-0.5 text-[10px] font-semibold text-warning">Provisional</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-right font-semibold text-ink tabular-nums">@bdt($invoice->grand_total)</td>
                            <td class="px-4 py-3.5 text-right font-semibold text-success tabular-nums">@bdt($invoice->paid_amount)</td>
                            <td class="px-4 py-3.5 text-right font-semibold tabular-nums {{ (float) $invoice->due_amount > 0 ? 'text-danger' : 'text-muted' }}">@bdt($invoice->due_amount)</td>
                            <td class="px-5 py-3.5 text-right">
                                <div class="inline-flex items-center justify-end gap-2">
                                    <a href="{{ route('dsrs.invoices.show', [$dsr, $invoice]) }}" class="text-xs font-semibold text-brand-500 hover:underline">View</a>
                                    <a href="{{ route('dsrs.invoices.print', [$dsr, $invoice]) }}" target="_blank" class="inline-flex items-center rounded-xl border border-line bg-surface px-2.5 py-1 text-xs font-semibold text-ink hover:text-brand-500 hover:border-brand-500/40 transition-colors">Print</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center"><x-empty-state message="No field sales recorded." /></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            @if($invoices->hasPages())
                <div class="border-t border-line px-5 py-4"><x-pagination :paginator="$invoices" /></div>
            @endif
        </div>

        {{-- Collection Ledger --}}
        <div x-show="ledgerTab === 'collections'" x-cloak class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-5 py-3">Reference</th>
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Retailer</th>
                        <th class="px-4 py-3">Cleared Invoices</th>
                        <th class="px-4 py-3 text-right">Amount</th>
                        <th class="px-5 py-3">Method</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse($collections as $collection)
                        <tr class="hover:bg-soft/40 transition-colors">
                            <td class="px-5 py-3.5 font-semibold text-ink tabular-nums">{{ $collection->collection_no }}</td>
                            <td class="px-4 py-3.5 text-muted tabular-nums">{{ $collection->collection_date?->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-3.5 font-medium text-ink">{{ $collection->customer?->name }}</td>
                            <td class="px-4 py-3.5">
                                @if($collection->allocations->isNotEmpty())
                                    <div class="flex flex-wrap gap-1.5">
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
                                @else
                                    <span class="text-xs text-muted">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-right font-semibold text-success tabular-nums">@bdt($collection->amount)</td>
                            <td class="px-5 py-3.5"><span class="inline-flex rounded-full bg-soft px-2.5 py-0.5 text-xs font-semibold text-ink">{{ $collection->method->label() }}</span></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-10 text-center"><x-empty-state message="No field collections recorded." /></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
            @if($collections->hasPages())
                <div class="border-t border-line px-5 py-4"><x-pagination :paginator="$collections" /></div>
            @endif
        </div>

        {{-- Stock Movement History --}}
        <div x-show="ledgerTab === 'movements'" x-cloak>
            @include('dsr.partials.stock-movements-table', [
                'movementTimeline' => $movementTimeline ?? collect(),
                'embedded' => true,
            ])
        </div>
    </section>
</div>
@endsection
