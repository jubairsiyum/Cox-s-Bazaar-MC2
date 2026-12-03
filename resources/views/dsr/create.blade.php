@extends('layouts.app')

@section('title', 'Create DSR Account — ' . config('app.name', "Cox's Bazaar Mobile Center"))
@section('page_title', 'Create DSR Account')

@section('content')
<div class="mx-auto max-w-3xl space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <nav class="mb-2 flex items-center gap-1.5 text-xs text-muted" aria-label="Breadcrumb">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-1 hover:text-brand-500 transition-colors">
                    <x-icon name="dashboard" class="size-3.5" />
                    <span>Home</span>
                </a>
                <span class="text-muted/60">/</span>
                <a href="{{ route('dsrs.index') }}" class="hover:text-brand-500 transition-colors">Field Operations</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Create DSR Account</span>
            </nav>
            <h1 class="text-2xl sm:text-3xl font-bold tracking-tight text-ink">Create DSR Account</h1>
            <p class="mt-1 text-xs sm:text-sm text-muted">Link an existing user as a field representative and assign route retailers.</p>
        </div>
        <a href="{{ route('dsrs.index') }}"
           class="btn-scale inline-flex items-center gap-2 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-ink shadow-2xs hover:bg-soft transition-colors">
            <x-svg.arrow-left class="size-4 text-muted" />
            <span>Back to Dashboard</span>
        </a>
    </div>

    @if ($errors->any())
        <div class="rounded-2xl border border-danger/30 bg-danger/10 p-4 text-sm text-danger">
            <strong class="font-bold">Please correct the highlighted fields:</strong>
            <ul class="mt-1 list-disc list-inside space-y-0.5 text-xs">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('dsrs.store') }}" class="rounded-3xl border border-line bg-surface p-6 shadow-card space-y-5">
        @csrf
        <div class="grid gap-5 sm:grid-cols-2">
            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Representative <span class="text-danger">*</span>
                </label>
                <select name="user_id" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    @foreach($users as $user)
                        <option value="{{ $user->id }}">{{ $user->name }} ({{ $user->email }})</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold uppercase tracking-wider text-ink mb-1.5">
                    Settlement Frequency <span class="text-danger">*</span>
                </label>
                <select name="settlement_frequency" required class="w-full rounded-xl border border-line bg-surface px-3.5 py-2.5 text-sm text-ink shadow-2xs focus:border-brand-500 focus:outline-hidden focus:ring-3 focus:ring-brand-500/20">
                    <option value="weekly">Weekly</option>
                    <option value="daily">Daily</option>
                </select>
            </div>
        </div>

        <fieldset class="space-y-3">
            <legend class="text-xs font-semibold uppercase tracking-wider text-ink">Assigned Retailers</legend>
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach($customers as $customer)
                    <label class="flex items-center gap-3 rounded-2xl border border-line bg-surface p-3 text-sm cursor-pointer shadow-2xs hover:border-brand-500/40 transition-colors">
                        <input type="checkbox" name="customer_ids[]" value="{{ $customer->id }}" class="size-4 rounded border-line text-brand-500 focus:ring-brand-500/30">
                        <span class="min-w-0 truncate font-medium text-ink">{{ $customer->name }} <span class="text-xs text-muted">({{ $customer->customer_id }})</span></span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="flex justify-end gap-3 border-t border-line pt-4">
            <a href="{{ route('dsrs.index') }}" class="rounded-2xl border border-line bg-surface px-5 py-2.5 text-sm font-semibold text-ink hover:bg-soft transition-colors">Cancel</a>
            <button type="submit" class="btn-scale rounded-2xl bg-brand-500 px-6 py-2.5 text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">Create DSR</button>
        </div>
    </form>
</div>
@endsection
