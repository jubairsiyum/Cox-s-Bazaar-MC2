<form method="POST" action="{{ route('dsrs.customers.quick-create', $dsr) }}" class="rounded-3xl border border-line bg-surface p-5 shadow-card sm:p-6 space-y-5 max-w-3xl">
    @csrf
    <div class="flex items-center gap-3 border-b border-line pb-4">
        <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
            <x-icon name="store" class="size-5" />
        </div>
        <div>
            <h2 class="text-base sm:text-lg font-bold text-ink">New retailer encountered</h2>
            <p class="text-xs sm:text-sm text-muted">Creates a provisional retailer identity for today’s visit. The office must verify it before future credit sales.</p>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Shop / retailer name <span class="text-danger">*</span>
            </label>
            <input name="name" value="{{ old('name') }}" placeholder="e.g. Cox Telecom & Accessories" required
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
        </div>

        <div>
            <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                Mobile number <span class="text-danger">*</span>
            </label>
            <input name="mobile" type="tel" inputmode="tel" pattern="(?:0|\+?880)1[3-9][0-9]{8}" value="{{ old('mobile') }}" placeholder="017XXXXXXXX or +8801XXXXXXXXX" required
                   class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
            <span class="mt-1 block text-[11px] text-muted">Valid Bangladesh mobile number required for office verification.</span>
        </div>
    </div>

    <div>
        <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
            Address
        </label>
        <input name="address" value="{{ old('address') }}" placeholder="Market, road, or landmark"
               class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
    </div>

    <div>
        <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
            Notes from field visit
        </label>
        <textarea name="note" rows="3" placeholder="Shop owner name, route info, or verification details"
                  class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">{{ old('note') }}</textarea>
    </div>

    <div class="rounded-2xl border border-warning/30 bg-warning/10 p-4 text-xs text-ink flex items-start gap-2.5">
        <x-icon name="alert-triangle" class="size-4 text-warning shrink-0 mt-0.5" />
        <span>Provisional retailers must pay in full for their first transaction until verified from Customers or Retailer Directory.</span>
    </div>

    <div class="flex justify-end gap-2.5 border-t border-line pt-4">
        <a href="{{ route('dsrs.ledger', $dsr) }}" class="btn-scale rounded-2xl border border-line bg-surface px-4 py-2.5 text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors">Cancel</a>
        <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-5 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
            <x-icon name="plus" class="size-4" />
            <span>Create provisional retailer</span>
        </button>
    </div>
</form>
