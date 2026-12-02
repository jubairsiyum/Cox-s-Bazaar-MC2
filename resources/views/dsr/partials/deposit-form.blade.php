<div class="grid gap-5 lg:grid-cols-2">
    <form method="POST" action="{{ route('dsrs.deposits.store', $dsr) }}" class="space-y-4 rounded-2xl border border-line bg-surface p-5 shadow-card">
        @csrf
        <h2 class="text-lg font-semibold">Submit office deposit</h2>
        <p class="text-sm text-muted">Cash currently held: <strong>@bdt($cashHeld)</strong>. Approval transfers custody to the office account; the deposit is not income.</p>
        <label class="block text-sm font-medium">Office cash/bank account
            <select name="account_id" required class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5">
                @foreach($accounts as $account)<option value="{{ $account->id }}">{{ $account->name }}</option>@endforeach
            </select>
        </label>
        <label class="block text-sm font-medium">Amount<input name="amount" type="number" min="0.01" step="0.01" required class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5"></label>
        <label class="block text-sm font-medium">Deposit date<input name="deposit_date" type="datetime-local" value="{{ now()->format('Y-m-d\TH:i') }}" required class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5"></label>
        <label class="block text-sm font-medium">Receipt / bank reference<input name="reference_no" required class="mt-1 w-full rounded-xl border border-line bg-canvas px-3 py-2.5"></label>
        <button class="btn btn-primary">Submit deposit for approval</button>
    </form>

    <section class="rounded-2xl border border-line bg-surface p-5 shadow-card">
        <h2 class="text-lg font-semibold">Recent deposits</h2>
        <div class="mt-3 space-y-2 text-sm">
            @forelse($recentDeposits as $deposit)
                <div class="flex justify-between border-b border-line py-2">
                    <span>{{ $deposit->reference_no }}<br><small class="text-muted">{{ $deposit->deposit_date?->format('d/m/Y') }}</small></span>
                    <span class="text-right">@bdt($deposit->amount)<br><small>{{ ucfirst($deposit->status) }}</small></span>
                </div>
            @empty
                <p class="text-muted">No deposits submitted.</p>
            @endforelse
        </div>
    </section>
</div>
