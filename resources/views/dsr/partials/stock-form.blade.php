<div class="space-y-6">
    <div class="grid gap-5 lg:grid-cols-2">
        <section class="rounded-2xl border border-line bg-surface p-5 shadow-card">
            <h2 class="text-lg font-semibold">{{ $dsr->isDsr() ? 'DSR Hand Stock' : 'SR Assigned Stock' }}</h2>
            <p class="mt-1 text-sm text-muted">Current quantity is derived from the stock movement ledger.</p>
            <div class="mt-4 space-y-2 text-sm">
                @forelse($stock as $row)
                    <div class="flex justify-between border-b border-line py-2">
                        <span>{{ $row->unit?->product?->name }} <small class="text-muted">#{{ $row->unit_id }}</small></span>
                        <strong>{{ $row->quantity }}</strong>
                    </div>
                @empty
                    <p class="text-muted">No assigned stock currently held.</p>
                @endforelse
            </div>
        </section>

        @can('dsr-stock.manage')
            <form method="POST" action="{{ route('dsrs.issues.store', $dsr) }}" class="space-y-4 rounded-2xl border border-line bg-surface p-5 shadow-card" x-data="dsrIssueForm()">
                @csrf
                <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
                <h2 class="text-lg font-semibold">Stock movement</h2>
                <p class="text-sm text-muted">Issues and returns update both the Main Warehouse stock ledger and the representative stock ledger. Product cost is sourced from the product record.</p>
                <label class="block text-sm font-medium">Movement type
                    <select name="movement" required class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5">
                        <option value="issue">Issue from Main Warehouse</option>
                        <option value="return">Return unsold stock to Main Warehouse</option>
                        <option value="damage">Record damaged stock</option>
                        <option value="adjustment_in">Authorized stock increase</option>
                        <option value="adjustment_out">Authorized stock decrease</option>
                    </select>
                </label>
                <div class="space-y-3">
                    <template x-for="(item, index) in items" :key="item.key">
                        <div class="grid gap-3 sm:grid-cols-[1fr_140px_auto]">
                            <label class="block text-sm font-medium">Product
                                <select :name="`items[${index}][unit_id]`" required class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5">
                                    <option value="">Select product</option>
                                    @foreach($units as $unit)<option value="{{ $unit->id }}">{{ $unit->product?->name }} / {{ $unit->id }}</option>@endforeach
                                </select>
                            </label>
                            <label class="block text-sm font-medium">Quantity
                                <input :name="`items[${index}][quantity]`" type="number" min="1" required class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5">
                            </label>
                            <button type="button" x-show="items.length > 1" @click="remove(index)" class="self-end rounded-lg px-3 py-2 text-sm font-semibold text-danger hover:bg-danger/10">Remove</button>
                        </div>
                    </template>
                </div>
                <button type="button" @click="add()" class="rounded-lg border border-brand-500/30 px-3 py-2 text-sm font-semibold text-brand-600">+ Add product line</button>
                <label class="block text-sm font-medium">Adjustment authorization reference
                    <input name="approval_reference" placeholder="Required for an adjustment" class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5">
                </label>
                <label class="block text-sm font-medium">Reason / movement note
                    <textarea name="note" rows="2" placeholder="Required for damage; recommended for all movements" class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5"></textarea>
                </label>
                <button class="btn btn-primary">Record stock movement</button>
            </form>
        @endcan

        @if((auth()->id() === $dsr->user_id || auth()->user()->can('dsr-stock.manage')) && $stock->isNotEmpty())
            <form method="POST" action="{{ route('dsrs.stock-returns.store', $dsr) }}" class="space-y-4 rounded-2xl border border-warning/30 bg-warning/5 p-5 lg:col-span-2" x-data="dsrIssueForm()">
                @csrf
                <input type="hidden" name="submission_key" value="{{ old('submission_key', (string) \Illuminate\Support\Str::uuid()) }}">
                <h2 class="text-lg font-semibold">Request return to Main Warehouse</h2>
                <p class="text-sm text-muted">Returned products stay in your hand-stock ledger until Warehouse confirms receipt. Select the quantities you are physically returning.</p>
                <div class="space-y-3">
                    <template x-for="(item, index) in items" :key="item.key">
                        <div class="grid gap-3 sm:grid-cols-[1fr_140px_auto]">
                            <label class="block text-sm font-medium">Product
                                <select :name="`items[${index}][unit_id]`" required class="mt-1 w-full rounded-xl border border-line bg-surface px-3 py-2.5">
                                    <option value="">Select held product</option>
                                    @foreach($stock as $row)<option value="{{ $row->unit_id }}">{{ $row->unit?->product?->name }} · {{ $row->quantity }} held</option>@endforeach
                                </select>
                            </label>
                            <label class="block text-sm font-medium">Return quantity
                                <input :name="`items[${index}][quantity]`" type="number" min="1" required class="mt-1 w-full rounded-xl border border-line bg-surface px-3 py-2.5">
                            </label>
                            <button type="button" x-show="items.length > 1" @click="remove(index)" class="self-end rounded-lg px-3 py-2 text-sm font-semibold text-danger hover:bg-danger/10">Remove</button>
                        </div>
                    </template>
                </div>
                <button type="button" @click="add()" class="rounded-lg border border-warning/40 px-3 py-2 text-sm font-semibold">+ Add return line</button>
                <label class="block text-sm font-medium">Return note<textarea name="note" rows="2" class="mt-1 w-full rounded-xl border border-line bg-surface px-3 py-2.5"></textarea></label>
                <button class="btn">Submit return request</button>
            </form>
        @endif
    </div>

    @if(isset($stockReturns) && $stockReturns->isNotEmpty())
        <section class="rounded-2xl border border-line bg-surface p-5 shadow-card">
            <h2 class="text-lg font-semibold">Recent return requests</h2>
            <div class="mt-3 space-y-3">
                @foreach($stockReturns as $stockReturn)
                    <div class="flex flex-col gap-2 rounded-xl border border-line p-3 sm:flex-row sm:items-center sm:justify-between">
                        <div><p class="font-semibold">{{ $stockReturn->return_no }} · {{ ucfirst($stockReturn->status) }}</p><p class="text-xs text-muted">{{ $stockReturn->items->map(fn ($item) => ($item->unit?->product?->name ?? 'Product').' × '.$item->quantity)->join(', ') }}</p></div>
                        @if($stockReturn->rejection_reason)<p class="text-xs text-danger">{{ $stockReturn->rejection_reason }}</p>@endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    <section class="overflow-hidden rounded-2xl border border-line bg-surface p-5 shadow-card">
        <h2 class="text-lg font-semibold">Recent stock movements</h2>
        <div class="mt-3 overflow-x-auto">
            <table class="min-w-full text-left text-sm">
                <thead><tr class="border-b border-line text-muted"><th class="py-2">Date</th><th>Product</th><th>Movement</th><th>Quantity</th><th>Location</th><th>Reference / note</th></tr></thead>
                <tbody>
                    @forelse($stockMovements as $movement)
                        <tr class="border-b border-line">
                            <td class="py-2">{{ $movement->movement_date?->format('d/m/Y H:i') }}</td>
                            <td>{{ $movement->unit?->product?->name }}</td>
                            <td>{{ ucfirst(str_replace('_', ' ', $movement->type)) }}</td>
                            <td>{{ $movement->quantity }}</td>
                            <td>{{ $movement->location?->name ?? 'Representative stock' }}</td>
                            <td>{{ $movement->issue_reference ?? $movement->reference?->invoice_no ?? $movement->reference?->return_no ?? $movement->note ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="py-6 text-center text-muted">No stock movements recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
