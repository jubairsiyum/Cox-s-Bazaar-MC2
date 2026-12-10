@extends('layouts.app')

@section('title', 'DSR / SR Dashboard — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'DSR / SR Dashboard')

@section('content')
<div class="space-y-6">
    {{-- Inline Flash Alerts --}}
    @if(session('success'))
        <div x-data="{ show: true }" x-show="show" class="flex items-center justify-between gap-3 rounded-2xl border border-success/30 bg-success/10 px-4 py-3.5 text-sm font-medium text-success">
            <div class="flex items-center gap-2.5">
                <x-icon name="check" class="size-4 shrink-0" />
                <span>{{ session('success') }}</span>
            </div>
            <button type="button" @click="show = false" class="text-success/80 hover:text-success cursor-pointer" aria-label="Dismiss">&times;</button>
        </div>
    @endif
    @if(session('error'))
        <div x-data="{ show: true }" x-show="show" class="flex items-center justify-between gap-3 rounded-2xl border border-danger/30 bg-danger/10 px-4 py-3.5 text-sm font-medium text-danger">
            <div class="flex items-center gap-2.5">
                <x-icon name="alert-triangle" class="size-4 shrink-0" />
                <span>{{ session('error') }}</span>
            </div>
            <button type="button" @click="show = false" class="text-danger/80 hover:text-danger cursor-pointer" aria-label="Dismiss">&times;</button>
        </div>
    @endif

    @if(!$hasRepresentativeProfile && !auth()->user()->can('dsr.manage'))
        <div class="rounded-3xl border border-warning/30 bg-warning/10 p-5 shadow-2xs">
            <div class="flex items-start gap-3.5">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-warning/15 text-warning ring-1 ring-warning/25">
                    <x-icon name="alert-triangle" class="size-5" />
                </div>
                <div class="min-w-0 flex-1">
                    <h2 class="text-sm font-bold text-ink">Representative setup is incomplete</h2>
                    <p class="mt-1 text-xs sm:text-sm text-muted">
                        Your user account has DSR/SR access, but no representative profile is linked yet. Ask an administrator to enable the DSR/SR profile from Users.
                    </p>
                </div>
            </div>
        </div>
    @endif

    @if(auth()->user()?->isFieldRepresentative() && ($representative = $profiles->first()))
        {{-- Minimalistic Field Representative Dashboard --}}
        @php
            $repType = strtoupper($representative->representative_type ?? 'dsr');
            $receivedQty = (int) ($representative->received_stock_quantity ?? 0);
            $soldQty = abs((int) ($representative->sold_stock_quantity ?? 0));
            $remainingQty = max(0, (int) ($representative->remaining_stock_quantity ?? 0));
        @endphp

        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <div class="flex items-center gap-2.5 flex-wrap">
                    <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">{{ $representative->user?->name ?? 'My Dashboard' }}</h1>
                    <span class="inline-flex items-center rounded-full bg-brand-500/10 px-2.5 py-0.5 text-xs font-bold uppercase tracking-wider text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                        {{ $repType }} · {{ $representative->dsr_no }}
                    </span>
                </div>
                <p class="mt-1 text-xs sm:text-sm text-muted">
                    {{ $representative->settlement_frequency_label }} settlement
                    @if($representative->territory)
                        · Territory: <strong class="text-ink">{{ $representative->territory }}</strong>
                    @endif
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                <a href="{{ route('dsrs.stock-transfers', $representative) }}"
                   class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-warning/30 bg-warning/10 px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-warning shadow-2xs hover:bg-warning/15 transition-colors">
                    <x-icon name="truck" class="size-4" />
                    <span>Incoming stock</span>
                    @if(($metrics['pending_stock_transfers'] ?? 0) > 0)
                        <span class="rounded-full bg-warning px-2 py-0.5 text-[11px] font-bold text-on-brand tabular-nums">{{ number_format($metrics['pending_stock_transfers']) }}</span>
                    @endif
                </a>
                <a href="{{ route('dsrs.ledger', $representative) }}"
                   class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                    <span>My Workspace</span>
                    <x-icon name="arrow-up-right" class="size-4" />
                </a>
            </div>
        </div>

        {{-- Essential 4 Metrics --}}
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <a href="{{ route('dsrs.stock', $representative) }}" class="rounded-3xl border border-line bg-surface p-5 shadow-card lift transition-colors hover:border-brand-500/40">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Hand Stock</span>
                <p class="mt-1.5 text-2xl font-bold tracking-tight text-ink tabular-nums">{{ number_format($remainingQty) }} units</p>
                <p class="mt-2 text-xs text-muted">Value: <strong class="text-ink tabular-nums">@bdt($metrics['stock_value'] ?? 0)</strong></p>
            </a>

            <a href="{{ route('dsrs.sales', $representative) }}" class="rounded-3xl border border-line bg-surface p-5 shadow-card lift transition-colors hover:border-brand-500/40">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Sales Today</span>
                <p class="mt-1.5 text-2xl font-bold tracking-tight text-ink tabular-nums">@bdt($metrics['sales_today'] ?? 0)</p>
                <p class="mt-2 text-xs text-muted">This month: <strong class="text-ink tabular-nums">@bdt($metrics['sales_month'] ?? 0)</strong></p>
            </a>

            <a href="{{ route('dsrs.deposits', $representative) }}" class="rounded-3xl border border-line bg-surface p-5 shadow-card lift transition-colors hover:border-brand-500/40">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Cash Held</span>
                <p class="mt-1.5 text-2xl font-bold tracking-tight text-ink tabular-nums">@bdt($metrics['cash_held'] ?? 0)</p>
                <p class="mt-2 text-xs text-muted">Today’s collections: <strong class="text-success tabular-nums">@bdt($metrics['collections_today'] ?? 0)</strong></p>
            </a>

            <a href="{{ route('dsrs.collections', $representative) }}" class="rounded-3xl border border-line bg-surface p-5 shadow-card lift transition-colors hover:border-brand-500/40">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Retailer Due</span>
                <p class="mt-1.5 text-2xl font-bold tracking-tight text-danger tabular-nums">@bdt($metrics['retailer_due'] ?? 0)</p>
                <p class="mt-2 text-xs text-muted">
                    @if(($metrics['pending_deposits'] ?? 0) > 0)
                        Pending deposit: <strong class="text-warning tabular-nums">@bdt($metrics['pending_deposits'])</strong>
                    @else
                        Tap to record collection &rarr;
                    @endif
                </p>
            </a>
        </div>

        {{-- Compact Stock Accountability Strip --}}
        <section class="rounded-3xl border border-line bg-surface p-5 shadow-card">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between border-b border-line pb-3.5">
                <div>
                    <h2 class="text-sm sm:text-base font-bold text-ink">Stock accountability</h2>
                    <p class="text-xs text-muted">Live balance from received transfers, field sales, and returns.</p>
                </div>
                <div class="flex items-center gap-3 text-xs font-semibold">
                    <a href="{{ route('dsrs.stock', $representative) }}" class="text-brand-500 hover:underline">Hand Stock &rarr;</a>
                    <a href="{{ route('dsrs.settlement', $representative) }}" class="text-muted hover:text-ink">Settlement &rarr;</a>
                </div>
            </div>
            <div class="mt-4 grid grid-cols-3 gap-4 text-sm">
                <div>
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Received</span>
                    <p class="mt-0.5 text-lg font-bold text-brand-500 tabular-nums">{{ number_format($receivedQty) }} units</p>
                </div>
                <div>
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Sold</span>
                    <p class="mt-0.5 text-lg font-bold text-success tabular-nums">{{ number_format($soldQty) }} units</p>
                </div>
                <div>
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Remaining</span>
                    <p class="mt-0.5 text-lg font-bold text-ink tabular-nums">{{ number_format($remainingQty) }} units</p>
                </div>
            </div>
        </section>

        {{-- Retailer Payments & Due + Cleared Collections Card --}}
        <section x-data="{ dueTab: 'balances' }" class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
            <div class="flex flex-col gap-3 border-b border-line p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
                <div>
                    <h2 class="text-base sm:text-lg font-bold text-ink">Retailer Payments &amp; Due</h2>
                    <p class="text-xs text-muted">How much each retailer has paid, remaining due, and cleared collection history.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex rounded-xl border border-line bg-soft/60 p-1 text-xs font-semibold">
                        <button type="button" @click="dueTab = 'balances'"
                                :class="dueTab === 'balances' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:text-ink'"
                                class="rounded-lg px-3 py-1 transition-colors cursor-pointer">
                            Balances
                        </button>
                        <button type="button" @click="dueTab = 'collections'"
                                :class="dueTab === 'collections' ? 'bg-brand-500 text-on-brand shadow-2xs' : 'text-muted hover:text-ink'"
                                class="rounded-lg px-3 py-1 transition-colors cursor-pointer">
                            Due Collections ({{ ($recentCollections ?? collect())->count() }})
                        </button>
                    </div>
                    @can('dsr-sales.manage')
                        <a href="{{ route('dsrs.collections', $representative) }}" class="text-xs font-semibold text-brand-500 hover:underline">Record collection &rarr;</a>
                    @endcan
                </div>
            </div>

            <div x-show="dueTab === 'balances'" class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                        <tr>
                            <th class="px-5 py-3">Retailer</th>
                            <th class="px-4 py-3 text-right">Invoices</th>
                            <th class="px-4 py-3 text-right">Total Sales</th>
                            <th class="px-4 py-3 text-right">Paid</th>
                            <th class="px-4 py-3 text-right">Due</th>
                            <th class="px-5 py-3 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse(($retailerBalances ?? collect()) as $row)
                            <tr class="hover:bg-soft/40 transition-colors">
                                <td class="px-5 py-3.5">
                                    <p class="font-semibold text-ink">{{ $row['customer_name'] }}</p>
                                    @if(!empty($row['customer_mobile']))
                                        <p class="text-[11px] text-muted tabular-nums">{{ $row['customer_mobile'] }}</p>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-right text-muted tabular-nums">
                                    {{ number_format((int) $row['invoice_count']) }}
                                </td>
                                <td class="px-4 py-3.5 text-right font-semibold text-ink tabular-nums">
                                    @bdt($row['total_sales'])
                                </td>
                                <td class="px-4 py-3.5 text-right font-semibold text-success tabular-nums">
                                    @bdt($row['total_paid'])
                                </td>
                                <td class="px-4 py-3.5 text-right font-bold tabular-nums {{ $row['total_due'] > 0 ? 'text-danger' : 'text-success' }}">
                                    @if($row['total_due'] > 0)
                                        @bdt($row['total_due'])
                                    @else
                                        <span class="inline-flex items-center rounded-full bg-success/10 px-2.5 py-0.5 text-[11px] font-semibold text-success">Paid</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        @if($row['total_due'] > 0 && auth()->user()?->can('dsr-sales.manage'))
                                            <a href="{{ route('dsrs.collections', ['dsr' => $representative, 'customer_id' => $row['customer_id']]) }}"
                                               class="inline-flex items-center rounded-xl bg-brand-500 px-3 py-1.5 text-xs font-semibold text-on-brand hover:bg-brand-600 transition-colors">
                                                Collect
                                            </a>
                                        @endif
                                        <a href="{{ route('dsrs.ledger', ['dsr' => $representative, 'customer_id' => $row['customer_id'], 'tab' => 'collections']) }}"
                                           class="inline-flex items-center rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink hover:bg-soft transition-colors">
                                            History
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-8 text-center text-xs text-muted">
                                    No retailer sales or collections recorded yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div x-show="dueTab === 'collections'" x-cloak class="overflow-x-auto">
                <table class="min-w-full text-left text-sm">
                    <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                        <tr>
                            <th class="px-5 py-3">Collection Ref</th>
                            <th class="px-4 py-3">Date</th>
                            <th class="px-4 py-3">Retailer</th>
                            <th class="px-4 py-3">Cleared Invoices</th>
                            <th class="px-4 py-3 text-right">Amount</th>
                            <th class="px-5 py-3">Method</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse(($recentCollections ?? collect()) as $collection)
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
                                                        <a href="{{ route('dsrs.invoices.show', [$representative, $allocInv]) }}"
                                                           class="inline-flex items-center gap-1 rounded-lg border border-line bg-soft/60 px-2 py-0.5 text-[11px] tabular-nums hover:border-brand-500/40 hover:bg-brand-500/5 transition-colors">
                                                            <span class="font-semibold text-brand-500 underline-offset-2 hover:underline">{{ $allocInv->invoice_no }}</span>
                                                            <span class="text-muted">@bdt($allocation->amount)</span>
                                                            @if((float) $allocInv->due_amount <= 0)
                                                                <span class="font-bold text-success">· Cleared</span>
                                                            @else
                                                                <span class="font-semibold text-warning">· Due @bdt($allocInv->due_amount)</span>
                                                            @endif
                                                        </a>
                                                        <a href="{{ route('dsrs.invoices.print', [$representative, $allocInv]) }}" target="_blank"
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
                                <td class="px-4 py-3.5 text-right font-bold text-success tabular-nums">@bdt($collection->amount)</td>
                                <td class="px-5 py-3.5"><span class="inline-flex rounded-full bg-soft px-2.5 py-0.5 text-xs font-semibold text-ink">{{ $collection->method->label() }}</span></td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-8 text-center text-xs text-muted">
                                    No due collections recorded yet.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Recent Stock Movements Table (with per-row Print) --}}
        @include('dsr.partials.stock-movements-table', [
            'movementTimeline' => $movementTimeline ?? collect(),
            'title' => 'Recent stock movements',
            'subtitle' => 'Latest incoming transfers, field sales, returns, and individual product print slips.',
        ])
    @elseif(!auth()->user()?->isFieldRepresentative())
    {{-- Top Breadcrumb & Executive Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <nav class="mb-2 flex items-center gap-1.5 text-xs text-muted" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <span class="text-muted">Field Operations</span>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">DSR / SR Dashboard</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">DSR / SR Dashboard</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                    <span class="size-1.5 rounded-full bg-brand-500"></span>
                    {{ number_format($metrics['active_representatives']) }} active {{ Str::plural('representative', $metrics['active_representatives']) }}
                </span>
            </div>
            <p class="mt-1 text-xs sm:text-sm text-muted">Start today’s visit, sale, collection, stock, deposit, or settlement workflow.</p>
        </div>

        <div class="flex flex-wrap items-center gap-2.5 shrink-0">
            @if($profiles->count() === 1 && ($representative = $profiles->first()) && ($representative->isDsr() || $representative->isSr()))
                <a href="{{ route('dsrs.stock-transfers', $representative) }}"
                   class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-warning/30 bg-warning/10 px-3.5 py-2.5 text-xs font-semibold text-warning shadow-2xs hover:bg-warning/15 transition-colors sm:text-sm">
                    <x-icon name="truck" class="size-4" />
                    <span>Incoming stock</span>
                    @if(($metrics['pending_stock_transfers'] ?? 0) > 0)
                        <span class="rounded-full bg-warning px-2 py-0.5 text-[11px] font-bold text-on-brand tabular-nums">{{ number_format($metrics['pending_stock_transfers']) }}</span>
                    @endif
                </a>
            @endif
            @can('dsr-settlements.manage')
                <a href="{{ route('dsrs.deposits.queue') }}"
                   class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:border-brand-500/40 transition-colors">
                    <x-icon name="wallet" class="size-4 text-muted" />
                    <span>Deposit Queue</span>
                    @if(($metrics['pending_deposits'] ?? 0) > 0)
                        <span class="rounded-full bg-warning/15 px-2 py-0.5 text-[11px] font-bold text-warning tabular-nums">@bdt($metrics['pending_deposits'])</span>
                    @endif
                </a>
                <a href="{{ route('dsrs.settlements.queue') }}"
                   class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:border-brand-500/40 transition-colors">
                    <x-icon name="taxes" class="size-4 text-muted" />
                    <span>Settlements</span>
                    @if(($metrics['pending_settlements'] ?? 0) > 0)
                        <span class="rounded-full bg-brand-500/15 px-2 py-0.5 text-[11px] font-bold text-brand-500 tabular-nums">{{ number_format($metrics['pending_settlements']) }}</span>
                    @endif
                </a>
            @endcan
            @can('dsr-stock.manage')
                <a href="{{ route('dsrs.stock-returns.index') }}"
                   class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:border-brand-500/40 transition-colors">
                    <x-icon name="box" class="size-4 text-muted" />
                    <span>Stock Returns</span>
                </a>
            @endcan
            @can('dsr.view')
                <a href="{{ route('dsrs.finance.index') }}"
                   class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-3.5 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:border-brand-500/40 transition-colors">
                    <x-icon name="charts" class="size-4 text-muted" />
                    <span>Finance Ledger</span>
                </a>
            @endcan
            @can('dsr.manage')
                <a href="{{ route('users.create') }}"
                   class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                    <x-icon name="plus" class="size-4" />
                    <span>Create SR / DSR User</span>
                </a>
            @endcan
        </div>
    </div>

    {{-- 4-Card Field Intelligence Strip --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        {{-- Card 1: Field Force --}}
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card lift flex flex-col justify-between">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Active Representatives</span>
                    <p class="mt-1.5 text-2xl sm:text-3xl font-bold tracking-tight text-ink tabular-nums">
                        {{ number_format($metrics['active_representatives']) }}
                    </p>
                </div>
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="drivers" class="size-5" />
                </div>
            </div>
            <div class="mt-3 flex flex-wrap items-center gap-2 text-xs text-muted">
                <span class="inline-flex items-center rounded-full bg-brand-500/10 px-2.5 py-0.5 text-[11px] font-semibold text-brand-500 tabular-nums">
                    {{ number_format($metrics['total_dsrs']) }} DSR
                </span>
                <span class="inline-flex items-center rounded-full bg-soft px-2.5 py-0.5 text-[11px] font-semibold text-ink tabular-nums">
                    {{ number_format($metrics['total_srs']) }} SR
                </span>
                <span>· {{ number_format($metrics['pending_settlements']) }} awaiting review</span>
            </div>
        </div>

        {{-- Card 2: Field Sales --}}
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card lift flex flex-col justify-between">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Sales Today</span>
                    <p class="mt-1.5 text-2xl sm:text-3xl font-bold tracking-tight text-ink tabular-nums">
                        @bdt($metrics['sales_today'] ?? 0)
                    </p>
                </div>
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                    <x-icon name="trend-up" class="size-5" />
                </div>
            </div>
            <div class="mt-3 flex items-center justify-between text-xs text-muted">
                <span>This month</span>
                <strong class="font-semibold text-ink tabular-nums">@bdt($metrics['sales_month'] ?? 0)</strong>
            </div>
        </div>

        {{-- Card 3: Collections & Cash Held --}}
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card lift flex flex-col justify-between">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Cash Held by Reps</span>
                    <p class="mt-1.5 text-2xl sm:text-3xl font-bold tracking-tight text-ink tabular-nums">
                        @bdt($metrics['cash_held'] ?? 0)
                    </p>
                </div>
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-warning/10 text-warning ring-1 ring-warning/20">
                    <x-icon name="wallet" class="size-5" />
                </div>
            </div>
            <div class="mt-3 flex items-center justify-between gap-2 text-xs text-muted">
                <span>Today’s collections: <strong class="text-success tabular-nums">@bdt($metrics['collections_today'] ?? 0)</strong></span>
                @if(($metrics['pending_deposits'] ?? 0) > 0)
                    <span class="rounded-full bg-warning/15 px-2 py-0.5 text-[11px] font-semibold text-warning tabular-nums">@bdt($metrics['pending_deposits']) pending</span>
                @endif
            </div>
        </div>

        {{-- Card 4: Stock & Retailer Due --}}
        <div class="rounded-3xl border border-line bg-surface p-5 shadow-card lift flex flex-col justify-between">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <span class="text-[11px] font-semibold uppercase tracking-wider text-muted">Retailer Due</span>
                    <p class="mt-1.5 text-2xl sm:text-3xl font-bold tracking-tight text-danger tabular-nums">
                        @bdt($metrics['retailer_due'] ?? 0)
                    </p>
                </div>
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-danger/10 text-danger ring-1 ring-danger/20">
                    <x-icon name="box" class="size-5" />
                </div>
            </div>
            <div class="mt-3 flex items-center justify-between text-xs text-muted">
                <span>Assigned stock value</span>
                <strong class="font-semibold text-ink tabular-nums">@bdt($metrics['stock_value'] ?? 0)</strong>
            </div>
        </div>
    </div>

    {{-- Single-Representative Featured Workspace & Quick Actions --}}
    @if($profiles->count() === 1 && ($profile = $profiles->first()))
        <section class="rounded-3xl border border-brand-500/25 bg-surface p-5 sm:p-6 shadow-card">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-4 min-w-0">
                    <x-avatar :name="$profile->user?->name ?? 'Rep'" size="lg" />
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-lg font-bold text-ink truncate">{{ $profile->user?->name }}</h2>
                            <span class="inline-flex items-center rounded-full bg-brand-500/15 px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider text-brand-500">
                                {{ strtoupper($profile->representative_type ?? 'dsr') }}
                            </span>
                            <span class="inline-flex items-center rounded-full bg-soft px-2.5 py-0.5 text-[11px] font-semibold text-muted border border-line">
                                {{ $profile->dsr_no }}
                            </span>
                        </div>
                        <p class="mt-1 text-xs sm:text-sm text-muted">
                            {{ $profile->settlement_frequency_label }} settlement
                            @if($profile->territory)
                                · Territory: <strong class="text-ink">{{ $profile->territory }}</strong>
                            @endif
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2.5 shrink-0">
                    <a href="{{ route('dsrs.settlement', $profile) }}"
                       class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors">
                        <x-icon name="taxes" class="size-4 text-muted" />
                        <span>Settlement</span>
                    </a>
                    <a href="{{ route('dsrs.ledger', $profile) }}"
                       class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors">
                        <span>Open field workspace</span>
                        <x-icon name="arrow-up-right" class="size-4" />
                    </a>
                </div>
            </div>
        </section>

        <section class="space-y-3">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">Daily actions</h2>
                <p class="text-xs sm:text-sm text-muted">Jump directly into a field task or use the full field workspace for transaction history.</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                @can('dsr-sales.manage')
                    <a href="{{ route('dsrs.sales', $profile) }}"
                       class="group rounded-3xl border border-line bg-surface p-5 shadow-card lift transition-all hover:border-brand-500/40">
                        <div class="flex items-center justify-between">
                            <span class="flex size-10 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                                <x-icon name="cart" class="size-5" />
                            </span>
                            <x-icon name="arrow-up-right" class="size-4 text-muted group-hover:text-brand-500 transition-colors" />
                        </div>
                        <h3 class="mt-4 text-sm font-bold text-ink">Visit retailer</h3>
                        <p class="mt-1 text-xs text-muted">Search a retailer and record a field sale.</p>
                    </a>

                    <a href="{{ route('dsrs.collections', $profile) }}"
                       class="group rounded-3xl border border-line bg-surface p-5 shadow-card lift transition-all hover:border-brand-500/40">
                        <div class="flex items-center justify-between">
                            <span class="flex size-10 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                                <x-icon name="payments" class="size-5" />
                            </span>
                            <x-icon name="arrow-up-right" class="size-4 text-muted group-hover:text-brand-500 transition-colors" />
                        </div>
                        <h3 class="mt-4 text-sm font-bold text-ink">Record collection</h3>
                        <p class="mt-1 text-xs text-muted">Allocate payments against open retailer invoices.</p>
                    </a>

                    <a href="{{ route('dsrs.retailers.create', $profile) }}"
                       class="group rounded-3xl border border-line bg-surface p-5 shadow-card lift transition-all hover:border-brand-500/40">
                        <div class="flex items-center justify-between">
                            <span class="flex size-10 items-center justify-center rounded-2xl bg-soft text-brand-500 ring-1 ring-brand-500/20">
                                <x-icon name="store" class="size-5" />
                            </span>
                            <x-icon name="arrow-up-right" class="size-4 text-muted group-hover:text-brand-500 transition-colors" />
                        </div>
                        <h3 class="mt-4 text-sm font-bold text-ink">New retailer</h3>
                        <p class="mt-1 text-xs text-muted">Create a provisional retailer safely in the field.</p>
                    </a>
                @else
                    <a href="{{ route('dsrs.ledger', $profile) }}"
                       class="group rounded-3xl border border-line bg-surface p-5 shadow-card lift transition-all hover:border-brand-500/40">
                        <div class="flex items-center justify-between">
                            <span class="flex size-10 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                                <x-icon name="cart" class="size-5" />
                            </span>
                            <x-icon name="arrow-up-right" class="size-4 text-muted group-hover:text-brand-500 transition-colors" />
                        </div>
                        <h3 class="mt-4 text-sm font-bold text-ink">Visit retailer</h3>
                        <p class="mt-1 text-xs text-muted">Search a retailer and review sales &amp; collections.</p>
                    </a>
                @endcan

                @if($profile->isDsr() || $profile->isSr())
                    @can('inventory.view')
                        <a href="{{ route('dsrs.stock', $profile) }}"
                           class="group rounded-3xl border border-line bg-surface p-5 shadow-card lift transition-all hover:border-brand-500/40">
                            <div class="flex items-center justify-between">
                                <span class="flex size-10 items-center justify-center rounded-2xl bg-warning/10 text-warning ring-1 ring-warning/20">
                                    <x-icon name="box" class="size-5" />
                                </span>
                                <x-icon name="arrow-up-right" class="size-4 text-muted group-hover:text-brand-500 transition-colors" />
                            </div>
                            <h3 class="mt-4 text-sm font-bold text-ink">Manage hand stock</h3>
                            <p class="mt-1 text-xs text-muted">Review stock and submit warehouse return requests.</p>
                        </a>
                    @endcan

                    @canany(['dsr-deposits.submit', 'dsr-settlements.manage'])
                        <a href="{{ route('dsrs.deposits', $profile) }}"
                           class="group rounded-3xl border border-line bg-surface p-5 shadow-card lift transition-all hover:border-brand-500/40">
                            <div class="flex items-center justify-between">
                                <span class="flex size-10 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                                    <x-icon name="wallet" class="size-5" />
                                </span>
                                <x-icon name="arrow-up-right" class="size-4 text-muted group-hover:text-brand-500 transition-colors" />
                            </div>
                            <h3 class="mt-4 text-sm font-bold text-ink">Submit deposit</h3>
                            <p class="mt-1 text-xs text-muted">Submit held field cash for office approval.</p>
                        </a>
                    @endcanany
                @endif
            </div>
        </section>

        <section class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6">
            <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
                <div>
                    <h2 class="text-base sm:text-lg font-bold text-ink">Stock accountability</h2>
                    <p class="text-xs text-muted">Live quantities from accepted issues, posted field sales, and all stock adjustments.</p>
                </div>
                <a href="{{ route('dsrs.stock', $profile) }}" class="text-xs font-semibold text-brand-500 hover:text-brand-600 transition-colors">Open stock ledger &rarr;</a>
            </div>
            <div class="mt-4 grid gap-3 sm:grid-cols-3">
                <div class="rounded-2xl border border-brand-500/20 bg-brand-500/5 p-4">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-brand-500">Received</p>
                    <p class="mt-1 text-2xl font-extrabold text-ink tabular-nums">{{ number_format((int) ($profile->received_stock_quantity ?? 0)) }}</p>
                    <p class="text-xs text-muted">units handed over</p>
                </div>
                <div class="rounded-2xl border border-success/20 bg-success/5 p-4">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-success">Sold</p>
                    <p class="mt-1 text-2xl font-extrabold text-ink tabular-nums">{{ number_format(abs((int) ($profile->sold_stock_quantity ?? 0))) }}</p>
                    <p class="text-xs text-muted">posted field sales</p>
                </div>
                <div class="rounded-2xl border border-warning/25 bg-warning/5 p-4">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-warning">Remaining</p>
                    <p class="mt-1 text-2xl font-extrabold text-ink tabular-nums">{{ number_format(max(0, (int) ($profile->remaining_stock_quantity ?? 0))) }}</p>
                    <p class="text-xs text-muted">units in hand</p>
                </div>
            </div>
        </section>
    @endif

    {{-- Representatives Table --}}
    <section class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
        <div class="flex flex-col gap-2 border-b border-line p-5 sm:flex-row sm:items-center sm:justify-between sm:p-6">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">Field Representatives</h2>
                <p class="text-xs text-muted">Performance overview, assigned retailers, hand stock, and quick workspace access.</p>
            </div>
            @can('reports.view')
                <a href="{{ route('field-reports.index') }}"
                   class="inline-flex items-center gap-1.5 text-xs font-semibold text-brand-500 hover:text-brand-600 transition-colors">
                    <span>Field Operations Report</span>
                    <x-icon name="arrow-up-right" class="size-3.5" />
                </a>
            @endcan
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-5 py-3.5">Representative</th>
                        <th class="px-4 py-3.5">Type</th>
                        <th class="px-4 py-3.5">Settlement</th>
                        <th class="px-4 py-3.5 text-right">Assigned Retailers</th>
                        <th class="px-4 py-3.5 text-right">Received</th>
                        <th class="px-4 py-3.5 text-right">Sold</th>
                        <th class="px-4 py-3.5 text-right">Remaining</th>
                        <th class="px-4 py-3.5 text-right">Posted Sales</th>
                        <th class="px-4 py-3.5 text-right">Collections</th>
                        <th class="px-5 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse ($profiles as $profile)
                        <tr class="hover:bg-soft/40 transition-colors">
                            <td class="px-5 py-4">
                                <div class="flex items-center gap-3">
                                    <x-avatar :name="$profile->user?->name ?? 'Rep'" size="md" />
                                    <div class="min-w-0">
                                        <a href="{{ route('dsrs.ledger', $profile) }}" class="block truncate font-semibold text-ink hover:text-brand-500 transition-colors">
                                            {{ $profile->user?->name }}
                                        </a>
                                        <p class="text-xs text-muted tabular-nums">
                                            {{ $profile->dsr_no }}@if($profile->territory) · {{ $profile->territory }}@endif
                                        </p>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-4">
                                @php $repType = strtoupper($profile->representative_type ?? 'dsr'); @endphp
                                <span class="inline-flex items-center rounded-full px-2.5 py-1 text-[11px] font-bold uppercase tracking-wider {{ $repType === 'DSR' ? 'bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20' : 'bg-soft text-ink ring-1 ring-line' }}">
                                    {{ $repType }}
                                </span>
                            </td>
                            <td class="px-4 py-4 text-muted">
                                {{ $profile->settlement_frequency_label }}
                            </td>
                            <td class="px-4 py-4 text-right font-semibold text-ink tabular-nums">
                                {{ number_format((int) $profile->retailers_count) }}
                            </td>
                            <td class="px-4 py-4 text-right font-semibold text-brand-500 tabular-nums">
                                {{ number_format((int) ($profile->received_stock_quantity ?? 0)) }} <span class="text-xs font-normal text-muted">units</span>
                            </td>
                            <td class="px-4 py-4 text-right font-semibold text-success tabular-nums">
                                {{ number_format(abs((int) ($profile->sold_stock_quantity ?? 0))) }} <span class="text-xs font-normal text-muted">units</span>
                            </td>
                            <td class="px-4 py-4 text-right font-semibold text-warning tabular-nums">
                                {{ number_format(max(0, (int) ($profile->remaining_stock_quantity ?? 0))) }} <span class="text-xs font-normal text-muted">units</span>
                            </td>
                            <td class="px-4 py-4 text-right font-semibold text-ink tabular-nums">
                                @bdt($profile->posted_sales_total ?? 0)
                            </td>
                            <td class="px-4 py-4 text-right font-semibold text-success tabular-nums">
                                @bdt($profile->collections_sum_amount ?? 0)
                            </td>
                            <td class="px-5 py-4 text-right">
                                <div class="inline-flex items-center justify-end gap-2">
                                    <a href="{{ route('dsrs.settlement', $profile) }}"
                                       class="rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink hover:bg-soft transition-colors">
                                        Settlement
                                    </a>
                                    <a href="{{ route('dsrs.ledger', $profile) }}"
                                       class="rounded-xl bg-brand-500 px-3 py-1.5 text-xs font-semibold text-on-brand hover:bg-brand-600 transition-colors">
                                        Open portal
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-5 py-12 text-center">
                                <x-empty-state message="No field representatives found." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($profiles->hasPages())
            <div class="border-t border-line px-5 py-4">
                <x-pagination :paginator="$profiles" />
            </div>
        @endif
    </section>
    @endif
</div>
@endsection
