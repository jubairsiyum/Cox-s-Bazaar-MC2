@extends('layouts.app')

@section('title', 'Stock Transfer ' . $transfer->reference_no . ' — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Stock Transfers')

@section('content')
@php
    $transferStatus = $transfer->displayStatusFor(auth()->user());
    $itemsSubtotal = $transfer->items->sum('subtotal');
    $totalUnits = $transfer->items->sum('quantity');
    $isParentRequest = $transfer->is_request && $transfer->parent_transfer_id === null;
    $hasDispatches = $transfer->dispatches->isNotEmpty();
    $inTransitDispatches = $transfer->dispatches->where('status', \App\Enums\StockTransferStatus::InTransit);
    $totalRequestedUnits = $transfer->items->sum(fn ($item) => $item->requestedQty());
    $totalDispatchedUnits = $hasDispatches
        ? $transfer->items->sum(fn ($item) => $item->dispatchedQty())
        : ($transfer->status->hasLeftSource() ? $totalUnits : $transfer->items->sum(fn ($item) => $item->dispatchedQty()));
    $totalReceivedUnits = $transfer->items->sum(fn ($item) => $item->receivedQty());
    $totalInTransitUnits = max(0, $totalDispatchedUnits - $totalReceivedUnits);
    $totalRemainingUnits = max(0, $totalRequestedUnits - $totalDispatchedUnits);

    $canDecide = in_array($transfer->status, [\App\Enums\StockTransferStatus::Draft, \App\Enums\StockTransferStatus::InTransit, \App\Enums\StockTransferStatus::Requested], true);
    $canApprove = auth()->user()?->can('approve', $transfer) && $canDecide;
    $canReject = auth()->user()?->can('reject', $transfer) && $canDecide && ! $hasDispatches;
    $canCancel = auth()->user()?->can('cancel', $transfer) && in_array($transfer->status, [\App\Enums\StockTransferStatus::Draft, \App\Enums\StockTransferStatus::InTransit], true) && ! $hasDispatches;
    $isRequestDispatchStep = $transfer->is_request && $transfer->status === \App\Enums\StockTransferStatus::Requested;
    $isReceiveStep = $transfer->status === \App\Enums\StockTransferStatus::InTransit;
    $isRepresentativeReceipt = $transfer->isRepresentativeTransfer()
        && in_array($transfer->status, [\App\Enums\StockTransferStatus::Draft, \App\Enums\StockTransferStatus::InTransit], true);
    $companyName = \App\Models\Setting::get('company_name', config('app.name', "Cox's Bazaar Mobile Center"));
    $companyAddress = \App\Models\Setting::get('company_address', "Cox's Bazaar, Chittagong, Bangladesh");
    $companyPhone = \App\Models\Setting::get('company_phone', '+880 1800-000000');

    $viewer = auth()->user();
    $canViewTransferIndex = $viewer?->can('viewAny', \App\Models\StockTransfer::class) ?? false;
    $backProfile = $viewer?->dsrProfile ?? ($transfer->toDsrProfile && $viewer?->can('view', $transfer->toDsrProfile) ? $transfer->toDsrProfile : null);
    $backRoute = $canViewTransferIndex
        ? route('stock-transfers.index')
        : ($backProfile !== null ? route('dsrs.stock-transfers', $backProfile) : route('dashboard'));
    $backSectionLabel = $canViewTransferIndex ? 'Stock Transfers' : 'Incoming Stock';
@endphp

