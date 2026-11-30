<div class="rounded-3xl border border-line bg-surface p-5 sm:p-6 shadow-card"
     x-data="{
         filter: 'all',
         search: '',
         matches(ref, order, branch, products, counted) {
             if (this.filter === 'approved' && !counted) return false;
             if (this.filter === 'other' && counted) return false;
             const q = this.search.trim().toLowerCase();
             if (!q) return true;
             return ref.toLowerCase().includes(q) || order.toLowerCase().includes(q) || branch.toLowerCase().includes(q) || products.toLowerCase().includes(q);
         }
     }">
    <div class="flex flex-wrap items-center gap-4 pb-4 mb-5 border-b border-line">
        <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-warning/10 text-warning ring-1 ring-warning/20">
            <x-icon name="warehouse" class="size-5" />
        </div>
        <div class="min-w-0 flex-1">
            <h2 class="text-base sm:text-lg font-bold text-ink">Purchase Returns</h2>
            <p class="text-xs text-muted">Goods returned to {{ $supplier->name }}. An approved return adds its unpaid remainder to the supplier's return due; a pending or rejected return adds nothing.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-xs tabular-nums">
            <div class="rounded-2xl border border-line bg-soft/50 px-3 py-1.5">
                <span class="text-[10px] uppercase tracking-wider text-muted block">Returned value</span>
                <strong class="text-ink">{{ \App\Helpers\Money::format($returns['value_total']) }}</strong>
            </div>
            <div class="rounded-2xl border border-success/20 bg-success/10 px-3 py-1.5">
                <span class="text-[10px] uppercase tracking-wider text-success block">Refunded</span>
                <strong class="text-success">{{ \App\Helpers\Money::format($returns['refunded_total']) }}</strong>
            </div>
            <div class="rounded-2xl border border-danger/20 bg-danger/10 px-3 py-1.5">
                <span class="text-[10px] uppercase tracking-wider text-danger block">Return due added</span>
                <strong class="text-danger">{{ \App\Helpers\Money::format($returns['due_total']) }}</strong>
            </div>
        </div>
    </div>

    @if($returns['rows']->isEmpty())
        <x-empty-state message="No purchase returns recorded for this supplier yet." />
    @else
        {{-- Filter & Search Toolbar --}}
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between mb-4">
            <div class="flex flex-wrap items-center gap-1.5">
                <button type="button" x-on:click="filter = 'all'"
                        class="rounded-xl px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                        :class="filter === 'all' ? 'bg-brand-500 text-on-brand shadow-xs' : 'bg-soft text-muted hover:text-ink'">
                    All ({{ $returns['rows']->count() }})
                </button>
                <button type="button" x-on:click="filter = 'approved'"
                        class="rounded-xl px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                        :class="filter === 'approved' ? 'bg-success text-white shadow-xs' : 'bg-soft text-muted hover:text-ink'">
                    Approved ({{ $returns['rows']->where('counted', true)->count() }})
                </button>
                @if($returns['rows']->where('counted', false)->isNotEmpty())
                    <button type="button" x-on:click="filter = 'other'"
                            class="rounded-xl px-3 py-1.5 text-xs font-semibold transition-colors cursor-pointer"
                            :class="filter === 'other' ? 'bg-warning text-white shadow-xs' : 'bg-soft text-muted hover:text-ink'">
                        Pending / Rejected ({{ $returns['rows']->where('counted', false)->count() }})
                    </button>
                @endif
            </div>
            <div class="relative w-full sm:w-64">
                <x-icon name="search" class="size-4 text-muted absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                <input type="search" x-model="search" placeholder="Search ref, invoice, branch, product..."
                       class="w-full rounded-xl border border-line bg-surface pl-9 pr-3 py-2 text-xs text-ink placeholder:text-muted focus:border-brand-500 focus:outline-hidden focus:ring-2 focus:ring-brand-500/20 transition-all">
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                    <tr class="border-b border-line text-[11px] font-bold uppercase tracking-wider text-muted">
                        <th class="py-3 pr-4">Date</th>
                        <th class="py-3 px-4">Reference</th>
                        <th class="py-3 px-4">Branch</th>
                        <th class="py-3 px-4">Invoice</th>
                        <th class="py-3 px-4">Products Returned</th>
                        <th class="py-3 px-4 text-end">Qty</th>
                        <th class="py-3 px-4 text-end">Value</th>
                        <th class="py-3 px-4 text-end">Refunded</th>
                        <th class="py-3 px-4 text-end">Return Due Added</th>
                        <th class="py-3 pl-4">Approval</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($returns['rows'] as $return)
                        @php
                            $productNames = collect($return['lines'])->pluck('product')->implode(' ');
                        @endphp
                        <tr class="border-b border-line/70 align-top hover:bg-soft/40 transition-colors {{ $return['counted'] ? '' : 'opacity-70' }}"
                            x-show="matches(@js($return['reference'] ?? ''), @js($return['order'] ?? ''), @js($return['branch'] ?? ''), @js($productNames), {{ $return['counted'] ? 'true' : 'false' }})">
                            <td class="py-3.5 pr-4 text-xs text-muted whitespace-nowrap tabular-nums">{{ $return['date']->format('d M Y') }}</td>
                            <td class="py-3.5 px-4 text-xs font-semibold text-ink tabular-nums">{{ $return['reference'] }}</td>
                            <td class="py-3.5 px-4 text-xs text-muted">{{ $return['branch'] }}</td>
                            <td class="py-3.5 px-4 text-xs text-muted tabular-nums">{{ $return['order'] }}</td>
                            <td class="py-3.5 px-4 text-xs text-ink">
                                <ul class="space-y-1">
                                    @forelse($return['lines'] as $line)
                                        <li class="inline-flex flex-wrap items-center gap-1.5 rounded-lg bg-soft/60 px-2 py-0.5 mr-1">
                                            <span class="font-medium text-ink">{{ $line['product'] }}</span>
                                            <span class="text-muted tabular-nums">× {{ $line['quantity'] }} @ {{ \App\Helpers\Money::format($line['rate']) }}</span>
                                        </li>
                                    @empty
                                        <li class="text-muted">No products recorded.</li>
                                    @endforelse
                                </ul>
                            </td>
                            <td class="py-3.5 px-4 text-end tabular-nums">{{ $return['quantity'] }}</td>
                            <td class="py-3.5 px-4 text-end tabular-nums text-ink">{{ \App\Helpers\Money::format($return['value']) }}</td>
                            <td class="py-3.5 px-4 text-end tabular-nums text-success">{{ \App\Helpers\Money::format($return['refunded']) }}</td>
                            <td class="py-3.5 px-4 text-end tabular-nums font-semibold {{ $return['due_added'] > 0 ? 'text-danger' : 'text-muted' }}">
                                {{ $return['counted'] ? \App\Helpers\Money::format($return['due_added']) : '—' }}
                            </td>
                            <td class="py-3.5 pl-4">
                                <x-status-badge :status="$return['status_key']" :label="$return['status_label']" />
                                <span class="block mt-1 text-[11px] text-muted">by {{ $return['recorded_by'] }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr class="text-sm font-bold text-ink">
                        <td class="py-3 pr-4" colspan="5">Total (approved)</td>
                        <td class="py-3 px-4 text-end tabular-nums">{{ $returns['quantity_total'] }}</td>
                        <td class="py-3 px-4 text-end tabular-nums">{{ \App\Helpers\Money::format($returns['value_total']) }}</td>
                        <td class="py-3 px-4 text-end tabular-nums text-success">{{ \App\Helpers\Money::format($returns['refunded_total']) }}</td>
                        <td class="py-3 px-4 text-end tabular-nums text-danger">{{ \App\Helpers\Money::format($returns['due_total']) }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
</div>
