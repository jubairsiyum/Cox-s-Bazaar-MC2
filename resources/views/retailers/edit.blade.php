@extends('layouts.app')

@section('title', 'Edit ' . $retailer->retailer_code . ' — Retailer')
@section('page_title', 'Edit Retailer')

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
                <a href="{{ route('retailers.show', $retailer) }}" class="hover:text-brand-500 transition-colors">{{ $retailer->retailer_code }}</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Edit</span>
            </nav>

            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Edit {{ $retailer->retailer_code }}</h1>
                <x-status-badge :status="$retailer->status" />
            </div>
            <p class="mt-1 text-xs sm:text-sm text-muted">Update field operations and the linked accounting customer together.</p>
        </div>

        <a href="{{ route('retailers.show', $retailer) }}"
           class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors shrink-0">
            <x-svg.arrow-left class="size-4 text-muted" />
            <span>Back to retailer</span>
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

    <form method="POST" action="{{ route('retailers.update', $retailer) }}" class="space-y-6">
        @csrf
        @method('PATCH')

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
                    <input name="name" value="{{ old('name', $retailer->customer?->name) }}" required
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 @error('name') border-danger @enderror">
                    @error('name')<span class="mt-1 block text-xs font-medium text-danger">{{ $message }}</span>@enderror
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                        Mobile <span class="text-danger">*</span>
                    </label>
                    <input name="mobile" type="tel" inputmode="tel" pattern="(?:0|\+?880)1[3-9][0-9]{8}" value="{{ old('mobile', $retailer->customer?->mobile) }}" required
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 @error('mobile') border-danger @enderror">
                    @error('mobile')<span class="mt-1 block text-xs font-medium text-danger">{{ $message }}</span>@enderror
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Email</label>
                    <input name="email" type="email" value="{{ old('email', $retailer->customer?->email) }}"
                           class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20 @error('email') border-danger @enderror">
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Address</label>
                    <textarea name="address" rows="3"
                              class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">{{ old('address', $retailer->customer?->address) }}</textarea>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">City</label>
                        <input name="city" value="{{ old('city', $retailer->customer?->city) }}"
                               class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Postcode</label>
                        <input name="postcode" value="{{ old('postcode', $retailer->customer?->postcode) }}"
                               class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs tabular-nums focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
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
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Status</label>
                    <select name="status" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                        <option value="active" @selected(old('status', $retailer->status) === 'active')>Active</option>
                        <option value="inactive" @selected(old('status', $retailer->status) === 'inactive')>Inactive</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Verification</label>
                    <select name="is_provisional" class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                        <option value="1" @selected(old('is_provisional', $retailer->customer?->is_provisional ? '1' : '0') == '1')>Provisional — first sale requires full payment</option>
                        <option value="0" @selected(old('is_provisional', $retailer->customer?->is_provisional ? '1' : '0') == '0')>Verified — eligible for normal credit policy</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Route note</label>
                    <textarea name="route_note" rows="4"
                              class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">{{ old('route_note', $retailer->route_note) }}</textarea>
                </div>

                <div>
                    <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">Accounting note</label>
                    <textarea name="note" rows="3"
                              class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">{{ old('note', $retailer->customer?->note) }}</textarea>
                </div>
            </section>
        </div>

        <div class="flex justify-end gap-3">
            <a href="{{ route('retailers.show', $retailer) }}" class="btn-scale rounded-2xl border border-line bg-surface px-5 py-2.5 text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors">Cancel</a>
            <button type="submit" class="btn-scale inline-flex items-center gap-2 rounded-2xl bg-brand-500 px-6 py-2.5 text-sm font-bold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                <x-icon name="check" class="size-4" />
                <span>Save changes</span>
            </button>
        </div>
    </form>
</div>
@endsection