<style>
    .print-only { display: none; }
    @media print {
        @page { margin: 12mm 15mm 15mm 15mm; size: A4 portrait; }
        html, body, html.dark {
            --canvas: #ffffff !important;
            --shell: #ffffff !important;
            --surface: #ffffff !important;
            --soft: #f8fafc !important;
            --ink: #0f172a !important;
            --muted: #475569 !important;
            --line: #cbd5e1 !important;
            color-scheme: light !important;
            background: #ffffff !important;
            color: #0f172a !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        header, aside, nav, .no-print { display: none !important; }
        main { padding: 0 !important; margin: 0 !important; background: #ffffff !important; }
        .print-only { display: block !important; }
        .print-sheet-reset, .rounded-3xl, .rounded-2xl {
            box-shadow: none !important;
            background: #ffffff !important;
            color: #0f172a !important;
            border-color: #cbd5e1 !important;
        }
        table.data-table thead th {
            background-color: #1e293b !important;
            color: #ffffff !important;
            border: 1px solid #1e293b !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        table.data-table tbody td {
            border-color: #e2e8f0 !important;
            color: #0f172a !important;
        }
    }
</style>

<div x-data="{ confirmModal: { open: false, kind: 'approve' }, availableModalOpen: false }" class="space-y-6">

    {{-- Unified Light-Paper Letterhead (Print Mode Only) --}}
    <div class="print-only" style="padding-bottom: 16px; border-bottom: 2px solid #1e3a8a; margin-bottom: 16px;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px;">
            <div style="display: flex; align-items: center; gap: 14px;">
                <img src="{{ asset('cmc2-logo.jpeg') }}" alt="{{ $companyName }}"
                     onerror="this.onerror=null;this.src='{{ asset('images/logo.svg') }}'"
                     style="width: 52px; height: 52px; border-radius: 10px; object-fit: contain; border: 1px solid #e2e8f0; padding: 2px; background: #fff;">
                <div>
                    <h1 style="font-size: 18px; font-weight: 800; color: #0f172a; margin: 0;">{{ $companyName }}</h1>
                    <div style="font-size: 10px; font-weight: 700; color: #2563eb; text-transform: uppercase; letter-spacing: 0.05em; margin-top: 2px;">Distribution &amp; Brand Shop Management</div>
                    <div style="font-size: 10.5px; color: #475569; margin-top: 3px;">{{ $companyAddress }} · {{ $companyPhone }}</div>
                </div>
            </div>
            <div style="text-align: right; border-left: 1px solid #e2e8f0; padding-left: 18px; font-size: 10.5px; color: #475569;">
                <div style="font-size: 16px; font-weight: 800; color: #1e3a8a; text-transform: uppercase; letter-spacing: 0.03em;">Stock Transfer Invoice</div>
                <div style="margin-top: 2px;">Ref No: <strong style="color: #0f172a;">{{ $transfer->reference_no }}</strong></div>
                <div style="margin-top: 2px;">Date: <strong style="color: #0f172a;">{{ $transfer->transfer_date->format('d/m/Y h:i A') }}</strong></div>
                <div style="margin-top: 2px;">Status: <strong style="color: #0f172a;">{{ $transferStatus['label'] }}</strong></div>
            </div>
        </div>
    </div>

    {{-- Executive Header & Action Bar --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between no-print">
        <div>
            <nav class="flex items-center gap-1.5 text-xs text-muted mb-2" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <span class="text-muted">{{ $canViewTransferIndex ? 'Inventory' : 'Field Operations' }}</span>
                <span class="text-muted/60">/</span>
                <a href="{{ $backRoute }}" class="hover:text-brand-500 transition-colors">{{ $backSectionLabel }}</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">{{ $transfer->reference_no }}</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Transfer Invoice</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-bold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                    {{ $transfer->reference_no }}
                </span>
                <x-status-badge :status="$transferStatus['value']" :label="$transferStatus['label']" />
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">
                Dispatched {{ $transfer->transfer_date->format('d M Y, h:i A') }} · {{ number_format($totalUnits) }} {{ Str::plural('unit', $totalUnits) }} across {{ $transfer->items->count() }} {{ Str::plural('line', $transfer->items->count()) }}
            </p>
        </div>

        {{-- Action Bar --}}
        <div class="flex items-center gap-2 flex-wrap shrink-0">
            @if($canApprove)
                @if($isRequestDispatchStep && $stockVerification !== null && $stockVerification['has_any_available'])
                    <button type="button"
                            @click="availableModalOpen = true"
                            class="btn-scale inline-flex items-center gap-1.5 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                        <x-icon name="truck" class="size-4" />
                        <span>Adjust &amp; Send ({{ number_format($stockVerification['total_available_to_transfer']) }})</span>
                    </button>
                @endif
                @if(! $isRequestDispatchStep || $stockVerification === null || $stockVerification['all_covered'])
                    <button type="button"
                            @click="confirmModal = { open: true, kind: 'approve' }"
                            class="btn-scale inline-flex items-center gap-1.5 rounded-2xl bg-success px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:opacity-95 transition-opacity cursor-pointer">
                        <x-icon name="check" class="size-4" />
                        <span>{{ $isRequestDispatchStep ? 'Dispatch All (In Transit)' : ($isRepresentativeReceipt ? 'Approve' : ($isReceiveStep ? 'Receive Stock' : 'Accept / Receive')) }}</span>
                    </button>
                @endif
            @endif

            @if($canReject)
                <button type="button"
                        @click="confirmModal = { open: true, kind: 'reject' }"
                        class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-danger/30 bg-danger/10 px-4 py-2.5 text-xs sm:text-sm font-semibold text-danger hover:bg-danger hover:text-on-brand transition-colors cursor-pointer">
                    <x-svg.x class="size-4" />
                    <span>Reject</span>
                </button>
            @endif

            @if($canCancel)
                <button type="button"
                        @click="confirmModal = { open: true, kind: 'cancel' }"
                        class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-muted hover:text-ink hover:bg-soft transition-colors cursor-pointer">
                    <x-svg.x class="size-4" />
                    <span>Cancel Transfer</span>
                </button>
            @endif

            @if($transfer->created_by === auth()->id() && auth()->user()?->can('withdraw', $transfer))
                <form method="POST" action="{{ route('stock-transfers.withdraw', $transfer) }}"
                      onsubmit="return confirm('Withdraw this stock request? The source will not need to decide on it.')">
                    @csrf
                    @method('PATCH')
                    <button type="submit"
                            class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-muted hover:text-ink hover:bg-soft transition-colors cursor-pointer">
                        <x-svg.x class="size-4" />
                        <span>Withdraw Request</span>
                    </button>
                </form>
            @endif

            @can('update', $transfer)
                <a href="{{ route('stock-transfers.edit', $transfer) }}"
                   class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:border-brand-500 hover:text-brand-500 hover:bg-soft transition-colors">
                    <x-svg.pencil class="size-4 text-muted" />
                    <span>Edit</span>
                </a>
            @endcan

            <button type="button" onclick="window.print()"
                    class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft hover:text-brand-500 transition-colors cursor-pointer">
                <svg class="size-4 text-muted" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                </svg>
                <span>Print Invoice</span>
            </button>

            <a href="{{ $backRoute }}"
               class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-muted hover:text-ink hover:bg-soft transition-colors shadow-2xs">
                <x-svg.arrow-left class="size-4" />
                <span>Back</span>
            </a>
        </div>
    </div>

    @if($transfer->is_request)
        <div class="rounded-2xl border border-brand-500/25 bg-brand-500/5 p-4 text-sm text-ink no-print space-y-2">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <p>
                    <span class="font-bold">{{ $transfer->parentRequest ? 'Dispatch Shipment.' : 'Stock request.' }}</span>
                    {{ $transfer->toLocation?->name ?? 'This branch' }} asked {{ $transfer->fromLocation?->name ?? 'the source location' }} for these products.
                    @if($transfer->status === \App\Enums\StockTransferStatus::Requested)
                        @if($totalInTransitUnits > 0)
                            <strong class="text-brand-500">{{ number_format($totalInTransitUnits) }} {{ Str::plural('unit', $totalInTransitUnits) }} currently In Transit</strong> awaiting receipt at {{ $transfer->toLocation?->name ?? 'the branch' }}.
                        @else
                            Items move to <strong>In Transit</strong> when {{ $transfer->fromLocation?->name ?? 'the source' }} dispatches them, and stock is added once {{ $transfer->toLocation?->name ?? 'the branch' }} confirms receipt.
                        @endif
                    @elseif($transfer->status === \App\Enums\StockTransferStatus::InTransit)
                        Stock has been dispatched and is <strong class="text-brand-500">In Transit</strong>. Confirm receipt below once the goods arrive to add them to {{ $transfer->toLocation?->name ?? 'branch' }} stock.
                    @endif
                </p>

                @if($transfer->parentRequest)
                    <a href="{{ route('stock-transfers.show', $transfer->parentRequest) }}"
                       class="btn-scale shrink-0 inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors">
                        <x-svg.arrow-left class="size-3.5" />
                        <span>View Parent Request {{ $transfer->parentRequest->reference_no }}</span>
                    </a>
                @endif
            </div>

            @if($isParentRequest && ($totalDispatchedUnits > 0 || $hasDispatches))
                <div class="flex items-center gap-2 flex-wrap pt-1 text-xs">
                    <span class="inline-flex items-center rounded-full bg-surface px-2.5 py-0.5 font-semibold text-ink border border-line tabular-nums">
                        Requested: {{ number_format($totalRequestedUnits) }}
                    </span>
                    <span class="inline-flex items-center rounded-full bg-brand-500/10 px-2.5 py-0.5 font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                        In Transit: {{ number_format($totalInTransitUnits) }}
                    </span>
                    <span class="inline-flex items-center rounded-full bg-success/10 px-2.5 py-0.5 font-semibold text-success ring-1 ring-success/20 tabular-nums">
                        Received: {{ number_format($totalReceivedUnits) }}
                    </span>
                    @if($totalRemainingUnits > 0)
                        <span class="inline-flex items-center rounded-full bg-warning/10 px-2.5 py-0.5 font-semibold text-warning ring-1 ring-warning/20 tabular-nums">
                            Remaining: {{ number_format($totalRemainingUnits) }}
                        </span>
                    @endif
                </div>
            @endif

            @if($transfer->status === \App\Enums\StockTransferStatus::Rejected && filled($transfer->rejection_reason))
                <p class="mt-2 text-xs font-semibold text-danger">Rejection reason: {{ $transfer->rejection_reason }}</p>
            @endif
        </div>
    @endif

    {{-- Route Visualization + Approval Audit Grid --}}
    <div class="grid gap-5 lg:grid-cols-12">
        {{-- Origin -> Destination Route Card --}}
        <div class="lg:col-span-7 rounded-3xl border border-line bg-surface p-6 shadow-card flex flex-col justify-between">
            <div class="flex items-center justify-between gap-2 pb-4 border-b border-line">
                <div class="flex items-center gap-2.5">
                    <div class="flex size-9 items-center justify-center rounded-xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                        <x-icon name="truck" class="size-4" />
                    </div>
                    <div>
                        <h2 class="text-sm font-bold text-ink">Transfer Route</h2>
                        <p class="text-[11px] text-muted">Ref {{ $transfer->reference_no }} · {{ $transfer->transfer_date->format('d/m/Y H:i') }}</p>
                    </div>
                </div>
                <x-status-badge :status="$transferStatus['value']" :label="$transferStatus['label']" />
            </div>

            <div class="mt-5 grid grid-cols-1 sm:grid-cols-11 gap-3 items-center">
                {{-- Origin --}}
                <div class="sm:col-span-5 rounded-2xl border border-line bg-soft/60 p-4">
                    <span class="block text-[10px] font-bold uppercase tracking-wider text-muted">Location (From)</span>
                    <div class="mt-1.5 flex items-center gap-2">
                        <x-icon name="warehouse" class="size-4 shrink-0 text-brand-500" />
                        <span class="text-sm font-bold text-ink">{{ $transfer->fromLocation?->name ?? '—' }}</span>
                    </div>
                    @if($transfer->fromLocation?->code)
                        <span class="mt-1 inline-block text-[11px] text-muted">Code: {{ $transfer->fromLocation->code }}</span>
                    @endif
                </div>

                {{-- Flow Arrow --}}
                <div class="sm:col-span-1 flex items-center justify-center">
                    <div class="flex size-9 items-center justify-center rounded-full bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20 rotate-90 sm:rotate-0">
                        <x-svg.arrow-right class="size-4" />
                    </div>
                </div>

                {{-- Destination --}}
                <div class="sm:col-span-5 rounded-2xl border border-brand-500/25 bg-brand-500/5 p-4">
                    <span class="block text-[10px] font-bold uppercase tracking-wider text-brand-500">Location (To)</span>
                    <div class="mt-1.5 flex items-center gap-2">
                        <x-icon name="store" class="size-4 shrink-0 text-brand-500" />
                        <span class="text-sm font-bold text-ink">{{ $transfer->recipientName() }}</span>
                    </div>
                    @if($transfer->toLocation?->code)
                        <span class="mt-1 inline-block text-[11px] text-muted">Code: {{ $transfer->toLocation->code }}</span>
                    @endif
                </div>
            </div>
        </div>

        {{-- Approval Audit & Dispatch Metadata --}}
        <div class="lg:col-span-5 rounded-3xl border border-line bg-surface p-6 shadow-card">
            <div class="flex items-center gap-2.5 pb-4 border-b border-line">
                <div class="flex size-9 items-center justify-center rounded-xl bg-soft text-brand-500 ring-1 ring-line">
                    <x-icon name="roles" class="size-4" />
                </div>
                <div>
                    <h2 class="text-sm font-bold text-ink">Approval & Audit</h2>
                    <p class="text-[11px] text-muted">Sign-off tracking for sender & receiver</p>
                </div>
            </div>

            <dl class="mt-4 grid grid-cols-2 gap-4 text-xs">
                <div>
                    <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Approval Status</dt>
                    <dd class="mt-1 font-bold text-ink">
                        @if($transfer->approved_at)
                            <span class="inline-flex items-center gap-1 text-success">
                                <x-icon name="check" class="size-3.5" />
                                Approved
                            </span>
                        @elseif($transfer->status === \App\Enums\StockTransferStatus::Rejected)
                            <span class="inline-flex items-center gap-1 text-danger">
                                <x-svg.x class="size-3.5" />
                                Rejected
                            </span>
                        @elseif($transfer->status === \App\Enums\StockTransferStatus::Cancelled)
                            <span class="inline-flex items-center gap-1 text-danger">
                                <x-svg.x class="size-3.5" />
                                Cancelled
                            </span>
                        @else
                            <span class="inline-flex items-center gap-1 text-warning">
                                Awaiting Approval
                            </span>
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Sent By</dt>
                    <dd class="mt-1 font-semibold text-ink">{{ $transfer->creator?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Approved / Received By</dt>
                    <dd class="mt-1 font-semibold text-ink">{{ $transfer->approver?->name ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Approved At</dt>
                    <dd class="mt-1 font-semibold text-ink tabular-nums">{{ $transfer->approved_at?->format('d/m/Y H:i') ?? '—' }}</dd>
                </div>
            </dl>
        </div>
    </div>

    {{-- Super Admin: Branch & Source Stock Verification --}}
    @if($stockVerification !== null)
        <div class="rounded-2xl border {{ $stockVerification['all_covered'] ? 'border-emerald-200/90 dark:border-emerald-500/25 bg-gradient-to-r from-emerald-50/90 via-surface to-surface dark:from-emerald-500/10 dark:via-surface dark:to-surface' : 'border-amber-200/90 dark:border-amber-500/25 bg-gradient-to-r from-amber-50/90 via-surface to-surface dark:from-amber-500/10 dark:via-surface dark:to-surface' }} p-4 shadow-2xs flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 no-print">
            <div class="flex items-start sm:items-center gap-3">
                <div class="flex size-9 shrink-0 items-center justify-center rounded-xl {{ $stockVerification['all_covered'] ? 'bg-emerald-100 text-emerald-700 ring-1 ring-emerald-200/90 dark:bg-emerald-500/15 dark:text-emerald-400 dark:ring-emerald-500/25' : 'bg-amber-100 text-amber-600 ring-1 ring-amber-200/90 dark:bg-amber-500/15 dark:text-amber-400 dark:ring-amber-500/25' }}">
                    <x-icon name="warehouse" class="size-4" />
                </div>
                <div class="text-xs sm:text-sm">
                    <p class="font-bold text-ink">
                        Stock Verification (Super Admin)
                        <span class="ml-1.5 inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $stockVerification['all_covered'] ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-500/15 dark:text-emerald-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-500/15 dark:text-amber-300' }}">
                            {{ $stockVerification['all_covered'] ? 'Source stock covers all lines' : $stockVerification['shortfall_lines'] . ' ' . Str::plural('line', $stockVerification['shortfall_lines']) . ' short at source' }}
                        </span>
                    </p>
                    <p class="text-xs text-muted mt-0.5">
                        Compare <strong class="text-ink">{{ $transfer->toLocation?->name ?? 'requesting branch' }}</strong>'s current stock against <strong class="text-ink">{{ $transfer->fromLocation?->name ?? 'source' }}</strong>'s available stock below.
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2 flex-wrap shrink-0">
                @if($canApprove && $isRequestDispatchStep && $stockVerification['has_any_available'])
                    <button type="button"
                            @click="availableModalOpen = true"
                            class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-brand-500 px-3.5 py-2 text-xs font-semibold text-on-brand shadow-2xs hover:bg-brand-600 transition-colors cursor-pointer">
                        <x-icon name="truck" class="size-3.5" />
                        <span>Adjust &amp; Send</span>
                    </button>
                @endif

                @if($stockVerification['restock_items'] !== [])
                    @can('create', \App\Models\PurchaseOrder::class)
                        <a href="{{ route('purchase-orders.create', ['items' => $stockVerification['restock_items'], 'location_id' => $transfer->from_location_id]) }}"
                           class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-amber-300/90 bg-amber-50 px-3.5 py-2 text-xs font-semibold text-amber-800 hover:bg-amber-600 hover:text-white dark:border-amber-500/35 dark:bg-amber-500/15 dark:text-amber-300 dark:hover:bg-amber-500 dark:hover:text-slate-950 transition-colors">
                            <x-icon name="cart" class="size-3.5" />
                            <span>Restock from Supplier</span>
                        </a>
                    @endcan
                @endif

                @if($transfer->to_location_id)
                    <a href="{{ route('branches.show', $transfer->to_location_id) }}"
                       class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3.5 py-2 text-xs font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors">
                        <span>Open {{ $transfer->toLocation?->name ?? 'Branch' }} Profile</span>
                        <x-icon name="arrow-up-right" class="size-3.5" />
                    </a>
                @endif
            </div>
        </div>
    @endif

    {{-- Line Items & Cost Breakdown --}}
    <div class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-6 py-4 bg-surface">
            <div>
                <h2 class="text-base font-bold text-ink">Transferred Items</h2>
                <p class="text-xs text-muted mt-0.5">Stock Transfer {{ $transfer->reference_no }} · {{ $transfer->items->count() }} {{ Str::plural('product', $transfer->items->count()) }}</p>
            </div>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-soft px-3 py-1 text-xs font-semibold text-ink border border-line tabular-nums">
                {{ number_format($totalUnits) }} total {{ Str::plural('unit', $totalUnits) }}
            </span>
        </div>

        <div class="table-wrap max-w-full overflow-x-auto border-0 rounded-none">
            <table class="data-table w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-line bg-canvas/40 text-xs font-bold text-muted uppercase tracking-wider">
                        <th class="py-3.5 px-4 w-12 text-center">#</th>
                        <th class="py-3.5 px-4">Product</th>
                        <th class="py-3.5 px-4 text-end">{{ $isParentRequest ? 'Requested' : 'Quantity' }}</th>
                        @if($isParentRequest)
                            <th class="py-3.5 px-4 text-end no-print">Sent</th>
                            <th class="py-3.5 px-4 text-end no-print">Received</th>
                            <th class="py-3.5 px-4 text-end no-print">Remaining</th>
                        @endif
                        @if($stockVerification !== null)
                            <th class="py-3.5 px-4 text-end no-print">At {{ $transfer->toLocation?->name ?? 'Branch' }}</th>
                            <th class="py-3.5 px-4 text-end no-print">At {{ $transfer->fromLocation?->name ?? 'Source' }}</th>
                        @endif
                        <th class="py-3.5 px-4 text-end">Unit Price</th>
                        <th class="py-3.5 px-4 text-end">Subtotal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-surface">
                    @forelse($transfer->items as $index => $item)
                        @php
                            $verified = $stockVerification['items'][$item->unit_id] ?? null;
                            $reqQty = $item->requestedQty();
                            $sentQty = $hasDispatches
                                ? $item->dispatchedQty()
                                : ($transfer->status->hasLeftSource() ? (int) $item->quantity : $item->dispatchedQty());
                            $recQty = $transfer->status === \App\Enums\StockTransferStatus::Received
                                ? (int) $item->quantity
                                : $item->receivedQty();
                            $inTransitItemQty = max(0, $sentQty - $recQty);
                            $remQty = max(0, $reqQty - $sentQty);
                            $imeiText = $item->productUnits->map(fn ($productUnit) => collect([
                                $productUnit->imei_1 ? 'IMEI 1: '.$productUnit->imei_1 : null,
                                $productUnit->imei_2 ? 'IMEI 2: '.$productUnit->imei_2 : null,
                            ])->filter()->implode(' / '))->filter()->implode(', ');
                        @endphp
                        <tr class="hover:bg-soft/40 transition-colors">
                            <td class="py-4 px-4 text-xs font-semibold text-muted text-center tabular-nums">{{ $index + 1 }}</td>
                            <td class="py-4 px-4">
                                <div class="text-sm font-semibold text-ink">{{ $item->unit?->displayName() ?? 'Unknown product' }}</div>
                                @if($item->unit?->unit)
                                    <span class="mt-0.5 inline-flex items-center rounded-md bg-soft px-1.5 py-0.5 text-[11px] font-medium text-muted border border-line">
                                        {{ $item->unit->unit }}
                                    </span>
                                @endif
                                @if($imeiText !== '')
                                    <div class="mt-1 text-[11px] font-medium text-muted tabular-nums">{{ $imeiText }}</div>
                                @endif
                            </td>
                            <td class="py-4 px-4 text-end text-sm font-bold text-ink tabular-nums">{{ number_format($isParentRequest ? $reqQty : $item->quantity) }}</td>
                            @if($isParentRequest)
                                <td class="py-4 px-4 text-end whitespace-nowrap no-print">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold tabular-nums {{ $sentQty > 0 ? 'bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20' : 'bg-soft text-muted border border-line' }}">
                                        {{ number_format($sentQty) }}
                                    </span>
                                    @if($inTransitItemQty > 0)
                                        <span class="mt-1 block text-[10px] font-semibold text-warning tabular-nums">{{ number_format($inTransitItemQty) }} in transit</span>
                                    @endif
                                </td>
                                <td class="py-4 px-4 text-end whitespace-nowrap no-print">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold tabular-nums {{ $recQty > 0 ? 'bg-success/10 text-success ring-1 ring-success/20' : 'bg-soft text-muted border border-line' }}">
                                        {{ number_format($recQty) }}
                                    </span>
                                </td>
                                <td class="py-4 px-4 text-end whitespace-nowrap no-print">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold tabular-nums {{ $remQty > 0 ? 'bg-warning/10 text-warning ring-1 ring-warning/20' : 'bg-success/10 text-success ring-1 ring-success/20' }}">
                                        {{ number_format($remQty) }}
                                    </span>
                                </td>
                            @endif
                            @if($stockVerification !== null && $verified !== null)
                                @php
                                    $destStock = $verified['destination_stock'];
                                    $srcStock = $verified['source_stock'];
                                    $isDestLow = $destStock <= $stockVerification['threshold'];
                                    $isCovered = $verified['shortfall'] === 0;
                                @endphp
                                <td class="py-4 px-4 text-end whitespace-nowrap no-print">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold tabular-nums {{ $destStock <= 0 ? 'bg-danger/10 text-danger ring-1 ring-danger/20' : ($isDestLow ? 'bg-warning/10 text-warning ring-1 ring-warning/20' : 'bg-soft text-ink border border-line') }}">
                                        {{ number_format($destStock) }} {{ $item->unit?->unit ?? 'Pcs' }}
                                    </span>
                                </td>
                                <td class="py-4 px-4 text-end whitespace-nowrap no-print">
                                    <div class="inline-flex items-center justify-end gap-2">
                                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold tabular-nums {{ $isCovered ? 'bg-success/10 text-success ring-1 ring-success/20' : 'bg-danger/10 text-danger ring-1 ring-danger/20' }}">
                                            {{ number_format($srcStock) }} {{ $item->unit?->unit ?? 'Pcs' }}
                                            @if(!$isCovered)
                                                · Short {{ number_format($verified['shortfall']) }}
                                            @endif
                                        </span>
                                        @if($verified['needs_restock'])
                                            @can('create', \App\Models\PurchaseOrder::class)
                                                <a href="{{ route('purchase-orders.create', ['unit_id' => $item->unit_id, 'qty' => max(1, $verified['shortfall'] ?: ($stockVerification['threshold'] - $srcStock + 5)), 'location_id' => $transfer->from_location_id]) }}"
                                                   class="btn-scale inline-flex items-center gap-1 rounded-lg border border-warning/40 bg-warning/10 px-2 py-1 text-[11px] font-semibold text-warning hover:bg-warning hover:text-on-brand transition-colors"
                                                   title="Restock from supplier">
                                                    <x-icon name="cart" class="size-3" />
                                                    <span>Restock</span>
                                                </a>
                                            @endcan
                                        @endif
                                    </div>
                                </td>
                            @endif
                            <td class="py-4 px-4 text-end text-sm text-muted tabular-nums money whitespace-nowrap">{{ \App\Helpers\Money::format($item->unit_price) }}</td>
                            <td class="py-4 px-4 text-end text-sm font-bold text-ink tabular-nums money whitespace-nowrap">{{ \App\Helpers\Money::format($item->subtotal) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ 5 + ($isParentRequest ? 3 : 0) + ($stockVerification !== null ? 2 : 0) }}" class="py-10 px-6 text-center text-sm font-medium text-muted">
                                No products on this stock transfer.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Cost Breakdown & Notes Footer --}}
        <div class="border-t border-line bg-canvas/30 px-6 py-5 grid grid-cols-1 md:grid-cols-12 gap-5 items-start">
            <div class="md:col-span-7">
                @if($transfer->additional_notes)
                    <div class="rounded-2xl border border-line bg-surface p-4">
                        <span class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Additional Notes</span>
                        <p class="text-sm text-ink/90 leading-relaxed">{{ $transfer->additional_notes }}</p>
                    </div>
                @else
                    <p class="text-xs text-muted italic">No additional transfer notes recorded.</p>
                @endif
            </div>

            <div class="md:col-span-5 rounded-2xl border border-line bg-surface p-4 space-y-2.5 text-sm">
                <div class="flex items-center justify-between text-muted">
                    <span>Items Subtotal</span>
                    <span class="font-semibold text-ink tabular-nums money">{{ \App\Helpers\Money::format($itemsSubtotal) }}</span>
                </div>
                <div class="flex items-center justify-between text-muted">
                    <span>Shipping Charges</span>
                    <span class="font-semibold text-ink tabular-nums money">{{ \App\Helpers\Money::format($transfer->shipping_charges) }}</span>
                </div>
                <div class="pt-2.5 border-t border-line flex items-center justify-between">
                    <span class="font-bold text-ink">Total Amount</span>
                    <span class="text-lg font-extrabold text-brand-500 tabular-nums money">{{ \App\Helpers\Money::format($transfer->total_amount) }}</span>
                </div>
            </div>
        </div>
    </div>

    {{-- Dispatched Shipments for This Request --}}
    @if($hasDispatches)
        <section class="rounded-3xl border border-line bg-surface shadow-card overflow-hidden no-print">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-6 py-4 bg-canvas/30">
                <div class="flex items-center gap-3">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                        <x-icon name="truck" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base font-bold text-ink">Shipments for This Request</h2>
                        <p class="text-xs text-muted mt-0.5">Track what is currently In Transit and confirm receipt when goods arrive at {{ $transfer->toLocation?->name ?? 'your branch' }}.</p>
                    </div>
                </div>
                <span class="inline-flex items-center rounded-full bg-soft px-3 py-1 text-xs font-semibold text-ink border border-line tabular-nums">
                    {{ $transfer->dispatches->count() }} {{ Str::plural('shipment', $transfer->dispatches->count()) }}
                </span>
            </div>

            <div class="divide-y divide-line">
                @foreach($transfer->dispatches as $dispatch)
                    @php
                        $dispatchStatus = $dispatch->displayStatusFor(auth()->user());
                        $canReceiveDispatch = $dispatch->status === \App\Enums\StockTransferStatus::InTransit && auth()->user()?->can('approve', $dispatch);
                    @endphp
                    <div class="p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 hover:bg-soft/30 transition-colors">
                        <div class="space-y-1.5 min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <a href="{{ route('stock-transfers.show', $dispatch) }}" class="text-sm font-bold text-ink hover:text-brand-500 font-mono">
                                    {{ $dispatch->reference_no }}
                                </a>
                                <x-status-badge :status="$dispatchStatus['value']" :label="$dispatchStatus['label']" />
                                <span class="text-xs text-muted tabular-nums">{{ $dispatch->transfer_date->format('d M Y, h:i A') }}</span>
                            </div>
                            <div class="flex items-center gap-2 flex-wrap text-xs text-muted">
                                @foreach($dispatch->items as $dItem)
                                    <span class="inline-flex items-center gap-1 rounded-lg bg-canvas px-2.5 py-1 border border-line text-ink font-medium">
                                        <span>{{ $dItem->unit?->displayName() ?? 'Product' }}</span>
                                        @if($dItem->productUnits->isNotEmpty())
                                            <span class="text-[11px] text-muted tabular-nums">{{ $dItem->productUnits->flatMap(fn ($productUnit) => array_filter([$productUnit->imei_1, $productUnit->imei_2]))->implode(', ') }}</span>
                                        @endif
                                        <strong class="text-brand-500 tabular-nums">× {{ number_format($dItem->quantity) }}</strong>
                                    </span>
                                @endforeach
                            </div>
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            @if($canReceiveDispatch)
                                <form method="POST" action="{{ route('stock-transfers.approve', $dispatch) }}"
                                      onsubmit="return confirm('Confirm receipt of {{ $dispatch->reference_no }}? Stock will be added to {{ $transfer->toLocation?->name }}.');">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit"
                                            class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-success px-4 py-2 text-xs font-semibold text-on-brand shadow-sm hover:opacity-95 transition-opacity cursor-pointer">
                                        <x-icon name="check" class="size-3.5" />
                                        <span>Receive Stock</span>
                                    </button>
                                </form>
                            @endif
                            <a href="{{ route('stock-transfers.show', $dispatch) }}"
                               class="btn-scale inline-flex items-center gap-1 rounded-xl border border-line bg-surface px-3 py-2 text-xs font-semibold text-ink hover:border-brand-500 hover:text-brand-500 transition-colors">
                                <span>Details</span>
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Transfer Available Stock Modal --}}
    @if($canApprove && $stockVerification !== null && $stockVerification['has_any_available'] && $transfer->is_request && $transfer->status === \App\Enums\StockTransferStatus::Requested)
        <div x-show="availableModalOpen" x-cloak
             class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-overlay backdrop-blur-xs no-print"
             @keydown.escape.window="availableModalOpen = false">
            <div class="w-full max-w-2xl rounded-3xl border border-line bg-surface shadow-card overflow-hidden" @click.stop>
                <div class="flex items-center justify-between gap-3 border-b border-line px-6 py-4 bg-canvas/30">
                    <div class="flex items-center gap-3">
                        <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                            <x-icon name="truck" class="size-5" />
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-ink">Adjust &amp; Send Stock (In Transit)</h3>
                            <p class="text-xs text-muted mt-0.5">Choose how many units {{ $transfer->fromLocation?->name ?? 'the source' }} will send now. Stock becomes In Transit until the branch manager receives it.</p>
                        </div>
                    </div>
                    <button type="button" @click="availableModalOpen = false" class="rounded-xl p-1.5 text-muted hover:text-ink hover:bg-soft cursor-pointer">
                        <x-svg.x class="size-4" />
                    </button>
                </div>

                <form method="POST" action="{{ route('stock-transfers.approve-available', $transfer) }}">
                    @csrf
                    @method('PATCH')
                    <div class="p-6 max-h-[60vh] overflow-y-auto space-y-3">
                        @foreach($transfer->items as $item)
                            @php
                                $remainingToSend = $item->remainingToSendQty();
                                if ($remainingToSend <= 0) {
                                    continue;
                                }
                                $verified = $stockVerification['items'][$item->unit_id] ?? ['source_stock' => 0, 'transferable' => 0, 'shortfall' => $remainingToSend];
                                $maxTransferable = (int) $verified['transferable'];
                            @endphp
                            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 rounded-2xl border border-line bg-canvas/40 p-3.5">
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-ink truncate">{{ $item->unit?->displayName() ?? 'Unknown product' }}</p>
                                    <p class="text-[11px] text-muted mt-0.5 tabular-nums">
                                        Requested: <strong class="text-ink">{{ number_format($item->requestedQty()) }}</strong>
                                        @if($item->dispatchedQty() > 0)
                                            · Already sent: <strong class="text-brand-500">{{ number_format($item->dispatchedQty()) }}</strong>
                                        @endif
                                        · Remaining: <strong class="text-ink">{{ number_format($remainingToSend) }}</strong>
                                        · Available: <strong class="{{ $maxTransferable > 0 ? 'text-success' : 'text-danger' }}">{{ number_format($verified['source_stock']) }}</strong>
                                    </p>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <label class="text-xs font-semibold text-muted" for="avail-qty-{{ $item->unit_id }}">Send</label>
                                    <input type="number"
                                           id="avail-qty-{{ $item->unit_id }}"
                                           name="quantities[{{ $item->unit_id }}]"
                                           value="{{ $maxTransferable }}"
                                           min="0"
                                           max="{{ $maxTransferable }}"
                                           @if($maxTransferable === 0) readonly @endif
                                           class="w-24 rounded-xl border border-line bg-surface px-3 py-1.5 text-center text-sm font-bold text-ink tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20 {{ $maxTransferable === 0 ? 'opacity-60' : '' }}">
                                    <span class="text-xs text-muted">{{ $item->unit?->unit ?? 'Pcs' }}</span>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="border-t border-line bg-canvas/30 px-6 py-4 flex items-center justify-end gap-2.5">
                        <button type="button" @click="availableModalOpen = false"
                                class="btn-scale rounded-xl border border-line bg-surface px-4 py-2 text-xs font-semibold text-ink hover:bg-soft transition-colors cursor-pointer">
                            Cancel
                        </button>
                        <button type="submit"
                                class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-brand-500 px-5 py-2 text-xs font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                            <x-icon name="truck" class="size-3.5" />
                            <span>Send Stock (In Transit)</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    @if($canApprove && $isRepresentativeReceipt)
        <section class="mb-6 rounded-3xl border border-brand-500/25 bg-brand-500/5 p-6 shadow-card no-print">
            <div class="flex items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                    <x-icon name="clipboard-check" class="size-5" />
                </div>
                <div>
                    <h2 class="text-base font-bold text-ink">Confirm received stock</h2>
                    <p class="mt-1 text-xs text-muted">Check the product model and enter the actual quantity received. Only the confirmed quantity will become your assigned stock.</p>
                </div>
            </div>
            <form id="representative-receipt-form" method="POST" action="{{ route('stock-transfers.approve', $transfer) }}" class="mt-5 space-y-3">
                @csrf
                @method('PATCH')
                @foreach($transfer->items as $item)
                    @php
                        $expectedQty = $item->dispatchedQty() > 0 ? $item->dispatchedQty() : (int) $item->quantity;
                    @endphp
                    <div class="flex flex-col gap-2 rounded-2xl border border-line bg-surface p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <p class="text-sm font-bold text-ink">{{ $item->unit?->displayName() ?? 'Unknown product' }}</p>
                            <p class="mt-1 text-xs text-muted">
                                {{ $transfer->status === \App\Enums\StockTransferStatus::Draft ? 'Transfer quantity' : 'Dispatched' }}:
                                <strong class="text-ink">{{ number_format($expectedQty) }}</strong> {{ $item->unit?->unit ?? 'Pcs' }}
                            </p>
                            @if($item->productUnits->isNotEmpty())
                                <p class="mt-1 text-[11px] text-muted tabular-nums">
                                    IMEIs: {{ $item->productUnits->map(fn ($pu) => $pu->imei_1 ?: $pu->imei_2)->filter()->implode(', ') }}
                                </p>
                            @endif
                        </div>
                        <label class="flex items-center gap-2 text-xs font-semibold text-muted">
                            Actual received
                            <input type="number" name="received_quantities[{{ $item->id }}]" value="{{ old('received_quantities.'.$item->id, $expectedQty) }}" min="0" max="{{ $expectedQty }}" required
                                   class="w-24 rounded-xl border border-line bg-surface px-3 py-2 text-center text-sm font-bold text-ink tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20">
                        </label>
                    </div>
                @endforeach
                <div class="flex justify-end pt-2">
                    <button type="submit" class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-success px-5 py-2.5 text-xs font-semibold text-on-brand shadow-sm hover:opacity-95 transition-opacity cursor-pointer">
                        <x-icon name="check" class="size-3.5" />
                        Confirm receipt &amp; update my stock
                    </button>
                </div>
            </form>
        </section>
    @endif

    {{-- Accept / Reject / Cancel Confirmation Modal --}}
    <div x-show="confirmModal.open" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-overlay backdrop-blur-xs no-print"
         @keydown.escape.window="confirmModal.open = false">
        <div class="w-full max-w-md rounded-3xl border border-line bg-surface shadow-card p-6" @click.stop>
            <div class="flex items-start gap-3.5">
                <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl ring-1"
                     :class="confirmModal.kind === 'approve' ? 'bg-success/10 text-success ring-success/20' : (confirmModal.kind === 'cancel' ? 'bg-soft text-muted ring-line' : 'bg-danger/10 text-danger ring-danger/20')">
                    <template x-if="confirmModal.kind === 'approve'">
                        <x-icon name="check" class="size-5" />
                    </template>
                    <template x-if="confirmModal.kind !== 'approve'">
                        <x-icon name="alert-triangle" class="size-5" />
                    </template>
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-base font-bold text-ink"
                        x-text="confirmModal.kind === 'approve' ? @js($isRequestDispatchStep ? 'Dispatch stock request (In Transit)?' : ($isReceiveStep ? 'Confirm receipt of incoming stock?' : 'Accept and receive transfer?')) : (confirmModal.kind === 'cancel' ? 'Cancel this transfer?' : 'Reject this transfer?')"></h3>
                    <p class="mt-1.5 text-xs text-muted leading-relaxed">
                        <template x-if="confirmModal.kind === 'approve'">
                            @if($isRequestDispatchStep)
                                <span>Dispatching <strong class="text-ink">{{ $transfer->reference_no }}</strong> sends {{ number_format($totalRemainingUnits) }} {{ Str::plural('unit', $totalRemainingUnits) }} from <strong class="text-ink">{{ $transfer->fromLocation?->name }}</strong> as <strong class="text-ink">In Transit</strong>. Stock is added to <strong class="text-ink">{{ $transfer->toLocation?->name }}</strong> once they receive it.</span>
                            @elseif($isReceiveStep)
                                <span>Receiving <strong class="text-ink">{{ $transfer->reference_no }}</strong> posts {{ number_format($totalUnits) }} {{ Str::plural('unit', $totalUnits) }} into <strong class="text-ink">{{ $transfer->recipientName() }}</strong>'s stock.</span>
                            @else
                                <span>Receiving <strong class="text-ink">{{ $transfer->reference_no }}</strong> posts {{ number_format($totalUnits) }} {{ Str::plural('unit', $totalUnits) }} to <strong class="text-ink">{{ $transfer->recipientName() }}</strong> and marks it Delivered for the sender.</span>
                            @endif
                        </template>
                        <template x-if="confirmModal.kind === 'reject'">
                            @if($transfer->is_request)
                                <span>Rejecting <strong class="text-ink">{{ $transfer->reference_no }}</strong> tells <strong class="text-ink">{{ $transfer->toLocation?->name }}</strong> that <strong class="text-ink">{{ $transfer->fromLocation?->name }}</strong> will not send this stock. No stock moves.</span>
                            @else
                                <span>Rejecting <strong class="text-ink">{{ $transfer->reference_no }}</strong> marks it Rejected and returns any dispatched stock to <strong class="text-ink">{{ $transfer->fromLocation?->name }}</strong>.</span>
                            @endif
                        </template>
                        <template x-if="confirmModal.kind === 'cancel'">
                            <span>Cancelling <strong class="text-ink">{{ $transfer->reference_no }}</strong> notifies the receiving side and returns any dispatched stock to <strong class="text-ink">{{ $transfer->fromLocation?->name }}</strong>.</span>
                        </template>
                    </p>
                </div>
            </div>

            <div class="mt-6 flex items-center justify-end gap-2.5 pt-4 border-t border-line">
                <button type="button" @click="confirmModal.open = false"
                        class="btn-scale rounded-xl border border-line bg-surface px-4 py-2 text-xs font-semibold text-ink hover:bg-soft transition-colors cursor-pointer">
                    Close
                </button>
                @if($canApprove)
                    @if($isRepresentativeReceipt)
                        <button type="button" x-show="confirmModal.kind === 'approve'"
                                @click="document.getElementById('representative-receipt-form')?.submit()"
                                class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-success px-4 py-2 text-xs font-semibold text-on-brand shadow-sm hover:opacity-95 transition-opacity cursor-pointer">
                            <x-icon name="check" class="size-3.5" />
                            <span>Approve &amp; Receive</span>
                        </button>
                    @else
                        <form x-show="confirmModal.kind === 'approve'" method="POST" action="{{ route('stock-transfers.approve', $transfer) }}">
                            @csrf
                            @method('PATCH')
                            <button type="submit"
                                    class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-success px-4 py-2 text-xs font-semibold text-on-brand shadow-sm hover:opacity-95 transition-opacity cursor-pointer">
                                <x-icon name="check" class="size-3.5" />
                                <span>{{ $isRequestDispatchStep ? 'Dispatch (In Transit)' : ($isReceiveStep ? 'Receive Stock' : 'Accept / Receive') }}</span>
                            </button>
                        </form>
                    @endif
                @endif
                @if($canReject)
                    <form x-show="confirmModal.kind === 'reject'" method="POST" action="{{ route('stock-transfers.reject', $transfer) }}">
                        @csrf
                        @method('PATCH')
                        @if($transfer->is_request)
                            <label for="rejection-reason" class="mb-1.5 block text-xs font-semibold uppercase tracking-wider text-ink">Reason <span class="text-danger">*</span></label>
                            <textarea id="rejection-reason" name="reason" rows="2" required maxlength="500"
                                      placeholder="Why can this stock not be sent?"
                                      class="mb-3 w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 resize-none"></textarea>
                        @endif
                        <button type="submit"
                                class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-danger px-4 py-2 text-xs font-semibold text-on-brand shadow-sm hover:opacity-95 transition-opacity cursor-pointer">
                            <x-svg.x class="size-3.5" />
                            <span>Confirm Rejection</span>
                        </button>
                    </form>
                @endif
                @if($canCancel)
                    <form x-show="confirmModal.kind === 'cancel'" method="POST" action="{{ route('stock-transfers.cancel', $transfer) }}">
                        @csrf
                        @method('PATCH')
                        <button type="submit"
                                class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-line bg-soft px-4 py-2 text-xs font-semibold text-ink hover:bg-soft transition-colors cursor-pointer">
                            <x-svg.x class="size-3.5" />
                            <span>Confirm Cancellation</span>
                        </button>
                    </form>
                @endif
            </div>
        </div>
    </div>

    {{-- Print-Only Signature Block & Footer --}}
    <div class="print-only" style="margin-top: 40px;">
        <div style="display: flex; justify-content: space-between; gap: 36px;">
            <div style="flex: 1; text-align: center;">
                <div style="border-top: 1px dashed #94a3b8; margin-bottom: 6px;"></div>
                <div style="font-size: 10px; font-weight: 700; color: #0f172a; text-transform: uppercase; letter-spacing: 0.05em;">Dispatched By</div>
            </div>
            <div style="flex: 1; text-align: center;">
                <div style="border-top: 1px dashed #94a3b8; margin-bottom: 6px;"></div>
                <div style="font-size: 10px; font-weight: 700; color: #0f172a; text-transform: uppercase; letter-spacing: 0.05em;">Verified By</div>
            </div>
            <div style="flex: 1; text-align: center;">
                <div style="border-top: 1px dashed #94a3b8; margin-bottom: 6px;"></div>
                <div style="font-size: 10px; font-weight: 700; color: #0f172a; text-transform: uppercase; letter-spacing: 0.05em;">Received By</div>
            </div>
        </div>
        <div style="margin-top: 20px; padding-top: 10px; border-top: 1px solid #cbd5e1; text-align: center; font-size: 9.5px; color: #64748b;">
            This is a computer-generated stock transfer record · {{ $companyName }} · Printed {{ now()->format('d/m/Y h:i A') }}
        </div>
    </div>

</div>

@if(request('print'))
    <script>
        window.addEventListener('load', function () {
            window.print();
        });
    </script>
@endif
@endsection
