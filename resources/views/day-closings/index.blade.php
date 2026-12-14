@extends('layouts.app')

@section('title', 'Daily Cash Close — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Daily Cash Close')

@section('content')
<div class="space-y-6" x-data="{
    detailModalOpen: false,
    selectedClosing: null,
    viewDetails(data) {
        this.selectedClosing = data;
        this.detailModalOpen = true;
    },
    closeModal() {
        this.detailModalOpen = false;
        this.selectedClosing = null;
    }
}">
    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <nav class="flex items-center gap-1.5 text-xs text-muted mb-2" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <span class="text-muted">Finance</span>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Daily Cash Close</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Daily Cash Close &amp; Period Lock</h1>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-brand-500/10 px-3 py-1 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20">
                    Audit &amp; Anti-Tamper Control
                </span>
            </div>
            <p class="text-xs sm:text-sm text-muted mt-1">Once a branch closes its day, backdated transactions for that date are locked. Only Super Admin can reopen with a logged reason.</p>
        </div>

        <div class="flex items-center gap-2.5 flex-wrap shrink-0">
            <a href="{{ route('day-closings.export', array_filter(request()->only(['location_id', 'status']))) }}"
               class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:border-brand-500/40 hover:text-brand-500 hover:bg-soft transition-colors">
                <svg class="size-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                </svg>
                <span>Export CSV</span>
            </a>

            @if($isTodayClosed ?? false)
                <div class="inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-muted shadow-2xs shrink-0 cursor-not-allowed select-none opacity-80"
                     title="Today's business day is already closed and locked.">
                    <x-icon name="lock" class="size-4 text-emerald-500" />
                    <span>Today's Cash Locked</span>
                </div>
            @else
                <a href="{{ route('day-closings.create') }}"
                   class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-white shadow-sm hover:bg-brand-600 transition-colors shrink-0">
                    <x-icon name="lock" class="size-4" />
                    <span>Close Today's Cash</span>
                </a>
            @endif
        </div>
    </div>

    @if($isSuperAdmin && isset($compliance) && !empty($compliance['branches']))
        {{-- Super Admin: Network-wide Branch Closing Compliance Tracker --}}
        <div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card space-y-5" x-data="{ branchFilter: 'all' }">
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4 border-b border-line pb-4">
                <div class="space-y-1">
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h2 class="text-base sm:text-lg font-bold text-ink">Today's Branch Closing Status</h2>
                        <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $compliance['unclosed_count'] === 0 ? 'bg-emerald-500/10 text-emerald-600 ring-1 ring-emerald-500/20' : 'bg-warning/10 text-amber-700 dark:text-amber-400 ring-1 ring-warning/20' }}">
                            {{ $compliance['closed_count'] }} of {{ $compliance['total_branches'] }} Branches Closed ({{ $compliance['compliance_pct'] }}%)
                        </span>
                    </div>
                    <p class="text-xs text-muted">Every active branch must complete its daily cash close at shift end. Unclosed branches require immediate management follow-up.</p>
                </div>

                <div class="flex flex-wrap items-center gap-3 shrink-0">
                    {{-- Filter Pills --}}
                    <div class="inline-flex items-center rounded-xl border border-line bg-canvas/60 p-1 text-xs font-semibold">
                        <button type="button"
                                @click="branchFilter = 'all'"
                                :class="branchFilter === 'all' ? 'bg-surface text-ink shadow-2xs' : 'text-muted hover:text-ink'"
                                class="rounded-lg px-2.5 py-1 transition-all cursor-pointer">
                            All ({{ $compliance['total_branches'] }})
                        </button>
                        <button type="button"
                                @click="branchFilter = 'pending'"
                                :class="branchFilter === 'pending' ? 'bg-surface text-amber-600 shadow-2xs' : 'text-muted hover:text-ink'"
                                class="rounded-lg px-2.5 py-1 transition-all cursor-pointer">
                            Pending ({{ $compliance['unclosed_count'] }})
                        </button>
                        <button type="button"
                                @click="branchFilter = 'closed'"
                                :class="branchFilter === 'closed' ? 'bg-surface text-emerald-600 shadow-2xs' : 'text-muted hover:text-ink'"
                                class="rounded-lg px-2.5 py-1 transition-all cursor-pointer">
                            Closed ({{ $compliance['closed_count'] }})
                        </button>
                    </div>

                    <span class="text-xs font-medium text-muted">Date: <strong class="text-ink">{{ now()->format('d M Y') }}</strong></span>
                </div>
            </div>

            {{-- Progress Bar + Network Summary Strip --}}
            <div class="space-y-4">
                <div class="w-full h-2 rounded-full bg-soft overflow-hidden">
                    <div class="h-full rounded-full transition-all duration-500 {{ $compliance['unclosed_count'] === 0 ? 'bg-emerald-500' : 'bg-brand-500' }}"
                         style="width: {{ $compliance['compliance_pct'] }}%"></div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
                    <div class="rounded-2xl border border-line bg-canvas/40 px-4 py-3">
                        <span class="text-2xs font-semibold uppercase tracking-wider text-muted block">Closing Progress</span>
                        <p class="text-base sm:text-lg font-bold text-ink tabular-nums mt-0.5">
                            {{ $compliance['closed_count'] }} / {{ $compliance['total_branches'] }}
                            <span class="text-xs font-medium text-muted">branches</span>
                        </p>
                    </div>
                    <div class="rounded-2xl border border-line bg-canvas/40 px-4 py-3">
                        <span class="text-2xs font-semibold uppercase tracking-wider text-muted block">Today's Network Sales</span>
                        <p class="text-base sm:text-lg font-bold text-ink tabular-nums mt-0.5">৳{{ number_format($compliance['total_sales'] ?? 0, 2) }}</p>
                    </div>
                    <div class="rounded-2xl border border-line bg-canvas/40 px-4 py-3">
                        <span class="text-2xs font-semibold uppercase tracking-wider text-muted block">Counted Cash (Closed)</span>
                        <p class="text-base sm:text-lg font-bold text-ink tabular-nums mt-0.5">৳{{ number_format($compliance['total_counted_cash'] ?? 0, 2) }}</p>
                    </div>
                    <div class="rounded-2xl border border-line bg-canvas/40 px-4 py-3">
                        <span class="text-2xs font-semibold uppercase tracking-wider text-muted block">Remitted to HQ</span>
                        <p class="text-base sm:text-lg font-bold text-emerald-600 tabular-nums mt-0.5">৳{{ number_format($compliance['total_remitted'] ?? 0, 2) }}</p>
                    </div>
                </div>
            </div>

            {{-- Branch Cards Grid --}}
            <div class="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                @foreach($compliance['branches'] as $b)
                    <div x-show="branchFilter === 'all' || (branchFilter === 'closed' && {{ $b['is_closed'] ? 'true' : 'false' }}) || (branchFilter === 'pending' && {{ $b['is_closed'] ? 'false' : 'true' }})"
                         class="flex flex-col justify-between rounded-2xl border p-4 transition-all hover:shadow-sm min-w-0 {{ $b['is_closed'] ? 'border-emerald-500/25 bg-emerald-500/5' : 'border-warning/30 bg-warning/5' }}">
                        <div>
                            <div class="flex flex-wrap items-start justify-between gap-1.5">
                                <div class="min-w-0 flex-1">
                                    <span class="text-sm font-bold text-ink block leading-snug" title="{{ $b['name'] }}">{{ $b['name'] }}</span>
                                    <div class="flex items-center gap-1.5 mt-1 flex-wrap">
                                        @if(!empty($b['code']))
                                            <span class="rounded-md bg-surface/80 border border-line px-1.5 py-0.5 text-[10px] font-bold text-muted uppercase tracking-wider">{{ $b['code'] }}</span>
                                        @endif
                                        <span class="text-[11px] font-medium text-muted">{{ $b['type_label'] ?? 'Branch' }}</span>
                                    </div>
                                </div>

                                @if($b['is_closed'])
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-2xs font-bold bg-emerald-500/15 text-emerald-600 shrink-0">
                                        <x-svg.check class="size-3" />
                                        Closed
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-2xs font-bold bg-warning/20 text-amber-700 dark:text-amber-400 shrink-0">
                                        <span class="size-1.5 rounded-full bg-amber-500 animate-pulse"></span>
                                        Pending Close
                                    </span>
                                @endif
                            </div>

                            <div class="mt-3.5 pt-3 border-t border-line/60 space-y-1.5 text-xs">
                                <div class="flex justify-between gap-2">
                                    <span class="text-muted">Today's Sales</span>
                                    <span class="font-semibold text-ink tabular-nums">৳{{ number_format($b['today_sales'], 2) }}</span>
                                </div>
                                <div class="flex justify-between gap-2">
                                    <span class="text-muted">Counted Cash</span>
                                    @if($b['is_closed'])
                                        <span class="font-semibold text-ink tabular-nums">৳{{ number_format($b['counted_cash'], 2) }}</span>
                                    @else
                                        <span class="text-muted italic">Pending count</span>
                                    @endif
                                </div>
                                <div class="flex justify-between gap-2">
                                    <span class="text-muted">Remitted to HQ</span>
                                    <span class="font-semibold text-emerald-600 tabular-nums">৳{{ number_format($b['remitted_amount'], 2) }}</span>
                                </div>
                                @if($b['is_closed'])
                                    @php $bVar = (float) ($b['variance'] ?? 0); @endphp
                                    <div class="flex justify-between gap-2">
                                        <span class="text-muted">Variance</span>
                                        <span class="font-semibold tabular-nums {{ $bVar == 0.0 ? 'text-emerald-600' : 'text-rose-600' }}">
                                            {{ $bVar == 0.0 ? 'Exact (৳0.00)' : (($bVar > 0 ? '+' : '') . '৳' . number_format($bVar, 2)) }}
                                        </span>
                                    </div>
                                @endif
                            </div>
                        </div>

                        <div class="mt-3.5 pt-2.5 border-t border-line/50 text-[11px] flex items-center justify-between gap-2">
                            @if($b['is_closed'])
                                <span class="text-muted truncate" title="Closed by {{ $b['closing']?->closedBy?->name ?? 'Staff' }}">
                                    by <strong class="text-ink/80 font-medium">{{ $b['closing']?->closedBy?->name ?? 'Staff' }}</strong>
                                    @if($b['closing']?->created_at)
                                        · {{ $b['closing']->created_at->format('h:i A') }}
                                    @endif
                                </span>
                                @if($b['closing'])
                                    <button type="button"
                                            @click="viewDetails({{ json_encode([
                                                'id' => $b['closing']->id,
                                                'date' => $b['closing']->closing_date->format('d M Y'),
                                                'branch' => $b['name'],
                                                'branch_code' => $b['code'] ?? '',
                                                'opening_balance' => number_format((float) $b['closing']->opening_balance, 2),
                                                'cash_sales' => number_format((float) $b['closing']->cash_sales, 2),
                                                'cash_collections' => number_format((float) $b['closing']->cash_collections, 2),
                                                'cash_expenses' => number_format((float) $b['closing']->cash_expenses, 2),
                                                'cash_remittances' => number_format((float) $b['closing']->cash_remittances, 2),
                                                'system_cash' => number_format((float) $b['closing']->system_cash, 2),
                                                'counted_cash' => number_format((float) $b['closing']->counted_cash, 2),
                                                'variance' => number_format((float) $b['closing']->variance, 2),
                                                'variance_status' => $b['closing']->variance_status,
                                                'status' => $b['closing']->status,
                                                'closed_by' => $b['closing']->closedBy?->name ?? 'Staff',
                                                'closed_at' => $b['closing']->created_at?->format('h:i A, d M Y'),
                                                'reopened_by' => $b['closing']->reopenedBy?->name,
                                                'reopened_at' => $b['closing']->reopened_at?->format('h:i A, d M Y'),
                                                'reopen_reason' => $b['closing']->reopen_reason,
                                                'note' => $b['closing']->note,
                                            ]) }})"
                                            class="font-semibold text-brand-500 hover:underline shrink-0 cursor-pointer">
                                        Details
                                    </button>
                                @endif
                            @else
                                <span class="text-amber-700 dark:text-amber-400 font-medium">Shift open</span>
                                @can('create', App\Models\DayClosing::class)
                                    @if(App\Services\BranchScope::canAccess(auth()->user(), $b['location_id']))
                                        <a href="{{ route('day-closings.create', ['location_id' => $b['location_id']]) }}"
                                           class="inline-flex items-center gap-1 rounded-lg bg-brand-500 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-brand-600 transition-colors shrink-0">
                                            Close Now →
                                        </a>
                                    @endif
                                @endcan
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @elseif(! $isSuperAdmin && isset($branchSummary))
        {{-- Branch Manager: Dedicated Single Branch Daily Cash & Closing Dashboard --}}
        <div class="rounded-3xl border border-line bg-surface p-6 shadow-card space-y-6">
            {{-- Branch Header Strip --}}
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-line pb-5">
                <div class="flex items-center gap-3.5">
                    <div class="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                        <x-icon name="warehouse" class="size-6" />
                    </div>
                    <div>
                        <div class="flex items-center gap-2 flex-wrap">
                            <h2 class="text-lg sm:text-xl font-bold text-ink">{{ $branchSummary['location']?->name ?? 'My Branch' }}</h2>
                            <span class="rounded-md bg-soft px-2 py-0.5 text-2xs font-bold text-muted uppercase tracking-wider">
                                {{ $branchSummary['location']?->code ?? 'Outlet' }}
                            </span>
                        </div>
                        <p class="text-xs text-muted mt-0.5">Business Day: <strong class="text-ink">{{ now()->format('d M Y') }}</strong> · Shift reconciliation &amp; period lock</p>
                    </div>
                </div>

                <div class="flex items-center gap-3 shrink-0">
                    @if($branchSummary['is_closed'])
                        <div class="inline-flex items-center gap-2 rounded-2xl bg-emerald-500/10 px-4 py-2 text-xs font-semibold text-emerald-600 ring-1 ring-emerald-500/20">
                            <x-svg.check class="size-4" />
                            <span>Business Day Closed &amp; Locked</span>
                        </div>
                    @else
                        <div class="inline-flex items-center gap-2 rounded-2xl bg-warning/15 px-4 py-2 text-xs font-semibold text-amber-700 dark:text-amber-400 ring-1 ring-warning/30">
                            <span class="size-2 rounded-full bg-warning animate-pulse"></span>
                            <span>Shift Open · Closing Pending</span>
                        </div>
                    @endif
                </div>
            </div>

            {{-- 4 Branch KPI Stat Boxes --}}
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {{-- 1. Today's Cash Sales --}}
                <div class="rounded-2xl border border-line bg-canvas/40 p-4 space-y-1">
                    <span class="text-2xs font-semibold uppercase tracking-wider text-muted block">Today's Cash Sales</span>
                    <p class="text-xl sm:text-2xl font-bold text-ink tabular-nums">৳{{ number_format($branchSummary['today_sales'], 2) }}</p>
                    <p class="text-2xs text-muted">Cash collected on today's invoices</p>
                </div>

                {{-- 2. Remitted to HQ --}}
                <div class="rounded-2xl border border-line bg-canvas/40 p-4 space-y-1">
                    <span class="text-2xs font-semibold uppercase tracking-wider text-muted block">Remitted to HQ</span>
                    <p class="text-xl sm:text-2xl font-bold text-emerald-600 tabular-nums">৳{{ number_format($branchSummary['remitted_amount'], 2) }}</p>
                    <p class="text-2xs text-muted">Cash transfers sent to Central HQ</p>
                </div>

                {{-- 3. Remaining Payable to HQ --}}
                <div class="rounded-2xl border p-4 space-y-1 {{ $branchSummary['remaining_payable'] > 0 ? 'border-brand-500/30 bg-brand-500/5' : 'border-line bg-canvas/40' }}">
                    <span class="text-2xs font-semibold uppercase tracking-wider {{ $branchSummary['remaining_payable'] > 0 ? 'text-brand-600 font-bold' : 'text-muted' }} block">Remaining Payable to HQ</span>
                    <p class="text-xl sm:text-2xl font-bold tabular-nums {{ $branchSummary['remaining_payable'] > 0 ? 'text-brand-600' : 'text-ink' }}">
                        ৳{{ number_format($branchSummary['remaining_payable'], 2) }}
                    </p>
                    <p class="text-2xs {{ $branchSummary['remaining_payable'] > 0 ? 'text-brand-600/80' : 'text-muted' }}">
                        {{ $branchSummary['remaining_payable'] <= 0 ? 'All clear · Fully remitted' : 'Cash due to be transferred to HQ' }}
                    </p>
                </div>

                {{-- 4. Till / Drawer Balance --}}
                <div class="rounded-2xl border border-line bg-canvas/40 p-4 space-y-1">
                    <span class="text-2xs font-semibold uppercase tracking-wider text-muted block">
                        {{ $branchSummary['is_closed'] ? 'Counted Cash (Till)' : 'Expected Cash in Till' }}
                    </span>
                    <p class="text-xl sm:text-2xl font-bold text-ink tabular-nums">
                        ৳{{ number_format($branchSummary['is_closed'] ? $branchSummary['counted_cash'] : $branchSummary['system_cash'], 2) }}
                    </p>
                    <p class="text-2xs text-muted">
                        @if($branchSummary['is_closed'])
                            Variance: <strong class="{{ $branchSummary['variance'] == 0 ? 'text-emerald-600' : 'text-danger' }}">৳{{ number_format($branchSummary['variance'], 2) }}</strong>
                        @else
                            System calculated cash balance
                        @endif
                    </p>
                </div>
            </div>

            {{-- Branch Action / Reconciliation Footer --}}
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pt-4 border-t border-line">
                <div class="text-xs text-muted">
                    @if($branchSummary['is_closed'])
                        <span>🔒 Closed by <strong class="text-ink">{{ $branchSummary['closing']?->closedBy?->name ?? 'Staff' }}</strong> at {{ $branchSummary['closing']?->created_at?->format('h:i A, d M Y') }}. Backdated entries for today are locked.</span>
                    @else
                        <span>⚠️ Shift must be closed at shift end to reconcile counted banknotes and lock today's business period.</span>
                    @endif
                </div>

                <div class="flex items-center gap-3 shrink-0 flex-wrap">
                    @if(! $branchSummary['is_closed'])
                        @if($branchSummary['remaining_payable'] > 0)
                            <a href="{{ route('account-transfers.create') }}"
                               class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs font-semibold text-ink shadow-2xs hover:bg-soft transition-colors">
                                <x-icon name="arrow-up-right" class="size-4 text-emerald-600" />
                                <span>Remit Cash to HQ (৳{{ number_format($branchSummary['remaining_payable']) }})</span>
                            </a>
                        @endif

                        @can('create', App\Models\DayClosing::class)
                            <a href="{{ route('day-closings.create') }}"
                               class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-xs sm:text-sm font-semibold text-white shadow-sm hover:bg-brand-600 transition-colors">
                                <x-icon name="lock" class="size-4" />
                                <span>Close Today's Cash Now →</span>
                            </a>
                        @endcan
                    @else
                        <div class="inline-flex items-center gap-1.5 text-xs font-medium text-emerald-600">
                            <x-svg.check class="size-4" />
                            <span>Today's Cash Reconciled &amp; Locked</span>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Closings Table Card --}}
    <div class="rounded-3xl border border-line bg-surface p-6 shadow-card overflow-hidden space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pb-4 border-b border-line">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">Closing History &amp; Audit Log</h2>
                <p class="text-xs text-muted mt-0.5">Historical daily cash reconciliation records and period lock status.</p>
            </div>

            <form method="GET" action="{{ route('day-closings.index') }}" class="flex flex-wrap items-center gap-2">
                @if(($locations ?? collect())->isNotEmpty())
                    <select name="location_id" onchange="this.form.submit()"
                            class="rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-medium text-ink focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20 cursor-pointer">
                        <option value="">All Branches</option>
                        @foreach($locations as $loc)
                            <option value="{{ $loc->id }}" @selected((string) request('location_id') === (string) $loc->id)>
                                {{ $loc->name }}
                            </option>
                        @endforeach
                    </select>
                @endif

                <select name="status" onchange="this.form.submit()"
                        class="rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-medium text-ink focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20 cursor-pointer">
                    <option value="">All Statuses</option>
                    <option value="closed" @selected(request('status') === 'closed')>Locked</option>
                    <option value="reopened" @selected(request('status') === 'reopened')>Reopened</option>
                </select>

                @if(request()->filled('location_id') || request()->filled('status'))
                    <a href="{{ route('day-closings.index') }}"
                       class="rounded-xl border border-line bg-soft px-3 py-1.5 text-xs font-semibold text-muted hover:text-ink transition-colors">
                        Reset
                    </a>
                @endif
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs sm:text-sm">
                <thead>
                    <tr class="border-b border-line text-xs uppercase tracking-wider text-muted">
                        <th class="py-3 px-4">Date</th>
                        <th class="py-3 px-4">Branch</th>
                        <th class="py-3 px-4 text-right">Cash Sales</th>
                        <th class="py-3 px-4 text-right">Remitted to HQ</th>
                        <th class="py-3 px-4 text-right">Cash in Drawer</th>
                        <th class="py-3 px-4 text-right">Variance</th>
                        <th class="py-3 px-4">Closed By</th>
                        <th class="py-3 px-4 text-center">Status</th>
                        <th class="py-3 px-4 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse($closings as $closing)
                        <tr class="hover:bg-soft/50 transition-colors">
                            <td class="py-3.5 px-4 font-semibold text-ink whitespace-nowrap">
                                {{ $closing->closing_date->format('d M Y') }}
                            </td>
                            <td class="py-3.5 px-4 text-ink font-medium">
                                <span class="font-semibold text-ink block">{{ $closing->location?->name ?? 'Head Office' }}</span>
                                <span class="text-2xs text-muted uppercase tracking-wider">{{ $closing->location?->code ?? 'Branch' }}</span>
                            </td>
                            <td class="py-3.5 px-4 text-right tabular-nums font-semibold text-ink">
                                ৳{{ number_format((float) $closing->cash_sales, 2) }}
                            </td>
                            <td class="py-3.5 px-4 text-right tabular-nums font-semibold text-emerald-600">
                                ৳{{ number_format((float) $closing->cash_remittances, 2) }}
                            </td>
                            <td class="py-3.5 px-4 text-right tabular-nums font-semibold text-ink">
                                ৳{{ number_format((float) $closing->counted_cash, 2) }}
                            </td>
                            <td class="py-3.5 px-4 text-right tabular-nums">
                                @php
                                    $var = (float) $closing->variance;
                                @endphp
                                @if($var == 0.0)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-500/10 text-emerald-600">
                                        Exact (৳0.00)
                                    </span>
                                @elseif(abs($var) <= 100.0)
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-500/10 text-amber-600">
                                        Minor ({{ $var > 0 ? '+' : '' }}৳{{ number_format($var, 2) }})
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-500/10 text-rose-600">
                                        Significant ({{ $var > 0 ? '+' : '' }}৳{{ number_format($var, 2) }})
                                    </span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-muted">
                                {{ $closing->closedBy?->name ?? 'Staff' }}
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                @if($closing->status === 'closed')
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-2xs font-semibold bg-brand-500/10 text-brand-500">
                                        <x-icon name="lock" class="size-3" />
                                        <span>Locked</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-2xs font-semibold bg-amber-500/10 text-amber-600">
                                        <span>Reopened</span>
                                    </span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="flex items-center justify-end gap-2">
                                    <button type="button"
                                            @click="viewDetails({{ json_encode([
                                                'id' => $closing->id,
                                                'date' => $closing->closing_date->format('d M Y'),
                                                'branch' => $closing->location?->name ?? 'Head Office',
                                                'branch_code' => $closing->location?->code ?? '',
                                                'opening_balance' => number_format((float) $closing->opening_balance, 2),
                                                'cash_sales' => number_format((float) $closing->cash_sales, 2),
                                                'cash_collections' => number_format((float) $closing->cash_collections, 2),
                                                'cash_expenses' => number_format((float) $closing->cash_expenses, 2),
                                                'cash_remittances' => number_format((float) $closing->cash_remittances, 2),
                                                'system_cash' => number_format((float) $closing->system_cash, 2),
                                                'counted_cash' => number_format((float) $closing->counted_cash, 2),
                                                'variance' => number_format((float) $closing->variance, 2),
                                                'variance_status' => $closing->variance_status,
                                                'status' => $closing->status,
                                                'closed_by' => $closing->closedBy?->name ?? 'Staff',
                                                'closed_at' => $closing->created_at?->format('h:i A, d M Y'),
                                                'reopened_by' => $closing->reopenedBy?->name,
                                                'reopened_at' => $closing->reopened_at?->format('h:i A, d M Y'),
                                                'reopen_reason' => $closing->reopen_reason,
                                                'note' => $closing->note,
                                            ]) }})"
                                            class="btn-scale inline-flex items-center gap-1 rounded-xl bg-soft border border-line px-2.5 py-1 text-xs font-semibold text-ink hover:text-brand-500 hover:border-brand-500/30 transition-colors cursor-pointer"
                                            title="View Cash Close Details">
                                        <x-icon name="enquiries" class="size-3.5" />
                                        <span>Details</span>
                                    </button>

                                    @if($isSuperAdmin && $closing->status === 'closed' && $closing->closing_date->isToday())
                                        <form method="POST" action="{{ route('day-closings.reopen', $closing) }}" class="inline"
                                              onsubmit="return confirm('Are you sure you want to reopen today\'s cash close? It will unlock transactions for today.');">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="reopen_reason" value="Super Admin shift unlock">
                                            <button type="submit" class="text-xs font-semibold text-danger hover:underline cursor-pointer">
                                                Reopen
                                            </button>
                                        </form>
                                    @elseif($closing->status === 'closed')
                                        <span class="inline-flex items-center gap-1 text-2xs font-semibold text-muted bg-soft px-2 py-0.5 rounded-full select-none" title="Historical period lock is permanent.">
                                            <x-icon name="lock" class="size-3 text-muted" />
                                            <span>Finalized</span>
                                        </span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-8 text-center text-muted">
                                No day closing records found. Close today's cash above to begin daily lock records.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($closings->hasPages())
            <div class="mt-4 pt-4 border-t border-line">
                {{ $closings->links() }}
            </div>
        @endif
    </div>

    {{-- ── Daily Cash Close Audit Details Modal ── --}}
    <div x-show="detailModalOpen"
         x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center p-4"
         @keydown.escape.window="closeModal()">
        {{-- Backdrop --}}
        <div x-show="detailModalOpen"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-ink/40 backdrop-blur-xs"
             @click="closeModal()"></div>

        {{-- Modal Content --}}
        <div x-show="detailModalOpen"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 scale-95 translate-y-2"
             x-transition:enter-end="opacity-100 scale-100 translate-y-0"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             class="relative w-full max-w-2xl overflow-hidden rounded-3xl bg-surface border border-line p-6 sm:p-7 shadow-2xl z-10 max-h-[90vh] overflow-y-auto">

            <template x-if="selectedClosing">
                <div class="space-y-6">
                    {{-- Modal Header --}}
                    <div class="flex items-start justify-between gap-4 border-b border-line pb-4">
                        <div>
                            <div class="flex items-center gap-2.5 flex-wrap">
                                <h3 class="text-lg sm:text-xl font-bold text-ink" x-text="selectedClosing.branch"></h3>
                                <span class="rounded-full bg-soft px-2.5 py-0.5 text-2xs font-semibold text-muted uppercase tracking-wider" x-text="selectedClosing.branch_code"></span>
                                <span class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-2xs font-bold"
                                      :class="selectedClosing.status === 'closed' ? 'bg-emerald-500/10 text-emerald-600' : 'bg-amber-500/10 text-amber-600'">
                                    <span x-text="selectedClosing.status === 'closed' ? '🔒 Closed & Period Locked' : '🔓 Reopened'"></span>
                                </span>
                            </div>
                            <p class="text-xs text-muted mt-1">
                                Closing Date: <strong class="text-ink" x-text="selectedClosing.date"></strong> · Recorded: <span x-text="selectedClosing.closed_at"></span>
                            </p>
                        </div>
                        <button type="button" @click="closeModal()" class="p-1 rounded-xl text-muted hover:text-ink hover:bg-soft transition-colors cursor-pointer" aria-label="Close modal">
                            <x-svg.x class="size-5" />
                        </button>
                    </div>

                    {{-- 4 Core Flow Metrics --}}
                    <div>
                        <h4 class="text-xs font-bold uppercase tracking-wider text-muted mb-2.5">Daily Cash Activity Summary</h4>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <div class="p-3.5 rounded-2xl border border-line bg-surface shadow-2xs">
                                <span class="text-2xs font-semibold text-muted uppercase tracking-wider block">Cash Sales</span>
                                <span class="text-base sm:text-lg font-bold tabular-nums text-ink mt-0.5 block" x-text="'৳' + selectedClosing.cash_sales"></span>
                            </div>
                            <div class="p-3.5 rounded-2xl border border-emerald-500/20 bg-emerald-500/5 shadow-2xs">
                                <span class="text-2xs font-semibold text-emerald-600 uppercase tracking-wider block">Remitted to HQ</span>
                                <span class="text-base sm:text-lg font-bold tabular-nums text-emerald-600 mt-0.5 block" x-text="'৳' + selectedClosing.cash_remittances"></span>
                            </div>
                            <div class="p-3.5 rounded-2xl border border-line bg-surface shadow-2xs">
                                <span class="text-2xs font-semibold text-muted uppercase tracking-wider block">Opening Balance</span>
                                <span class="text-base sm:text-lg font-bold tabular-nums text-ink mt-0.5 block" x-text="'৳' + selectedClosing.opening_balance"></span>
                            </div>
                            <div class="p-3.5 rounded-2xl border border-line bg-surface shadow-2xs">
                                <span class="text-2xs font-semibold text-rose-500 uppercase tracking-wider block">Cash Expenses</span>
                                <span class="text-base sm:text-lg font-bold tabular-nums text-rose-500 mt-0.5 block" x-text="'৳' + selectedClosing.cash_expenses"></span>
                            </div>
                        </div>
                    </div>

                    {{-- Drawer Closing Reconciliation --}}
                    <div class="rounded-2xl border border-line bg-soft/40 p-4 space-y-3">
                        <h4 class="text-xs font-bold uppercase tracking-wider text-muted">Drawer Closing Reconciliation</h4>
                        <div class="space-y-2 text-xs sm:text-sm">
                            <div class="flex items-center justify-between">
                                <span class="text-muted">Expected System Balance (Inflows − Remittances − Expenses):</span>
                                <span class="font-bold tabular-nums text-ink" x-text="'৳' + selectedClosing.system_cash"></span>
                            </div>
                            <div class="flex items-center justify-between border-t border-line/60 pt-2">
                                <span class="font-medium text-ink">Physically Counted Cash in Till:</span>
                                <span class="font-extrabold tabular-nums text-ink text-sm sm:text-base" x-text="'৳' + selectedClosing.counted_cash"></span>
                            </div>
                            <div class="flex items-center justify-between border-t border-line/60 pt-2">
                                <span class="font-medium text-ink">Closing Cash Variance:</span>
                                <div>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-bold"
                                          :class="selectedClosing.variance_status === 'exact' ? 'bg-emerald-500/10 text-emerald-600' : 'bg-rose-500/10 text-rose-600'">
                                        <span x-text="(parseFloat(selectedClosing.variance) === 0 ? '✓ Exact Match (' : (parseFloat(selectedClosing.variance) > 0 ? '+৳' : '-৳')) + selectedClosing.variance + (parseFloat(selectedClosing.variance) === 0 ? ')' : ' discrepancy')"></span>
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    {{-- Audit Trail & Notes --}}
                    <div class="rounded-2xl border border-line bg-surface p-4 space-y-2 text-xs">
                        <h4 class="text-2xs font-bold uppercase tracking-wider text-muted">Audit & Verification</h4>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                            <div>
                                <span class="text-muted block">Closed By:</span>
                                <strong class="text-ink font-semibold" x-text="selectedClosing.closed_by"></strong>
                            </div>
                            <div>
                                <span class="text-muted block">Timestamp:</span>
                                <span class="text-ink" x-text="selectedClosing.closed_at"></span>
                            </div>
                        </div>
                        <template x-if="selectedClosing.note">
                            <div class="pt-2 border-t border-line/60">
                                <span class="text-muted block">Closing Notes:</span>
                                <p class="text-ink mt-0.5 italic" x-text="selectedClosing.note"></p>
                            </div>
                        </template>
                        <template x-if="selectedClosing.status === 'reopened'">
                            <div class="pt-2 border-t border-line/60 bg-amber-500/5 p-2.5 rounded-xl">
                                <span class="text-amber-700 dark:text-amber-400 font-bold block">Reopened By Super Admin:</span>
                                <p class="text-ink mt-0.5" x-text="selectedClosing.reopened_by + ' on ' + selectedClosing.reopened_at"></p>
                                <p class="text-muted text-2xs mt-0.5" x-text="'Reason: ' + selectedClosing.reopen_reason"></p>
                            </div>
                        </template>
                    </div>

                    {{-- Modal Footer --}}
                    <div class="flex items-center justify-between pt-2 border-t border-line">
                        <a href="{{ route('account-transfers.index') }}"
                           class="text-xs font-semibold text-brand-500 hover:underline">
                            View Remittances →
                        </a>
                        <button type="button" @click="closeModal()"
                                class="btn-scale rounded-2xl bg-brand-500 px-5 py-2 text-xs font-semibold text-white shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                            Done
                        </button>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>
@endsection
