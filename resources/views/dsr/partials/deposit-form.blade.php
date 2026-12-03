<div class="grid gap-6 lg:grid-cols-2">
    {{-- Deposit Form --}}
    <form method="POST" action="{{ route('dsrs.deposits.store', $dsr) }}" class="space-y-5 rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6">
        @csrf
        <div class="flex items-center gap-3 border-b border-line pb-4">
            <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                <x-icon name="wallet" class="size-5" />
            </div>
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">Submit office deposit</h2>
                <p class="text-xs text-muted">Approval transfers cash custody to the office account; it is not recorded as new income.</p>
            </div>
        </div>

        <div class="flex items-center justify-between rounded-2xl border border-brand-500/20 bg-soft/45 px-4 py-3">
            <span class="text-xs font-semibold uppercase tracking-wider text-muted">Cash currently held</span>
            <strong class="text-lg font-bold text-brand-500 tabular-nums">@bdt($cashHeld)</strong>
        </div>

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

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Amount (৳) <span class="text-danger">*</span>
                </label>
                <input name="amount" type="number" min="0.01" step="0.01" value="{{ old('amount') }}" placeholder="0.00" required
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Deposit date <span class="text-danger">*</span>
                </label>
                <input name="deposit_date" type="datetime-local" value="{{ old('deposit_date', now()->format('Y-m-d\TH:i')) }}" required
                       class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            </div>
        </div>

        <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Receipt / bank reference <span class="text-danger">*</span>
            </label>
            <input name="reference_no" value="{{ old('reference_no') }}" placeholder="Slip number or bank transfer reference" required
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
        </div>

        <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Note
            </label>
            <textarea name="note" rows="2" placeholder="Optional handover details"
                      class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">{{ old('note') }}</textarea>
        </div>

        <div class="flex justify-end pt-2">
            <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                <x-icon name="check" class="size-4" />
                <span>Submit deposit for approval</span>
            </button>
        </div>
    </form>

    {{-- Recent Deposits --}}
    <section class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6">
        <div class="flex items-center justify-between gap-2 border-b border-line pb-4">
            <div>
                <h2 class="text-base sm:text-lg font-bold text-ink">Recent deposits</h2>
                <p class="text-xs text-muted">Latest custody transfers submitted to office accounts.</p>
            </div>
            @can('dsr-settlements.manage')
                <a href="{{ route('dsrs.deposits.queue') }}" class="text-xs font-semibold text-brand-500 hover:text-brand-600">Approval queue &rarr;</a>
            @endcan
        </div>

        <div class="mt-4 divide-y divide-line text-sm">
            @forelse($recentDeposits as $deposit)
                <div class="flex items-center justify-between gap-3 py-3">
                    <div class="min-w-0">
                        <p class="truncate font-semibold text-ink tabular-nums">{{ $deposit->reference_no }}</p>
                        <p class="text-xs text-muted">
                            {{ $deposit->deposit_date?->format('d M Y H:i') }}
                            @if($deposit->account) · {{ $deposit->account->name }} @endif
                        </p>
                    </div>
                    <div class="text-right shrink-0 space-y-1">
                        <p class="font-bold text-ink tabular-nums">@bdt($deposit->amount)</p>
                        <x-status-badge :status="$deposit->status" />
                    </div>
                </div>
            @empty
                <div class="py-10 text-center">
                    <x-empty-state message="No deposits submitted yet." />
                </div>
            @endforelse
        </div>
    </section>
</div>
