@extends('layouts.app')

@section('title', ($dsr->user?->name ?? $dsr->dsr_no) . ' — Field Workspace')
@section('page_title', 'Field Workspace')

@section('content')
@php
    $repType = strtoupper($dsr->representative_type ?? 'dsr');
    $stockByUnit = $stock->pluck('quantity', 'unit_id')->all();
    $canSale = auth()->user()->can('dsr-sales.manage');
    $canIssueStock = ($dsr->isDsr() || $dsr->isSr()) && auth()->user()->can('dsr-stock.manage');
    $canHandStock = $dsr->isDsr() || $dsr->isSr();
    $canDeposit = ($dsr->isDsr() || $dsr->isSr()) && (auth()->user()->can('dsr-deposits.submit') || auth()->user()->can('dsr-settlements.manage'));
    $defaultTab = $canSale ? 'sale' : ($canIssueStock ? 'stock' : ($canHandStock ? 'hand_stock' : 'ledger'));
@endphp
<div class="space-y-6"
     x-data="{
        activeTab: '{{ $defaultTab }}',
        init() {
            const hash = window.location.hash;
            if (hash === '#stock-actions') this.activeTab = 'stock';
            else if (hash === '#hand-stock') this.activeTab = 'hand_stock';
            else if (hash === '#retailer-onboarding') this.activeTab = 'retailer';
            else if (hash === '#cash-actions') this.activeTab = 'deposit';
        }
     }">
    {{-- Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <nav class="mb-2 flex items-center gap-1.5 text-xs text-muted" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <a href="{{ route('dsrs.index') }}" class="hover:text-brand-500 transition-colors">Field Operations</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">{{ $dsr->dsr_no }}</span>
            </nav>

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
            <p class="mt-1.5 text-xs sm:text-sm text-muted">
                Visit any active retailer; route suggestions are guidance only.
                @if($dsr->territory) Territory: <strong class="text-ink">{{ $dsr->territory }}</strong>. @endif
            </p>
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

    {{-- Guidance Banner --}}
    <div class="rounded-2xl border border-brand-500/20 bg-surface px-4 py-3.5 text-xs sm:text-sm text-ink shadow-2xs flex items-start gap-3">
        <x-svg.info-circle class="size-4.5 text-brand-500 shrink-0 mt-0.5" />
        <div>
            <strong class="font-semibold">How this workspace works:</strong>
            <span class="text-muted">Sales and collections are recorded against the actual retailer visited today. Every entry remains linked to <strong class="text-ink">{{ $dsr->user?->name }}</strong> and the transaction date.</span>
        </div>
    </div>

    {{-- Main Workspace Grid: Left Tabbed Actions + Right Summary Rail --}}
    <div class="grid gap-6 lg:grid-cols-12 items-start">
        {{-- Left Column: Action Workspace Tabs --}}
        <div class="lg:col-span-8 space-y-5">
            @if($canSale || $canIssueStock || $canHandStock || $canDeposit)
                {{-- Workspace Tab Bar --}}
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-3xl border border-line bg-surface p-2.5 shadow-card">
                    <div class="flex flex-wrap items-center gap-1.5" role="tablist" aria-label="Workspace actions">
                        @if($canSale)
                            <button type="button" @click="activeTab = 'sale'"
                                    :class="activeTab === 'sale' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:bg-soft hover:text-ink'"
                                    class="inline-flex items-center gap-2 rounded-2xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer">
                                <x-icon name="cart" class="size-4" />
                                <span>Record Sale</span>
                            </button>
                            <button type="button" @click="activeTab = 'collection'"
                                    :class="activeTab === 'collection' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:bg-soft hover:text-ink'"
                                    class="inline-flex items-center gap-2 rounded-2xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer">
                                <x-icon name="payments" class="size-4" />
                                <span>Collection</span>
                            </button>
                            <button type="button" @click="activeTab = 'retailer'"
                                    :class="activeTab === 'retailer' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:bg-soft hover:text-ink'"
                                    class="inline-flex items-center gap-2 rounded-2xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer">
                                <x-icon name="store" class="size-4" />
                                <span>New Retailer</span>
                            </button>
                        @endif
                        @if($canHandStock)
                            <button type="button" @click="activeTab = 'hand_stock'"
                                    :class="activeTab === 'hand_stock' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:bg-soft hover:text-ink'"
                                    class="inline-flex items-center gap-2 rounded-2xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer">
                                <x-icon name="box" class="size-4" />
                                <span>Hand Stock</span>
                                @if(($incomingTransfers ?? collect())->isNotEmpty())
                                    <span class="rounded-full bg-warning/20 px-1.5 py-0.5 text-[10px] font-bold text-warning tabular-nums leading-none">{{ $incomingTransfers->count() }}</span>
                                @endif
                            </button>
                        @endif
                        @if($canIssueStock)
                            <button type="button" @click="activeTab = 'stock'"
                                    :class="activeTab === 'stock' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:bg-soft hover:text-ink'"
                                    class="inline-flex items-center gap-2 rounded-2xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer">
                                <x-icon name="truck" class="size-4" />
                                <span>Issue Stock</span>
                            </button>
                        @endif
                        @if($canDeposit)
                            <button type="button" @click="activeTab = 'deposit'"
                                    :class="activeTab === 'deposit' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:bg-soft hover:text-ink'"
                                    class="inline-flex items-center gap-2 rounded-2xl px-3.5 py-2 text-xs sm:text-sm font-semibold transition-colors cursor-pointer">
                                <x-icon name="wallet" class="size-4" />
                                <span>Office Deposit</span>
                            </button>
                        @endif
                    </div>

                    @if($dsr->isDsr() || $dsr->isSr())
                        <a href="{{ route('dsrs.stock', $dsr) }}"
                           class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-semibold text-brand-500 hover:bg-soft transition-colors">
                            <span>Full Stock &amp; Returns</span>
                            <x-icon name="arrow-up-right" class="size-3.5" />
                        </a>
                    @endif
                </div>

                {{-- Tab 1: Record Sale --}}
                @if($canSale)
                    <div x-show="activeTab === 'sale'" x-cloak>
                        <form method="POST" action="{{ route('dsrs.sales.store', $dsr) }}" class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6 space-y-5"
                              x-data="dsrSaleForm(@js($units->mapWithKeys(fn ($unit) => [$unit->id => $unit->representative_available ?? 0])->all()))"
                              x-init="selectedCustomerId = @js((string) old('customer_id', request('customer_id', ''))); provisionalCustomers = @js($customers->filter(fn($c) => $c->is_provisional)->pluck('id')->toArray())">
                            @csrf
                            <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
                            <input type="hidden" name="invoice_date" value="{{ now()->format('Y-m-d H:i') }}">

                            <div class="flex items-center justify-between gap-3 border-b border-line pb-4">
                                <div class="flex items-center gap-3">
                                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                                        <x-icon name="cart" class="size-5" />
                                    </div>
                                    <div>
                                        <h2 class="text-base sm:text-lg font-bold text-ink">Record retailer sale</h2>
                                        <p class="text-xs text-muted">Add every product sold on this visit. Provisional retailers must pay the first sale in full.</p>
                                    </div>
                                </div>
                                <a href="{{ route('dsrs.sales', $dsr) }}" class="hidden sm:inline-flex items-center gap-1 text-xs font-semibold text-brand-500 hover:text-brand-600">
                                    <span>Focused view</span>
                                    <x-icon name="arrow-up-right" class="size-3.5" />
                                </a>
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div class="sm:col-span-2">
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
                                            No retailers in your scope yet. Use <button type="button" @click="activeTab = 'retailer'" class="font-semibold text-brand-500 hover:underline cursor-pointer">New Retailer</button> to add one or ask admin to assign retailers to your profile.
                                        </p>
                                    @endif
                                    <div x-show="selectedCustomerId && provisionalCustomers.includes(Number(selectedCustomerId))" x-cloak
                                         class="mt-2.5 rounded-2xl border border-warning/30 bg-warning/10 p-3 text-xs sm:text-sm text-warning">
                                        <strong>Provisional Retailer:</strong> This is the retailer's first transaction. <strong>Full payment is required.</strong> Admin verification must be completed before extending credit on future sales.
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-3">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-semibold uppercase tracking-wider text-ink">Products Sold</span>
                                    <button type="button" @click="add()" class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-brand-500/30 bg-brand-500/10 px-3 py-1.5 text-xs font-bold text-brand-500 hover:bg-brand-500/20 transition-colors cursor-pointer">
                                        <x-icon name="plus" class="size-3.5" />
                                        <span>Add product line</span>
                                    </button>
                                </div>

                                <template x-for="(item, index) in items" :key="item.key">
                                    <div class="grid grid-cols-12 items-start gap-3 rounded-2xl border border-line bg-soft/35 p-3.5">
                                        <div class="col-span-12 sm:col-span-5">
                                            <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Product</label>
                                            <select class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`items[${index}][unit_id]`" x-model="item.unitId" required>
                                                <option value="">Select product</option>
                                                @foreach($units as $unit)
                                                    <option value="{{ $unit->id }}">{{ $unit->product?->name }} / {{ $unit->id }} · {{ $unit->representative_available ?? 0 }} available</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-span-4 sm:col-span-2">
                                            <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Qty</label>
                                            <input class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20"
                                                   :class="item.unitId && item.quantity > availability(item.unitId) ? 'border-danger bg-danger/5' : ''"
                                                   :name="`items[${index}][quantity]`" x-model.number="item.quantity" type="number" min="1" :max="availability(item.unitId)" placeholder="1" required>
                                            <p class="mt-1 text-[11px] text-danger font-semibold" x-show="item.unitId && item.quantity > availability(item.unitId)" x-cloak>Exceeds stock!</p>
                                        </div>
                                        <div class="col-span-4 sm:col-span-3">
                                            <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Price (৳)</label>
                                            <input class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`items[${index}][unit_price]`" x-model.number="item.unitPrice" type="number" min="0" step="0.01" placeholder="0.00" required>
                                        </div>
                                        <div class="col-span-4 sm:col-span-2">
                                            <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Discount</label>
                                            <input class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`items[${index}][discount]`" x-model.number="item.discount" type="number" min="0" step="0.01" placeholder="0.00">
                                        </div>
                                        <div class="col-span-12 flex items-center justify-between text-xs" x-show="items.length > 1 || item.unitId">
                                            <span class="text-muted" x-show="item.unitId">Held in stock: <strong class="text-ink tabular-nums" x-text="availability(item.unitId)"></strong></span>
                                            <button type="button" x-show="items.length > 1" @click="remove(index)" class="text-danger font-semibold hover:underline cursor-pointer">Remove line</button>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                        Initial Payment (৳)
                                    </label>
                                    <input name="paid_amount" type="number" min="0" step="0.01" placeholder="0.00"
                                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                        Location <span class="text-danger">*</span>
                                    </label>
                                    <select name="location_id" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all">
                                        @foreach($locations as $location)
                                            <option value="{{ $location->id }}">{{ $location->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Visit or Delivery Note
                                </label>
                                <textarea name="note" rows="2" placeholder="Optional visit or delivery note"
                                          class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 transition-all"></textarea>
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
                    </div>

                    {{-- Tab 2: Record Collection --}}
                    <div x-show="activeTab === 'collection'" x-cloak>
                        <form method="POST" action="{{ route('dsrs.collections.store', $dsr) }}" class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6 space-y-5"
                              x-data="{ ...dsrCollectionForm(), selectedCustomerId: @js((string) old('customer_id', request('customer_id', ''))) }">
                            @csrf
                            <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
                            <input type="hidden" name="collection_date" value="{{ now()->format('Y-m-d H:i') }}">

                            <div class="flex items-center justify-between gap-3 border-b border-line pb-4">
                                <div class="flex items-center gap-3">
                                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                                        <x-icon name="payments" class="size-5" />
                                    </div>
                                    <div>
                                        <h2 class="text-base sm:text-lg font-bold text-ink">Record retailer collection</h2>
                                        <p class="text-xs text-muted">Allocate one payment across outstanding field invoices. You may collect another representative’s invoice.</p>
                                    </div>
                                </div>
                                <a href="{{ route('dsrs.collections', $dsr) }}" class="hidden sm:inline-flex items-center gap-1 text-xs font-semibold text-brand-500 hover:text-brand-600">
                                    <span>Focused view</span>
                                    <x-icon name="arrow-up-right" class="size-3.5" />
                                </a>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Retailer <span class="text-danger">*</span>
                                </label>
                                <select name="customer_id" x-model="selectedCustomerId" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                                    <option value="">Select retailer</option>
                                    @foreach($customers as $customer)
                                        <option value="{{ $customer->id }}" @selected((string) old('customer_id', request('customer_id', '')) === (string) $customer->id)>{{ $customer->name }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="space-y-3">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-semibold uppercase tracking-wider text-ink">Invoice Allocations</span>
                                    <button type="button" @click="add()" class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-brand-500/30 bg-brand-500/10 px-3 py-1.5 text-xs font-bold text-brand-500 hover:bg-brand-500/20 transition-colors cursor-pointer">
                                        <x-icon name="plus" class="size-3.5" />
                                        <span>Add invoice</span>
                                    </button>
                                </div>

                                <template x-for="(allocation, index) in allocations" :key="allocation.key">
                                    <div class="grid grid-cols-12 items-end gap-3 rounded-2xl border border-line bg-soft/35 p-3.5">
                                        <div class="col-span-12 sm:col-span-7">
                                            <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Outstanding Field Invoice</label>
                                            <select class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`allocations[${index}][sales_invoice_id]`" required>
                                                <option value="">Select outstanding invoice</option>
                                                @foreach($collectionInvoices as $invoice)
                                                    <option value="{{ $invoice->id }}"
                                                            data-customer-id="{{ $invoice->customer_id }}"
                                                            x-show="!selectedCustomerId || Number($el.dataset.customerId) === Number(selectedCustomerId)"
                                                            :disabled="Boolean(selectedCustomerId) && Number($el.dataset.customerId) !== Number(selectedCustomerId)">
                                                        {{ $invoice->invoice_no }} — {{ $invoice->customer?->name }} — {{ number_format((float) $invoice->due_amount, 2) }} due
                                                    </option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-span-10 sm:col-span-4">
                                            <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Allocated Amount (৳)</label>
                                            <input class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20" :name="`allocations[${index}][amount]`" type="number" min="0.01" step="0.01" placeholder="0.00" required>
                                        </div>
                                        <div class="col-span-2 sm:col-span-1 flex justify-end pb-1">
                                            <button type="button" x-show="allocations.length > 1" @click="remove(index)" class="inline-flex size-9 items-center justify-center rounded-xl text-lg text-danger hover:bg-danger/10 cursor-pointer" aria-label="Remove invoice">&times;</button>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <div class="grid gap-4 sm:grid-cols-3">
                                <div>
                                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                        Total Collection (৳) <span class="text-danger">*</span>
                                    </label>
                                    <input name="amount" type="number" min="0.01" step="0.01" placeholder="0.00" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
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
                                <button type="submit" :disabled="!@js($canOperate ?? true)"
                                        class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                                    <x-icon name="check" class="size-4" />
                                    <span>Save field collection</span>
                                </button>
                            </div>
                        </form>
                    </div>

                    {{-- Tab 3: New Provisional Retailer --}}
                    <div x-show="activeTab === 'retailer'" x-cloak>
                        <form id="retailer-onboarding" method="POST" action="{{ route('dsrs.customers.quick-create', $dsr) }}" class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6 space-y-5">
                            @csrf
                            <div class="flex items-center justify-between gap-3 border-b border-line pb-4">
                                <div class="flex items-center gap-3">
                                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                                        <x-icon name="store" class="size-5" />
                                    </div>
                                    <div>
                                        <h2 class="text-base sm:text-lg font-bold text-ink">New retailer encountered</h2>
                                        <p class="text-xs text-muted">Creates a provisional retailer identity for today’s sale. Admin must verify it before future credit is extended.</p>
                                    </div>
                                </div>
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
                                <textarea name="note" rows="3" placeholder="Owner details or route notes" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20"></textarea>
                            </div>

                            <div class="flex justify-end border-t border-line pt-4">
                                <button type="submit" :disabled="!@js($canOperate ?? true)"
                                        class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                                    <x-icon name="plus" class="size-4" />
                                    <span>Create provisional retailer</span>
                                </button>
                            </div>
                        </form>
                    </div>
                @endif

                {{-- Tab 4: Issue Stock to DSR --}}
                @if($canIssueStock)
                    <div x-show="activeTab === 'stock'" x-cloak>
                        <form method="POST" action="{{ route('dsrs.issues.store', $dsr) }}" class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6 space-y-5">
                            @csrf
                            <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
                            <input type="hidden" name="movement" value="issue">

                            <div class="flex items-center justify-between gap-3 border-b border-line pb-4">
                                <div class="flex items-center gap-3">
                                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-warning/10 text-warning ring-1 ring-warning/20">
                                        <x-icon name="truck" class="size-5" />
                                    </div>
                                    <div>
                                        <h2 class="text-base sm:text-lg font-bold text-ink">Receive hand stock</h2>
                                        <p class="text-xs text-muted">Only DSRs carry hand stock. Issues stock from the selected warehouse/location.</p>
                                    </div>
                                </div>
                                <a href="{{ route('dsrs.stock', $dsr) }}" class="hidden sm:inline-flex items-center gap-1 text-xs font-semibold text-brand-500 hover:text-brand-600">
                                    <span>Stock &amp; returns</span>
                                    <x-icon name="arrow-up-right" class="size-3.5" />
                                </a>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Product <span class="text-danger">*</span>
                                </label>
                                <select name="unit_id" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                                    <option value="">Select product</option>
                                    @foreach(($issueUnits ?? $units) as $unit)
                                        <option value="{{ $unit->id }}">{{ $unit->product?->name }} / {{ $unit->id }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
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
                    </div>
                @endif

                {{-- Tab: Hand Stock & Live Tracking --}}
                @if($canHandStock)
                    <div x-show="activeTab === 'hand_stock'" x-cloak class="space-y-5">
                        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6 space-y-5">
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
                                <div class="flex items-center gap-3">
                                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                                        <x-icon name="box" class="size-5" />
                                    </div>
                                    <div>
                                        <h2 class="text-base sm:text-lg font-bold text-ink">{{ $dsr->isDsr() ? 'DSR Hand Stock' : 'SR Assigned Stock' }}</h2>
                                        <p class="text-xs text-muted">Current held inventory, incoming transfers, and return requests.</p>
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    @if(($incomingTransfers ?? collect())->isNotEmpty())
                                        <a href="{{ route('dsrs.stock-transfers', $dsr) }}"
                                           class="inline-flex items-center gap-1.5 rounded-xl bg-warning/15 px-3 py-1.5 text-xs font-bold text-warning ring-1 ring-warning/25 hover:bg-warning/25 transition-colors">
                                            <x-icon name="truck" class="size-3.5" />
                                            <span>{{ $incomingTransfers->count() }} incoming to accept</span>
                                        </a>
                                    @endif
                                    <a href="{{ route('dsrs.stock', $dsr) }}" class="inline-flex items-center gap-1 text-xs font-semibold text-brand-500 hover:text-brand-600">
                                        <span>Open full hand stock</span>
                                        <x-icon name="arrow-up-right" class="size-3.5" />
                                    </a>
                                </div>
                            </div>

                            <div class="divide-y divide-line text-sm">
                                @forelse($stock as $row)
                                    <div class="py-2.5 space-y-1">
                                        <div class="flex items-center justify-between gap-3">
                                            <div class="min-w-0">
                                                <p class="truncate font-semibold text-ink">{{ $row->unit?->displayName() ?? $row->unit?->product?->displayName() ?? $row->unit?->product?->name }}</p>
                                                <p class="text-xs text-muted tabular-nums">Unit #{{ $row->unit_id }} · Value: @bdt((float) ($row->value ?? 0))</p>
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
                                <form method="POST" action="{{ route('dsrs.stock-returns.store', $dsr) }}" class="space-y-4 rounded-2xl border border-warning/30 bg-warning/5 p-4" x-data="dsrIssueForm()">
                                    @csrf
                                    <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
                                    <div class="flex items-center justify-between gap-2">
                                        <div>
                                            <h3 class="text-sm font-bold text-ink">Request return to Main Warehouse</h3>
                                            <p class="text-xs text-muted">Stock stays on your ledger until warehouse confirms physical receipt.</p>
                                        </div>
                                        <button type="button" @click="add()" class="inline-flex items-center gap-1 rounded-xl border border-warning/40 bg-surface px-2.5 py-1.5 text-xs font-bold text-warning hover:bg-warning/10 cursor-pointer">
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
                                                        <option value="{{ $row->unit_id }}">{{ $row->unit?->product?->name }} · {{ $row->quantity }} held</option>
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
                    </div>
                @endif

                {{-- Tab 5: Submit Office Deposit --}}
                @if($canDeposit)
                    <div x-show="activeTab === 'deposit'" x-cloak>
                        <form id="cash-actions" method="POST" action="{{ route('dsrs.deposits.store', $dsr) }}" class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6 space-y-5">
                            @csrf
                            <div class="flex items-center justify-between gap-3 border-b border-line pb-4">
                                <div class="flex items-center gap-3">
                                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                                        <x-icon name="wallet" class="size-5" />
                                    </div>
                                    <div>
                                        <h2 class="text-base sm:text-lg font-bold text-ink">Submit office deposit</h2>
                                        <p class="text-xs text-muted">Deposit remains pending until Accounts approves custody transfer.</p>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-2xl border border-brand-500/20 bg-brand-500/10 p-4 flex items-center justify-between gap-3">
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-wider text-brand-500">Current cash held</p>
                                    <p class="mt-0.5 text-xs text-muted">From initial payments and collections minus approved deposits</p>
                                </div>
                                <strong class="text-lg font-bold text-brand-500 tabular-nums">@bdt($cashHeld ?? 0)</strong>
                            </div>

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

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                        Amount (৳) <span class="text-danger">*</span>
                                    </label>
                                    <input name="amount" type="number" min="0.01" step="0.01" placeholder="0.00" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                        Deposit Date <span class="text-danger">*</span>
                                    </label>
                                    <input name="deposit_date" type="datetime-local" value="{{ now()->format('Y-m-d\TH:i') }}" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                                </div>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                                    Deposit Reference <span class="text-danger">*</span>
                                </label>
                                <input name="reference_no" placeholder="Slip number or bank transfer reference" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                            </div>

                            <div class="flex justify-end border-t border-line pt-4">
                                <button type="submit" :disabled="!@js($canOperate ?? true)"
                                        class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed">
                                    <x-icon name="check" class="size-4" />
                                    <span>Submit deposit for approval</span>
                                </button>
                            </div>
                        </form>
                    </div>
                @endif
            @endif
        </div>

        {{-- Right Column: Live Hand Stock & Recent Deposits Summary --}}
        <div class="{{ ($canSale || $canIssueStock || $canHandStock || $canDeposit) ? 'lg:col-span-4' : 'lg:col-span-12' }} space-y-6">
            <section id="stock-actions" class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6">
                <div class="flex items-center justify-between gap-2 border-b border-line pb-4">
                    <div class="flex items-center gap-3">
                        <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                            <x-icon name="box" class="size-5" />
                        </div>
                        <div>
                            <h2 class="text-base font-bold text-ink">Current hand stock</h2>
                            <p class="text-xs text-muted">Active assigned inventory</p>
                        </div>
                    </div>
                    <span class="inline-flex items-center rounded-full bg-soft px-3 py-1 text-xs font-bold text-ink tabular-nums">
                        {{ number_format((int) $stock->sum('quantity')) }} units
                    </span>
                </div>

                <div class="mt-4 divide-y divide-line text-sm max-h-72 overflow-y-auto custom-scrollbar">
                    @forelse($stock as $row)
                        <div class="flex items-center justify-between gap-3 py-2.5">
                            <span class="truncate font-medium text-ink">{{ $row->unit?->displayName() ?? $row->unit?->product?->name }}</span>
                            <strong class="rounded-lg bg-soft px-2.5 py-0.5 text-xs font-bold text-ink tabular-nums">{{ number_format((int) $row->quantity) }} {{ $row->unit?->unit ?? 'Pcs' }}</strong>
                        </div>
                    @empty
                        <p class="py-6 text-center text-xs text-muted">No hand stock currently held.</p>
                    @endforelse
                </div>
                @if($canHandStock)
                    <div class="mt-3 border-t border-line pt-3 text-right">
                        <a href="{{ route('dsrs.stock', $dsr) }}" class="text-xs font-semibold text-brand-500 hover:text-brand-600">Open Hand Stock &rarr;</a>
                    </div>
                @endif
            </section>

            <section class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6">
                <div class="flex items-center justify-between gap-2 border-b border-line pb-3">
                    <h2 class="text-base font-bold text-ink">Recent deposits</h2>
                    @if($dsr->isDsr() || $dsr->isSr())
                        <a href="{{ route('dsrs.deposits', $dsr) }}" class="text-xs font-semibold text-brand-500 hover:text-brand-600">Manage &rarr;</a>
                    @endif
                </div>
                <div class="mt-3 overflow-x-auto">
                    <table class="min-w-full text-left text-xs sm:text-sm">
                        <thead class="text-[11px] uppercase tracking-wider text-muted border-b border-line">
                            <tr>
                                <th class="py-2 pr-2">Reference</th>
                                <th class="py-2 pr-2">Date</th>
                                <th class="py-2 pr-2 text-right">Amount</th>
                                <th class="py-2 text-right">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @forelse($recentDeposits as $deposit)
                                <tr>
                                    <td class="py-2.5 pr-2 font-medium text-ink tabular-nums">{{ $deposit->reference_no }}</td>
                                    <td class="py-2.5 pr-2 text-muted tabular-nums">{{ $deposit->deposit_date?->format('d/m/Y') }}</td>
                                    <td class="py-2.5 pr-2 text-right font-semibold text-ink tabular-nums">@bdt($deposit->amount)</td>
                                    <td class="py-2.5 text-right"><x-status-badge :status="$deposit->status" /></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="py-6 text-center text-xs text-muted">No deposits submitted.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>

    {{-- Ledger Filter Bar --}}
    <div class="rounded-3xl border border-line bg-surface p-4 shadow-card sm:p-5">
        <form method="GET" class="flex flex-wrap items-center gap-3">
            <div class="flex-1 min-w-[220px]">
                <select name="customer_id" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    <option value="">All retailers</option>
                    @foreach($customers as $customer)
                        <option value="{{ $customer->id }}" @selected(request('customer_id') == $customer->id)>{{ $customer->name }}{{ $customer->is_provisional ? ' (Provisional)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <button type="submit" class="btn-scale rounded-xl bg-brand-500 px-5 py-2.5 text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">Filter</button>
            @if(request()->filled('customer_id'))
                <a href="{{ route('dsrs.ledger', $dsr) }}" class="rounded-xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-muted hover:text-ink transition-colors">Clear</a>
            @endif
        </form>
    </div>

    {{-- Sales Ledger --}}
    <section class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
        <div class="border-b border-line p-5 sm:p-6">
            <h2 class="text-base sm:text-lg font-bold text-ink">Sales ledger</h2>
            <p class="text-xs text-muted">Posted field invoices linked to this representative.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-5 py-3">Invoice</th>
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Retailer</th>
                        <th class="px-4 py-3">Representative</th>
                        <th class="px-4 py-3 text-right">Total</th>
                        <th class="px-4 py-3 text-right">Paid</th>
                        <th class="px-5 py-3 text-right">Due</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse($invoices as $invoice)
                        <tr class="hover:bg-soft/40 transition-colors">
                            <td class="px-5 py-3.5 font-semibold text-ink tabular-nums">{{ $invoice->invoice_no }}</td>
                            <td class="px-4 py-3.5 text-muted tabular-nums">{{ $invoice->invoice_date?->format('d/m/Y') }}</td>
                            <td class="px-4 py-3.5">
                                <span class="font-medium text-ink">{{ $invoice->customer?->name }}</span>
                                @if($invoice->customer?->is_provisional)
                                    <span class="ml-1 inline-flex rounded-full bg-warning/15 px-2 py-0.5 text-[10px] font-semibold text-warning">Provisional</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-muted">{{ $invoice->creator?->name ?? $dsr->user?->name }}</td>
                            <td class="px-4 py-3.5 text-right font-semibold text-ink tabular-nums">@bdt($invoice->grand_total)</td>
                            <td class="px-4 py-3.5 text-right font-semibold text-success tabular-nums">@bdt($invoice->paid_amount)</td>
                            <td class="px-5 py-3.5 text-right font-semibold tabular-nums {{ (float) $invoice->due_amount > 0 ? 'text-danger' : 'text-muted' }}">@bdt($invoice->due_amount)</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-5 py-10 text-center"><x-empty-state message="No field sales recorded." /></td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($invoices->hasPages())
            <div class="border-t border-line px-5 py-4"><x-pagination :paginator="$invoices" /></div>
        @endif
    </section>

    {{-- Collection Ledger --}}
    <section class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
        <div class="border-b border-line p-5 sm:p-6">
            <h2 class="text-base sm:text-lg font-bold text-ink">Collection ledger</h2>
            <p class="text-xs text-muted">Payments collected from retailers and allocated to invoices.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-5 py-3">Reference</th>
                        <th class="px-4 py-3">Date</th>
                        <th class="px-4 py-3">Retailer</th>
                        <th class="px-4 py-3">Representative</th>
                        <th class="px-4 py-3 text-right">Amount</th>
                        <th class="px-5 py-3">Method</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse($collections as $collection)
                        <tr class="hover:bg-soft/40 transition-colors">
                            <td class="px-5 py-3.5 font-semibold text-ink tabular-nums">{{ $collection->collection_no }}</td>
                            <td class="px-4 py-3.5 text-muted tabular-nums">{{ $collection->collection_date?->format('d/m/Y') }}</td>
                            <td class="px-4 py-3.5 font-medium text-ink">{{ $collection->customer?->name }}</td>
                            <td class="px-4 py-3.5 text-muted">{{ $collection->creator?->name ?? $dsr->user?->name }}</td>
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
        </div>
        @if($collections->hasPages())
            <div class="border-t border-line px-5 py-4"><x-pagination :paginator="$collections" /></div>
        @endif
    </section>

    {{-- Stock Movement History --}}
    @include('dsr.partials.stock-movements-table', [
        'movementTimeline' => $movementTimeline ?? collect(),
        'title' => 'Stock movement history',
        'subtitle' => 'Full source-to-destination tracking across incoming transfers, warehouse issues, field sales, returns, and adjustments.',
    ])
</div>
@endsection
