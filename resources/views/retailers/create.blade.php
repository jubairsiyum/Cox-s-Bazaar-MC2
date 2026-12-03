@extends('layouts.app')

@section('title', 'New Retailer — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'New Retailer')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <nav class="mb-2 flex items-center gap-1.5 text-xs text-muted" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <a href="{{ route('retailers.index') }}" class="hover:text-brand-500 transition-colors">Retailer Directory</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">New Retailer</span>
            </nav>
            <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Register New Retailer</h1>
            <p class="mt-1 text-xs sm:text-sm text-muted">Creates a field retailer profile and its linked accounting customer in one transaction.</p>
        </div>

        <a href="{{ route('retailers.index') }}"
           class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors shrink-0">
            <x-svg.arrow-left class="size-4 text-muted" />
            <span>Back to Directory</span>
        </a>
    </div>

    @if($errors->any())
        <div class="rounded-2xl border border-danger/30 bg-danger/10 p-4 text-sm text-danger">
            <div class="flex items-start gap-3">
                <x-icon name="alert-triangle" class="size-5 shrink-0 mt-0.5" />
                <div>
                    <strong class="font-bold">Please correct the highlighted fields.</strong>
                    <ul class="mt-1 list-disc list-inside space-y-0.5 text-xs sm:text-sm">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('retailers.store') }}" class="space-y-6">
        @csrf
        <div class="grid gap-6 lg:grid-cols-2">
            {{-- Identity & Contact --}}
            <section class="space-y-4 rounded-3xl border border-line bg-surface p-6 shadow-card">
                <div class="flex items-center gap-3 border-b border-line pb-4">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-brand-500/10 text-brand-500 ring-1 ring-brand-500/20">
                        <x-icon name="store" class="size-5" />
                    </div>
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-wider text-brand-500">Identity &amp; contact</p>
                        <h2 class="text-base font-bold text-ink">Retailer details</h2>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Shop / retailer name <span class="text-danger">*</span>
                    </label>
                    <input name="name" value="{{ old('name') }}" required placeholder="e.g. Cox Mobile Corner"
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 @error('name') border-danger @enderror">
                    @error('name')<span class="mt-1 block text-xs font-medium text-danger">{{ $message }}</span>@enderror
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Mobile number <span class="text-danger">*</span>
                    </label>
                    <input name="mobile" type="tel" inputmode="tel" pattern="(?:0|\+?880)1[3-9][0-9]{8}" placeholder="017XXXXXXXX or +8801XXXXXXXXX" value="{{ old('mobile') }}" required
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 @error('mobile') border-danger @enderror">
                    <span class="mt-1 block text-[11px] text-muted">Use a valid Bangladesh mobile number.</span>
                    @error('mobile')<span class="mt-1 block text-xs font-medium text-danger">{{ $message }}</span>@enderror
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Email
                    </label>
                    <input name="email" type="email" value="{{ old('email') }}" placeholder="optional@example.com"
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 @error('email') border-danger @enderror">
                    @error('email')<span class="mt-1 block text-xs font-medium text-danger">{{ $message }}</span>@enderror
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Address
                    </label>
                    <textarea name="address" rows="3" placeholder="Market, road, or landmark"
                              class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">{{ old('address') }}</textarea>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">City</label>
                        <input name="city" value="{{ old('city') }}" placeholder="e.g. Cox's Bazar"
                               class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Postcode</label>
                        <input name="postcode" value="{{ old('postcode') }}" placeholder="e.g. 4700"
                               class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    </div>
                </div>
            </section>

            {{-- Field Operations --}}
            <section class="space-y-4 rounded-3xl border border-line bg-surface p-6 shadow-card">
                <div class="flex items-center gap-3 border-b border-line pb-4">
                    <div class="flex size-10 shrink-0 items-center justify-center rounded-2xl bg-success/10 text-success ring-1 ring-success/20">
                        <x-icon name="trips" class="size-5" />
                    </div>
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-wider text-brand-500">Field operations</p>
                        <h2 class="text-base font-bold text-ink">Retailer setup</h2>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Operational status</label>
                    <select name="status" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                        <option value="active" @selected(old('status', 'active') === 'active')>Active</option>
                        <option value="inactive" @selected(old('status') === 'inactive')>Inactive</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Verification status</label>
                    <select name="is_provisional" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                        <option value="1" @selected(old('is_provisional', '1') == '1')>Provisional — first sale requires full payment</option>
                        <option value="0" @selected(old('is_provisional') == '0')>Verified — eligible for normal credit policy</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Route note</label>
                    <textarea name="route_note" rows="4" placeholder="Suggested route, visit days, territory or delivery notes"
                              class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">{{ old('route_note') }}</textarea>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Accounting note</label>
                    <textarea name="note" rows="3" placeholder="Internal customer/account note"
                              class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink placeholder:text-muted shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">{{ old('note') }}</textarea>
                </div>

                <div class="rounded-2xl border border-brand-500/20 bg-soft/45 p-4 text-xs text-muted flex items-start gap-2.5">
                    <x-svg.info-circle class="size-4 text-brand-500 shrink-0 mt-0.5" />
                    <span>The retailer receives a dedicated code, while the linked customer remains the accounting source of truth for invoices, collections, and balances.</span>
                </div>
            </section>
        </div>

        <div class="flex justify-end gap-3">
            <a href="{{ route('retailers.index') }}" class="btn-scale rounded-2xl border border-line bg-surface px-5 py-2.5 text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors">Cancel</a>
            <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-6 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                <x-icon name="check" class="size-4" />
                <span>Create Retailer</span>
            </button>
        </div>
    </form>
</div>
@endsection
