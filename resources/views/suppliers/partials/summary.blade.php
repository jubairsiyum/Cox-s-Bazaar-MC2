@php
    $collectionPct = $summary['purchased'] > 0 ? min(100, (int) round(($summary['paid'] / $summary['purchased']) * 100)) : 0;
    $clearedBranches = max(0, $summary['branch_count'] - $summary['branches_with_dues']);
    $clearedPct = $summary['branch_count'] > 0 ? min(100, (int) round(($clearedBranches / $summary['branch_count']) * 100)) : 0;
    $isPortalView = $isSupplierPortal ?? (auth()->user()?->isSupplierPortalUser() ?? false);
@endphp

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
    <div class="rounded-3xl border border-line bg-surface p-5 shadow-card lift flex flex-col justify-between">
        <div class="flex items-start justify-between gap-3">
            <div>
                <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Total Purchased</span>
                <p class="text-2xl font-bold tracking-tight text-ink mt-1.5 tabular-nums">{{ \App\Helpers\Money::format($summary['purchased']) }}</p>
            </div>
            <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                <x-icon name="truck" class="size-5" />
            </div>
        </div>
        <div class="mt-3 flex items-center justify-between gap-2 text-xs text-muted">
            <span>Grand total of {{ $summary['live_orders'] }} live {{ Str::plural('order', $summary['live_orders']) }}, cancelled excluded</span>
            @if($isPortalView)
                <a href="{{ route('suppliers.my-profile.section', 'orders') }}" class="shrink-0 font-semibold text-brand-500 hover:underline">Orders →</a>
            @endif
        </div>
    </div>

    <div class="rounded-3xl border border-line bg-surface p-5 shadow-card lift flex flex-col justify-between">
        <div class="flex items-start justify-between gap-3">
            <div>
                <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Total Paid</span>
                <p class="text-2xl font-bold tracking-tight text-success mt-1.5 tabular-nums">{{ \App\Helpers\Money::format($summary['paid']) }}</p>
            </div>
            <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                <x-icon name="payments" class="size-5" />
            </div>
        </div>
        <div class="mt-3 space-y-1.5">
            <div class="h-1.5 w-full rounded-full bg-soft overflow-hidden">
                <div class="h-full rounded-full bg-success transition-all duration-500" style="width: {{ $collectionPct }}%"></div>
            </div>
            <div class="flex items-center justify-between gap-2 text-xs text-muted">
                <span>Applied against purchase invoices ({{ $collectionPct }}% collected)</span>
                @if($isPortalView)
                    <a href="{{ route('suppliers.my-profile.section', 'payments') }}" class="shrink-0 font-semibold text-brand-500 hover:underline">Payments →</a>
                @endif
            </div>
        </div>
    </div>

    <div class="rounded-3xl border border-line bg-surface p-5 shadow-card lift flex flex-col justify-between">
        <div class="flex items-start justify-between gap-3">
            <div>
                <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Outstanding Due</span>
                <p class="text-2xl font-bold tracking-tight {{ $summary['due'] > 0 ? 'text-danger' : 'text-success' }} mt-1.5 tabular-nums">{{ \App\Helpers\Money::format($summary['due']) }}</p>
            </div>
            <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl {{ $summary['due'] > 0 ? 'bg-danger/10 text-danger ring-danger/20' : 'bg-success/10 text-success ring-success/20' }} ring-1">
                <x-icon name="wallet" class="size-5" />
            </div>
        </div>
        <div class="mt-3 flex items-center justify-between gap-2 text-xs text-muted">
            <span>Purchased minus paid, across all branches in view</span>
            @if($isPortalView)
                <a href="{{ route('suppliers.my-profile.section', $summary['due'] > 0 ? 'requests' : 'dues') }}" class="shrink-0 font-semibold text-brand-500 hover:underline">
                    {{ $summary['due'] > 0 ? 'Request →' : 'Dues →' }}
                </a>
            @endif
        </div>
    </div>

    <div class="rounded-3xl border border-line bg-surface p-5 shadow-card lift flex flex-col justify-between">
        <div class="flex items-start justify-between gap-3">
            <div>
                <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Total Returned</span>
                <p class="text-2xl font-bold tracking-tight text-ink mt-1.5 tabular-nums">{{ \App\Helpers\Money::format($summary['returned']) }}</p>
            </div>
            <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-warning/10 text-warning ring-1 ring-warning/20">
                <x-icon name="warehouse" class="size-5" />
            </div>
        </div>
        <div class="mt-3 flex items-center justify-between gap-2 text-xs text-muted">
            <span>Value of approved purchase returns</span>
            @if($isPortalView)
                <a href="{{ route('suppliers.my-profile.section', 'returns') }}" class="shrink-0 font-semibold text-brand-500 hover:underline">Returns →</a>
            @endif
        </div>
    </div>

    <div class="rounded-3xl border border-line bg-surface p-5 shadow-card lift flex flex-col justify-between">
        <div class="flex items-start justify-between gap-3">
            <div>
                <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Open Orders</span>
                <p class="text-2xl font-bold tracking-tight text-ink mt-1.5 tabular-nums">{{ $summary['open_orders'] }}</p>
            </div>
            <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                <x-icon name="enquiries" class="size-5" />
            </div>
        </div>
        <div class="mt-3 flex items-center justify-between gap-2 text-xs text-muted">
            <span>Not yet delivered and not cancelled</span>
            @if($isPortalView)
                <a href="{{ route('suppliers.my-profile.section', 'orders') }}" class="shrink-0 font-semibold text-brand-500 hover:underline">Inspect →</a>
            @endif
        </div>
    </div>

    <div class="rounded-3xl border border-line bg-surface p-5 shadow-card lift flex flex-col justify-between">
        <div class="flex items-start justify-between gap-3">
            <div>
                <span class="text-[11px] font-semibold text-muted uppercase tracking-wider">Branches With Dues</span>
                <p class="text-2xl font-bold tracking-tight text-ink mt-1.5 tabular-nums">{{ $summary['branches_with_dues'] }} <span class="text-sm font-medium text-muted">/ {{ $summary['branch_count'] }}</span></p>
            </div>
            <div class="flex size-11 shrink-0 items-center justify-center rounded-2xl bg-warning/10 text-warning ring-1 ring-warning/20">
                <x-icon name="store" class="size-5" />
            </div>
        </div>
        <div class="mt-3 space-y-1.5">
            @if($summary['branch_count'] > 0)
                <div class="h-1.5 w-full rounded-full bg-soft overflow-hidden">
                    <div class="h-full rounded-full bg-success transition-all duration-500" style="width: {{ $clearedPct }}%"></div>
                </div>
            @endif
            <div class="flex items-center justify-between gap-2 text-xs text-muted">
                <span>
                    <span class="font-semibold text-success">{{ $clearedBranches }} cleared</span>
                    · <span class="font-semibold text-warning">{{ $summary['branches_with_dues'] }} still owing</span>
                </span>
                @if($isPortalView)
                    <a href="{{ route('suppliers.my-profile.section', 'dues') }}" class="shrink-0 font-semibold text-brand-500 hover:underline">Branches →</a>
                @endif
            </div>
        </div>
    </div>
</div>
