<div class="space-y-6">
    {{-- Single Unified Hand Stock & Return Card --}}
    <div class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6 space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-line pb-4">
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

        @if(isset($incomingTransfers) && $incomingTransfers->isNotEmpty())
            <div class="flex flex-col gap-3 rounded-2xl border border-warning/35 bg-warning/10 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-2.5 text-xs sm:text-sm text-ink">
                    <x-icon name="truck" class="size-4 text-warning shrink-0" />
                    <span><strong>{{ $incomingTransfers->count() }} incoming {{ Str::plural('transfer', $incomingTransfers->count()) }}</strong> awaiting confirmation.</span>
                </div>
                <a href="{{ route('dsrs.stock-transfers', $dsr) }}"
                   class="btn-scale inline-flex items-center gap-1.5 rounded-xl bg-brand-500 px-3.5 py-2 text-xs font-semibold text-on-brand shadow-2xs hover:bg-brand-600 transition-colors shrink-0">
                    <span>Review &amp; accept</span>
                    <x-icon name="arrow-up-right" class="size-3.5" />
                </a>
            </div>
        @endif

        {{-- Held Stock List --}}
        <div class="divide-y divide-line text-sm">
            @forelse($stock as $row)
                <div class="py-3 space-y-1">
                    <div class="flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-ink">{{ $row->unit?->displayName() ?? $row->unit?->product?->name ?? 'Product' }}</p>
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
                <div class="py-6 text-center">
                    <x-empty-state message="No assigned stock currently held." />
                </div>
            @endforelse
        </div>

        {{-- Warehouse Stock Movement Form (Authorized Warehouse Users) --}}
        @can('dsr-stock.manage')
            <form method="POST" action="{{ route('dsrs.issues.store', $dsr) }}" class="space-y-4 border-t border-line pt-5" x-data="{ ...dsrIssueForm(), movementType: '{{ old('movement', 'issue') }}' }">
                @csrf
                <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">

                <div>
                    <h3 class="text-sm font-bold text-ink">Record warehouse stock movement</h3>
                    <p class="text-xs text-muted">Updates both Main Warehouse and representative ledgers.</p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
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
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                            Reason / movement note <span x-show="movementType === 'damage'" class="text-danger">*</span>
                        </label>
                        <input name="note" value="{{ old('note') }}" placeholder="Required for damage; recommended for movements"
                               class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    </div>
                </div>

                <div class="space-y-2.5">
                    <template x-for="(item, index) in items" :key="item.key">
                        <div class="grid gap-3 rounded-2xl border border-line bg-soft/35 p-3 sm:grid-cols-[1fr_130px_auto] items-end">
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Product</label>
                                <select :name="`items[${index}][unit_id]`" required class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                                    <option value="">Select product</option>
                                    @foreach($units as $unit)
                                        <option value="{{ $unit->id }}">{{ $unit->displayName() }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Quantity</label>
                                <input :name="`items[${index}][quantity]`" type="number" min="1" required placeholder="Qty"
                                       class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                            </div>
                            <button type="button" x-show="items.length > 1" @click="remove(index)" class="rounded-xl px-3 py-2 text-xs font-semibold text-danger hover:bg-danger/10 cursor-pointer">Remove</button>
                        </div>
                    </template>
                </div>

                <div x-show="movementType === 'adjustment_in' || movementType === 'adjustment_out'" x-cloak>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Adjustment authorization reference <span class="text-danger">*</span>
                    </label>
                    <input name="approval_reference" value="{{ old('approval_reference') }}" placeholder="Required for an authorized adjustment"
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                </div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <button type="button" @click="add()" class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-brand-500/30 bg-brand-500/10 px-3 py-2 text-xs font-bold text-brand-500 hover:bg-brand-500/20 transition-colors cursor-pointer">
                        <x-icon name="plus" class="size-3.5" />
                        <span>Add product line</span>
                    </button>
                    <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                        <x-icon name="check" class="size-4" />
                        <span>Record stock movement</span>
                    </button>
                </div>
            </form>
        @endcan

        {{-- Representative Stock Return Request --}}
        @if((auth()->id() === $dsr->user_id || auth()->user()->can('dsr-stock.manage')) && $stock->isNotEmpty())
            <form method="POST" action="{{ route('dsrs.stock-returns.store', $dsr) }}" class="space-y-4 border-t border-line pt-5" x-data="dsrIssueForm()">
                @csrf
                <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-ink">Request return to Main Warehouse</h3>
                        <p class="text-xs text-muted">Returned stock stays on your ledger until warehouse confirms receipt.</p>
                    </div>
                    <button type="button" @click="add()" class="btn-scale inline-flex items-center gap-1.5 rounded-xl border border-warning/40 bg-warning/10 px-3 py-1.5 text-xs font-bold text-warning hover:bg-warning/20 transition-colors cursor-pointer">
                        <x-icon name="plus" class="size-3.5" />
                        <span>Add return line</span>
                    </button>
                </div>

                <div class="space-y-2.5">
                    <template x-for="(item, index) in items" :key="item.key">
                        <div class="grid gap-3 rounded-2xl border border-line bg-soft/35 p-3 sm:grid-cols-[1fr_140px_auto] items-end">
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Held Product</label>
                                <select :name="`items[${index}][unit_id]`" required class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                                    <option value="">Select held product</option>
                                    @foreach($stock as $row)
                                        <option value="{{ $row->unit_id }}">{{ $row->unit?->displayName() ?? $row->unit?->product?->name }} · {{ $row->quantity }} held</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-muted mb-1">Return Qty</label>
                                <input :name="`items[${index}][quantity]`" type="number" min="1" required placeholder="Qty"
                                       class="w-full rounded-xl border border-line bg-surface px-3 py-2 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                            </div>
                            <button type="button" x-show="items.length > 1" @click="remove(index)" class="rounded-xl px-3 py-2 text-xs font-semibold text-danger hover:bg-danger/10 cursor-pointer">Remove</button>
                        </div>
                    </template>
                </div>

                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <input name="note" placeholder="Optional note for warehouse team"
                           class="w-full sm:flex-1 rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    <button type="submit" class="btn-scale inline-flex items-center justify-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer shrink-0">
                        <x-icon name="check" class="size-4" />
                        <span>Submit return request</span>
                    </button>
                </div>
            </form>
        @endif

        {{-- Recent Return Requests --}}
        @if(isset($stockReturns) && $stockReturns->isNotEmpty())
            <div class="border-t border-line pt-5 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <h3 class="text-sm font-bold text-ink">Recent return requests</h3>
                    @can('dsr-stock.manage')
                        <a href="{{ route('dsrs.stock-returns.index') }}" class="text-xs font-semibold text-brand-500 hover:text-brand-600">Open approval queue &rarr;</a>
                    @endcan
                </div>
                <div class="divide-y divide-line text-xs">
                    @foreach($stockReturns as $stockReturn)
                        <div class="py-2.5 flex flex-wrap items-center justify-between gap-2">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-bold text-ink tabular-nums">{{ $stockReturn->return_no }}</span>
                                    <x-status-badge :status="$stockReturn->status" />
                                    <span class="text-muted">{{ $stockReturn->requested_at?->format('d M Y H:i') }}</span>
                                </div>
                                <p class="mt-0.5 text-muted">
                                    {{ $stockReturn->items->map(fn ($item) => ($item->unit?->product?->name ?? 'Product').' × '.$item->quantity)->join(', ') }}
                                </p>
                                @if($stockReturn->rejection_reason)
                                    <p class="mt-0.5 font-medium text-danger">Rejected: {{ $stockReturn->rejection_reason }}</p>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    {{-- Recent Stock Movements Table --}}
    @include('dsr.partials.stock-movements-table', [
        'movementTimeline' => $movementTimeline ?? collect(),
        'title' => 'Recent stock movements',
        'subtitle' => 'Live movement tracking from source to destination across incoming transfers, warehouse issues, field sales, returns, and adjustments.',
    ])
</div>
