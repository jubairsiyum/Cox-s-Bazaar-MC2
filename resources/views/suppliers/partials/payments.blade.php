<div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card"
     x-data="{
         filter: 'all',
         search: '',
         matches(ref, order, branch, method, counted) {
             if (this.filter === 'counted' && !counted) return false;
             if (this.filter === 'pending' && counted) return false;
             const q = this.search.trim().toLowerCase();
             if (!q) return true;
             return ref.toLowerCase().includes(q) || order.toLowerCase().includes(q) || branch.toLowerCase().includes(q) || method.toLowerCase().includes(q);
         }
     }">
    <div class="flex flex-wrap items-center gap-4 pb-4 mb-5 border-b border-line">
        <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
            <x-icon name="payments" class="size-5" />
        </div>
        <div class="min-w-0 flex-1">
            <h2 class="text-base sm:text-lg font-bold text-ink">Payments</h2>
            <p class="text-xs text-muted">Every payment made to {{ $supplier->name }}, newest first. Pending payments are not counted until approved.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs tabular-nums">
            <div class="rounded-2xl border border-line bg-soft/50 px-3 py-1.5">
                <span class="text-[10px] uppercase tracking-wider text-muted block">Against invoices</span>
                <strong class="text-ink">{{ \App\Helpers\Money::format($payments['invoice_total']) }}</strong>
            </div>
            <div class="rounded-2xl border border-line bg-soft/50 px-3 py-1.5">
                <span class="text-[10px] uppercase tracking-wider text-muted block">Supplier-level</span>
                <strong class="text-ink">{{ \App\Helpers\Money::format($payments['supplier_total']) }}</strong>
            </div>
            <div class="rounded-2xl border border-success/20 bg-success/10 px-3 py-1.5">
                <span class="text-[10px] uppercase tracking-wider text-success block">Total</span>
                <strong class="text-sm text-success">{{ \App\Helpers\Money::format($payments['total']) }}</strong>
            </div>
        </div>
    </div>

    @if($payments['rows']->isEmpty())
        <x-empty-state message="No payments recorded for this supplier yet." />
    @else
        {{-- Filter & Search Toolbar --}}
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between mb-4">
            <div class="flex flex-wrap items-center gap-1.5">
                <button type="button" x-on:click="filter = 'all'"
                        class="rounded-xl px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                        :class="filter === 'all' ? 'bg-brand-500 text-on-brand shadow-xs' : 'bg-soft text-muted hover:text-ink'">
                    All ({{ $payments['rows']->count() }})
                </button>
                <button type="button" x-on:click="filter = 'counted'"
                        class="rounded-xl px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                        :class="filter === 'counted' ? 'bg-success text-white shadow-xs' : 'bg-soft text-muted hover:text-ink'">
                    Approved ({{ $payments['rows']->where('counted', true)->count() }})
                </button>
                @if($payments['rows']->where('counted', false)->isNotEmpty())
                    <button type="button" x-on:click="filter = 'pending'"
                            class="rounded-xl px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                            :class="filter === 'pending' ? 'bg-warning text-white shadow-xs' : 'bg-soft text-muted hover:text-ink'">
                        Pending / Uncounted ({{ $payments['rows']->where('counted', false)->count() }})
                    </button>
                @endif
            </div>
            <div class="relative w-full sm:w-64">
                <x-icon name="search" class="size-4 text-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input type="search" x-model="search" placeholder="Search ref, order, branch, method..."
                       class="w-full rounded-xl border border-line bg-surface pl-9 pr-3 py-2 text-xs text-ink placeholder:text-muted focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20 transition-all">
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-line text-[11px] font-bold uppercase tracking-wider text-muted">
                        <th class="py-3 pr-4">Date</th>
                        <th class="py-3 px-4">Type</th>
                        <th class="py-3 px-4 text-end">Amount</th>
                        <th class="py-3 px-4">Method</th>
                        <th class="py-3 px-4">Reference / Note</th>
                        <th class="py-3 px-4">Branch</th>
                        <th class="py-3 px-4">Order</th>
                        <th class="py-3 px-4">Recorded By</th>
                        <th class="py-3 pl-4">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($payments['rows'] as $payment)
                        <tr class="border-b border-line/70 hover:bg-soft/40 transition-colors {{ $payment['counted'] ? '' : 'opacity-70' }}"
                            x-show="matches(@js($payment['reference'] ?? ''), @js($payment['order'] ?? ''), @js($payment['branch'] ?? ''), @js($payment['method'] ?? ''), {{ $payment['counted'] ? 'true' : 'false' }})">
                            <td class="py-3 pr-4 text-xs text-muted whitespace-nowrap tabular-nums">{{ $payment['date']->format('d M Y') }}</td>
                            <td class="py-3 px-4 text-xs text-muted whitespace-nowrap">{{ $payment['kind'] }}</td>
                            <td class="py-3 px-4 text-end tabular-nums font-semibold text-success">{{ \App\Helpers\Money::format($payment['amount']) }}</td>
                            <td class="py-3 px-4 text-xs text-ink">{{ $payment['method'] }}</td>
                            <td class="py-3 px-4 text-xs text-muted break-words max-w-xs">{{ $payment['reference'] ?: '—' }}</td>
                            <td class="py-3 px-4 text-xs text-muted">{{ $payment['branch'] }}</td>
                            <td class="py-3 px-4 text-xs font-semibold text-ink tabular-nums">{{ $payment['order'] }}</td>
                            <td class="py-3 px-4 text-xs text-muted">{{ $payment['recorded_by'] }}</td>
                            <td class="py-3 pl-4">
                                <x-status-badge :status="$payment['status_key']" :label="$payment['status_label']" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
