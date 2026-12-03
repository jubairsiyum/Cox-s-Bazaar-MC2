<div class="space-y-6">
    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Held Stock Summary --}}
        <section class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6">
            <div class="flex items-start justify-between gap-3 border-b border-line pb-4">
                <div class="flex items-center gap-3">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                        <x-icon name="box" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base sm:text-lg font-bold text-ink">{{ $dsr->isDsr() ? 'DSR Hand Stock' : 'SR Assigned Stock' }}</h2>
                        <p class="text-xs text-muted">Current quantity derived from the stock movement ledger.</p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('dsrs.stock', $dsr) }}" class="inline-flex items-center gap-1.5 rounded-xl border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-muted hover:bg-soft hover:text-ink" title="Reload current stock from the movement ledger">
                        <x-icon name="refresh" class="size-3.5" />
                        <span>Refresh</span>
                    </a>
                    <span class="inline-flex items-center rounded-full bg-brand-500/10 px-3 py-1 text-xs font-bold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                        {{ number_format((int) $stock->sum('quantity')) }} units
                    </span>
                </div>
            </div>

            <div class="mt-4 divide-y divide-line text-sm">
                @forelse($stock as $row)
                    <div class="flex items-center justify-between gap-3 py-3">
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-ink">{{ $row->unit?->product?->name }}</p>
                            <p class="text-xs text-muted tabular-nums">Unit #{{ $row->unit_id }}</p>
                        </div>
                        <span class="inline-flex items-center rounded-xl bg-soft px-3 py-1 text-xs font-bold text-ink tabular-nums">
                            {{ number_format((int) $row->quantity) }}
                        </span>
                    </div>
                @empty
                    <div class="py-8 text-center">
                        <x-empty-state message="No assigned stock currently held." />
                    </div>
                @endforelse
            </div>
        </section>

        {{-- Warehouse Stock Movement Form --}}
        @can('dsr-stock.manage')
            <form method="POST" action="{{ route('dsrs.issues.store', $dsr) }}" class="space-y-4 rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6" x-data="{ ...dsrIssueForm(), movementType: '{{ old('movement', 'issue') }}' }">
                @csrf
                <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">

                <div class="flex items-center gap-3 border-b border-line pb-4">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                        <x-icon name="truck" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base sm:text-lg font-bold text-ink">Stock movement</h2>
                        <p class="text-xs text-muted">Updates both Main Warehouse and representative ledgers. Cost is sourced from the product record.</p>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Movement type <span class="text-danger">*</span>
                    </label>
                    <select name="movement" x-model="movementType" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                        <option value="issue">Issue from Main Warehouse</option>
                        <option value="return">Return unsold stock to Main Warehouse</option>
                        <option value="damage">Record damaged stock</option>
                        <option value="adjustment_in">Authorized stock increase</option>
                        <option value="adjustment_out">Authorized stock decrease</option>
                    </select>
                </div>

                <div class="space-y-3">
                    <template x-for="(item, index) in items" :key="item.key">
                        <div class="grid gap-3 rounded-2xl border border-line bg-soft/35 p-3.5 sm:grid-cols-[1fr_130px_auto] items-end">
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Product</label>
                                <select :name="`items[${index}][unit_id]`" required class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                                    <option value="">Select product</option>
                                    @foreach($units as $unit)
                                        <option value="{{ $unit->id }}">{{ $unit->product?->name }} / {{ $unit->id }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Quantity</label>
                                <input :name="`items[${index}][quantity]`" type="number" min="1" required placeholder="Qty"
                                       class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                            </div>
                            <button type="button" x-show="items.length > 1" @click="remove(index)" class="rounded-xl px-3 py-2.5 text-xs font-semibold text-danger hover:bg-danger/10 cursor-pointer">Remove</button>
                        </div>
                    </template>
                </div>

                <button type="button" @click="add()" class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-brand-500/30 bg-brand-500/10 px-3 py-2 text-xs font-bold text-brand-500 hover:bg-brand-500/20 transition-colors cursor-pointer">
                    <x-icon name="plus" class="size-3.5" />
                    <span>Add product line</span>
                </button>

                <div x-show="movementType === 'adjustment_in' || movementType === 'adjustment_out'" x-cloak>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Adjustment authorization reference <span class="text-danger">*</span>
                    </label>
                    <input name="approval_reference" value="{{ old('approval_reference') }}" placeholder="Required for an authorized adjustment"
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Reason / movement note <span x-show="movementType === 'damage'" class="text-danger">*</span>
                    </label>
                    <textarea name="note" rows="2" placeholder="Required for damage; recommended for all movements"
                              class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">{{ old('note') }}</textarea>
                </div>

                <div class="flex justify-end pt-2">
                    <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                        <x-icon name="check" class="size-4" />
                        <span>Record stock movement</span>
                    </button>
                </div>
            </form>
        @endcan

        {{-- Representative Stock Return Request --}}
        @if((auth()->id() === $dsr->user_id || auth()->user()->can('dsr-stock.manage')) && $stock->isNotEmpty())
            <form method="POST" action="{{ route('dsrs.stock-returns.store', $dsr) }}" class="space-y-4 rounded-3xl border border-warning/30 bg-surface p-5 shadow-card sm:p-6 lg:col-span-2" x-data="dsrIssueForm()">
                @csrf
                <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">

                <div class="flex items-center gap-3 border-b border-line pb-4">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-warning/15 text-warning ring-1 ring-warning/30">
                        <x-icon name="alert-triangle" class="size-5" />
                    </div>
                    <div>
                        <h2 class="text-base sm:text-lg font-bold text-ink">Request return to Main Warehouse</h2>
                        <p class="text-xs sm:text-sm text-muted">Returned products stay in your hand-stock ledger until Warehouse confirms physical receipt.</p>
                    </div>
                </div>

                <div class="space-y-3">
                    <template x-for="(item, index) in items" :key="item.key">
                        <div class="grid gap-3 rounded-2xl border border-line bg-soft/35 p-3.5 sm:grid-cols-[1fr_150px_auto] items-end">
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Held Product</label>
                                <select :name="`items[${index}][unit_id]`" required class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                                    <option value="">Select held product</option>
                                    @foreach($stock as $row)
                                        <option value="{{ $row->unit_id }}">{{ $row->unit?->product?->name }} · {{ $row->quantity }} held</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Return Quantity</label>
                                <input :name="`items[${index}][quantity]`" type="number" min="1" required placeholder="Qty"
                                       class="w-full rounded-xl border border-line bg-surface px-3 py-2.5 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                            </div>
                            <button type="button" x-show="items.length > 1" @click="remove(index)" class="rounded-xl px-3 py-2.5 text-xs font-semibold text-danger hover:bg-danger/10 cursor-pointer">Remove</button>
                        </div>
                    </template>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <button type="button" @click="add()" class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-warning/40 bg-warning/10 px-3 py-2 text-xs font-bold text-warning hover:bg-warning/20 transition-colors cursor-pointer">
                        <x-icon name="plus" class="size-3.5" />
                        <span>Add return line</span>
                    </button>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Return note
                    </label>
                    <textarea name="note" rows="2" placeholder="Optional note for warehouse team"
                              class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20"></textarea>
                </div>

                <div class="flex justify-end">
                    <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                        <x-icon name="check" class="size-4" />
                        <span>Submit return request</span>
                    </button>
                </div>
            </form>
        @endif
    </div>

    {{-- Recent Return Requests --}}
    @if(isset($stockReturns) && $stockReturns->isNotEmpty())
        <section class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6">
            <div class="mb-4 flex items-center justify-between gap-2">
                <div>
                    <h2 class="text-base sm:text-lg font-bold text-ink">Recent return requests</h2>
                    <p class="text-xs text-muted">Warehouse confirmation status for submitted stock returns.</p>
                </div>
                @can('dsr-stock.manage')
                    <a href="{{ route('dsrs.stock-returns.index') }}" class="text-xs font-semibold text-brand-500 hover:text-brand-600">Open approval queue &rarr;</a>
                @endcan
            </div>

            <div class="space-y-3">
                @foreach($stockReturns as $stockReturn)
                    <div class="flex flex-col gap-2 rounded-2xl border border-line bg-soft/35 p-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="font-bold text-ink tabular-nums">{{ $stockReturn->return_no }}</span>
                                <x-status-badge :status="$stockReturn->status" />
                                <span class="text-xs text-muted">{{ $stockReturn->requested_at?->format('d M Y H:i') }}</span>
                            </div>
                            <p class="mt-1 text-xs text-muted">
                                {{ $stockReturn->items->map(fn ($item) => ($item->unit?->product?->name ?? 'Product').' × '.$item->quantity)->join(', ') }}
                            </p>
                            @if($stockReturn->rejection_reason)
                                <p class="mt-1 text-xs font-medium text-danger">Rejected: {{ $stockReturn->rejection_reason }}</p>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Recent Stock Movements Table --}}
    <section class="overflow-hidden rounded-3xl border border-line bg-surface shadow-card">
        <div class="border-b border-line p-5 sm:p-6">
            <h2 class="text-base sm:text-lg font-bold text-ink">Recent stock movements</h2>
            <p class="text-xs text-muted">Chronological ledger of issues, sales deductions, returns, and adjustments.</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-5 py-3">Date</th>
                        <th class="px-4 py-3">Product</th>
                        <th class="px-4 py-3">Movement</th>
                        <th class="px-4 py-3 text-right">Quantity</th>
                        <th class="px-4 py-3">Location</th>
                        <th class="px-5 py-3">Reference / Note</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @forelse($stockMovements as $movement)
                        <tr class="hover:bg-soft/40 transition-colors">
                            <td class="whitespace-nowrap px-5 py-3.5 text-xs text-muted tabular-nums">{{ $movement->movement_date?->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-3.5 font-medium text-ink">{{ $movement->unit?->product?->name }}</td>
                            <td class="px-4 py-3.5">
                                <span class="inline-flex items-center rounded-full bg-soft px-2.5 py-0.5 text-xs font-semibold text-ink">
                                    {{ ucfirst(str_replace('_', ' ', $movement->type)) }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5 text-right font-bold tabular-nums {{ $movement->quantity > 0 ? 'text-success' : 'text-danger' }}">
                                {{ $movement->quantity > 0 ? '+' : '' }}{{ $movement->quantity }}
                            </td>
                            <td class="px-4 py-3.5 text-muted">{{ $movement->location?->name ?? 'Representative stock' }}</td>
                            <td class="px-5 py-3.5 text-xs text-muted">{{ $movement->issue_reference ?? $movement->reference?->invoice_no ?? $movement->reference?->return_no ?? $movement->note ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-10 text-center">
                                <x-empty-state message="No stock movements recorded." />
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
