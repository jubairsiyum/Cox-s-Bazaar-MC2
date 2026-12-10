<div class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6 space-y-6">
    {{-- Deposit Form --}}
    <form method="POST" action="{{ route('dsrs.deposits.store', $dsr) }}" class="space-y-5">
        @csrf
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
            <div class="flex items-center gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                    <x-icon name="wallet" class="size-5" />
                </div>
                <div>
                    <h2 class="text-base sm:text-lg font-bold text-ink">Submit office deposit</h2>
                    <p class="text-xs text-muted">Transfers held field cash custody to an office account upon approval.</p>
                </div>
            </div>
        </div>

        <div class="grid gap-2 sm:grid-cols-3">
            <div class="inline-flex items-center justify-between gap-2 rounded-xl bg-brand-500/10 px-3.5 py-2 text-xs font-semibold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                <span>Cash held</span>
                <strong>@bdt($cashHeld ?? 0)</strong>
            </div>
            <div class="inline-flex items-center justify-between gap-2 rounded-xl bg-warning/10 px-3.5 py-2 text-xs font-semibold text-warning ring-1 ring-warning/20 tabular-nums">
                <span>Outstanding due</span>
                <strong>@bdt($dueBalance ?? 0)</strong>
            </div>
            <div class="inline-flex items-center justify-between gap-2 rounded-xl bg-success/10 px-3.5 py-2 text-xs font-semibold text-success ring-1 ring-success/20 tabular-nums">
                <span>Available to deposit</span>
                <strong>@bdt($availableCash ?? 0)</strong>
            </div>
        </div>

        <p class="text-xs text-muted">
            You cannot deposit more than your available cash. Any undeposited cash becomes your due balance automatically.
        </p>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Office cash / bank account <span class="text-danger">*</span>
                </label>
                <select name="account_id" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    @foreach($accounts as $account)
                        <option value="{{ $account->id }}" @selected((string) old('account_id') === (string) $account->id)>{{ $account->name }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Amount (৳) <span class="text-danger">*</span>
                </label>
                <input name="amount" type="number" min="0.01" step="0.01" max="{{ $availableCash ?? '' }}" value="{{ old('amount') }}" placeholder="0.00" required
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                @error('amount')
                    <p class="mt-1 text-xs text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Deposit date <span class="text-danger">*</span>
                </label>
                <input name="deposit_date" type="datetime-local" value="{{ old('deposit_date', now()->format('Y-m-d\TH:i')) }}" required
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Receipt / bank reference <span class="text-danger">*</span>
                </label>
                <input name="reference_no" value="{{ old('reference_no') }}" placeholder="Slip number or transfer ref" required
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>

            <div class="sm:col-span-2">
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Note
                </label>
                <input name="note" value="{{ old('note') }}" placeholder="Optional handover details"
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                <x-icon name="check" class="size-4" />
                <span>Submit deposit for approval</span>
            </button>
        </div>
    </form>

    {{-- Recent Deposits --}}
    <div class="border-t border-line pt-5">
        <div class="flex items-center justify-between gap-2 pb-3">
            <h3 class="text-sm font-bold text-ink">Recent deposits</h3>
            @can('dsr-settlements.manage')
                <a href="{{ route('dsrs.deposits.queue') }}" class="text-xs font-semibold text-brand-500 hover:text-brand-600">Approval queue &rarr;</a>
            @endcan
        </div>

        <div class="divide-y divide-line text-sm">
            @forelse($recentDeposits as $deposit)
                <div class="flex items-center justify-between gap-3 py-2.5">
                    <div class="min-w-0">
                        <p class="truncate font-semibold text-ink tabular-nums">{{ $deposit->reference_no }}</p>
                        <p class="text-xs text-muted">
                            {{ $deposit->deposit_date?->format('d M Y H:i') }}
                            @if($deposit->account) · {{ $deposit->account->name }} @endif
                        </p>
                    </div>
                    <div class="text-right shrink-0 flex items-center gap-3">
                        <span class="font-bold text-ink tabular-nums">@bdt($deposit->amount)</span>
                        <x-status-badge :status="$deposit->status" />
                    </div>
                </div>
            @empty
                <p class="py-4 text-center text-xs text-muted">No deposits submitted yet.</p>
            @endforelse
        </div>
    </div>

    @if(($recentDueMovements ?? collect())->isNotEmpty())
        {{-- Recent due movements --}}
        <div class="border-t border-line pt-5">
            <div class="flex items-center justify-between gap-2 pb-3">
                <h3 class="text-sm font-bold text-ink">Recent due movements</h3>
                <span class="text-xs text-muted tabular-nums">Balance: @bdt($dueBalance ?? 0)</span>
            </div>

            <div class="divide-y divide-line text-sm">
                @foreach($recentDueMovements as $movement)
                    <div class="flex items-center justify-between gap-3 py-2.5">
                        <div class="min-w-0">
                            <p class="truncate font-semibold text-ink">
                                {{ $movement->type === 'carry_forward' ? 'Cash carried forward to due' : ($movement->type === 'deposit_settlement' ? 'Due settled by deposit' : ucfirst(str_replace('_', ' ', $movement->type))) }}
                            </p>
                            <p class="text-xs text-muted">
                                {{ $movement->movement_date?->format('d M Y') }}
                                @if($movement->creator) · {{ $movement->creator->name }} @endif
                                @if($movement->note) · {{ $movement->note }} @endif
                            </p>
                        </div>
                        <span class="shrink-0 font-bold tabular-nums {{ (float) $movement->amount < 0 ? 'text-success' : 'text-warning' }}">
                            @bdt($movement->amount)
                        </span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
