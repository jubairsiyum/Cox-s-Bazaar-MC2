@extends('layouts.app')

@section('title', $entry['product_name'] . ' — Stock Movement Print')
@section('page_title', 'Hand Stock Movement Invoice')

@section('content')
@php
    $companyName = \App\Models\Setting::get('company_name', config('app.name', "Cox's Bazaar Mobile Center"));
    $companyAddress = \App\Models\Setting::get('company_address', "Cox's Bazaar, Chittagong, Bangladesh");
    $companyPhone = \App\Models\Setting::get('company_phone', '+880 1800-000000');
    $absQuantity = abs((int) ($entry['quantity'] ?? 0));
    $unitValue = (float) ($entry['unit_value'] ?? 0);
    $lineTotal = (float) ($entry['value'] ?? ($absQuantity * $unitValue));
@endphp

<style>
    .print-only { display: none; }
    @media print {
        @page { margin: 12mm 15mm 15mm 15mm; size: A4 portrait; }
        html, body, html.dark {
            --canvas: #ffffff !important;
            --shell: #ffffff !important;
            --surface: #ffffff !important;
            --soft: #f8fafc !important;
            --ink: #0f172a !important;
            --muted: #475569 !important;
            --line: #cbd5e1 !important;
            color-scheme: light !important;
            background: #ffffff !important;
            color: #0f172a !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        header, aside, nav, .no-print { display: none !important; }
        main { padding: 0 !important; margin: 0 !important; background: #ffffff !important; }
        .print-only { display: block !important; }
        .print-sheet-reset, .rounded-3xl, .rounded-2xl {
            box-shadow: none !important;
            background: #ffffff !important;
            color: #0f172a !important;
            border-color: #cbd5e1 !important;
        }
        table.data-table thead th {
            background-color: #1e293b !important;
            color: #ffffff !important;
            border: 1px solid #1e293b !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        table.data-table tbody td {
            border-color: #e2e8f0 !important;
            color: #0f172a !important;
        }
    }
</style>

<div class="mx-auto max-w-4xl space-y-6">
    {{-- Print-Only Light-Paper Letterhead --}}
    <div class="print-only" style="padding-bottom: 16px; border-bottom: 2px solid #1e3a8a; margin-bottom: 16px;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 16px;">
            <div style="display: flex; align-items: center; gap: 14px;">
                <img src="{{ asset('cmc2-logo.jpeg') }}" alt="{{ $companyName }}"
                     onerror="this.onerror=null;this.src='{{ asset('images/logo.svg') }}'"
                     style="width: 52px; height: 52px; border-radius: 10px; object-fit: contain; border: 1px solid #e2e8f0; padding: 2px; background: #fff;">
                <div>
                    <h1 style="font-size: 18px; font-weight: 800; color: #0f172a; margin: 0;">{{ $companyName }}</h1>
                    <div style="font-size: 10px; font-weight: 700; color: #2563eb; text-transform: uppercase; letter-spacing: 0.05em; margin-top: 2px;">Distribution &amp; Brand Shop Management</div>
                    <div style="font-size: 10.5px; color: #475569; margin-top: 3px;">{{ $companyAddress }} · {{ $companyPhone }}</div>
                </div>
            </div>
            <div style="text-align: right; border-left: 1px solid #e2e8f0; padding-left: 18px; font-size: 10.5px; color: #475569;">
                <div style="font-size: 15px; font-weight: 800; color: #1e3a8a; text-transform: uppercase; letter-spacing: 0.03em;">Hand Stock Product Slip</div>
                <div style="margin-top: 2px;">Ref No: <strong style="color: #0f172a;">{{ $entry['reference'] ?: '—' }}</strong></div>
                <div style="margin-top: 2px;">Date: <strong style="color: #0f172a;">{{ $entry['date']?->format('d/m/Y h:i A') ?? '—' }}</strong></div>
                <div style="margin-top: 2px;">Status: <strong style="color: #0f172a;">{{ $entry['status_label'] }}</strong></div>
            </div>
        </div>
    </div>

    {{-- Top Header Bar (Screen Only) --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between no-print">
        <div>
            <nav class="mb-2 flex items-center gap-1.5 text-xs text-muted" aria-label="Breadcrumb">
                <a href="{{ route('dsrs.stock', $dsr) }}" class="hover:text-brand-500 transition-colors">Hand Stock</a>
                <span class="text-muted/60">/</span>
                <span class="font-medium text-ink">Print Product Slip</span>
            </nav>
            <div class="flex items-center gap-3 flex-wrap">
                <h1 class="text-2xl font-bold tracking-tight text-ink">Product Movement Invoice</h1>
                @if(!empty($entry['reference']))
                    <span class="inline-flex items-center rounded-full bg-brand-500/10 px-3 py-1 text-xs font-bold text-brand-500 ring-1 ring-brand-500/20 tabular-nums">
                        {{ $entry['reference'] }}
                    </span>
                @endif
                <x-status-badge :status="$entry['status_value']" :label="$entry['status_label']" />
            </div>
            <p class="mt-1 text-xs text-muted">
                {{ $entry['date']?->format('d M Y, h:i A') ?? '—' }} · {{ $entry['movement_label'] }}
            </p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            <button type="button" onclick="window.print()"
                    class="btn-scale inline-flex items-center gap-1.5 rounded-2xl bg-brand-500 px-4 py-2.5 text-xs sm:text-sm font-semibold text-on-brand shadow-sm hover:bg-brand-600 transition-colors cursor-pointer">
                <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/>
                </svg>
                <span>Print</span>
            </button>
            <a href="{{ route('dsrs.stock', $dsr) }}"
               class="btn-scale inline-flex items-center gap-1.5 rounded-2xl border border-line bg-surface px-4 py-2.5 text-xs sm:text-sm font-semibold text-muted hover:text-ink hover:bg-soft transition-colors shadow-2xs">
                <x-svg.arrow-left class="size-4" />
                <span>Back</span>
            </a>
        </div>
    </div>

    {{-- Route & Reference Summary --}}
    <div class="rounded-3xl border border-line bg-surface p-6 shadow-card print-sheet-reset space-y-5">
        <div class="grid gap-4 sm:grid-cols-2">
            <div class="rounded-2xl border border-line bg-soft/60 p-4">
                <span class="block text-[10px] font-bold uppercase tracking-wider text-muted">From</span>
                <p class="mt-1 text-sm font-bold text-ink">{{ $entry['from_location'] }}</p>
            </div>
            <div class="rounded-2xl border border-brand-500/25 bg-brand-500/5 p-4">
                <span class="block text-[10px] font-bold uppercase tracking-wider text-brand-500">To</span>
                <p class="mt-1 text-sm font-bold text-ink">{{ $entry['to_location'] }}</p>
            </div>
        </div>

        <dl class="grid grid-cols-2 sm:grid-cols-4 gap-4 border-y border-line py-4 text-xs">
            <div>
                <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Movement</dt>
                <dd class="mt-1 font-bold text-ink">{{ $entry['movement_label'] }}</dd>
            </div>
            <div>
                <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Reference</dt>
                <dd class="mt-1 font-bold text-ink tabular-nums">{{ $entry['reference'] ?: '—' }}</dd>
            </div>
            <div>
                <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Date &amp; Time</dt>
                <dd class="mt-1 font-semibold text-ink tabular-nums">{{ $entry['date']?->format('d/m/Y H:i') ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-[11px] font-semibold uppercase tracking-wider text-muted">Status</dt>
                <dd class="mt-1 font-bold text-ink">{{ $entry['status_label'] }}</dd>
            </div>
        </dl>

        {{-- Single Product Table --}}
        <div class="overflow-x-auto">
            <table class="data-table min-w-full text-left text-sm">
                <thead class="border-b border-line bg-soft/60 text-[11px] font-bold uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-4 py-3">#</th>
                        <th class="px-4 py-3">Product</th>
                        <th class="px-4 py-3 text-right">Quantity</th>
                        <th class="px-4 py-3 text-right">Unit Value</th>
                        <th class="px-4 py-3 text-right">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    <tr>
                        <td class="px-4 py-4 align-top text-xs text-muted tabular-nums">1</td>
                        <td class="px-4 py-4 align-top">
                            <p class="font-bold text-ink">{{ $entry['product_name'] }}</p>
                            @if(!empty($entry['imeis']))
                                <div class="mt-2 space-y-1">
                                    <span class="block text-[11px] font-bold uppercase tracking-wider text-muted">IMEI / Serial Numbers</span>
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach($entry['imeis'] as $imei)
                                            <span class="inline-flex items-center rounded-lg border border-line bg-soft px-2.5 py-1 text-xs font-semibold text-ink tabular-nums">
                                                @if(!empty($imei['imei_1']))
                                                    IMEI 1: {{ $imei['imei_1'] }}
                                                @endif
                                                @if(!empty($imei['imei_1']) && !empty($imei['imei_2']))
                                                    &nbsp;|&nbsp;
                                                @endif
                                                @if(!empty($imei['imei_2']))
                                                    IMEI 2: {{ $imei['imei_2'] }}
                                                @endif
                                            </span>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </td>
                        <td class="px-4 py-4 align-top text-right font-bold text-ink tabular-nums whitespace-nowrap">
                            {{ number_format($absQuantity) }} {{ $entry['unit_label'] ?? 'Pcs' }}
                        </td>
                        <td class="px-4 py-4 align-top text-right text-ink tabular-nums whitespace-nowrap">
                            {{ \App\Helpers\Money::format($unitValue) }}
                        </td>
                        <td class="px-4 py-4 align-top text-right font-bold text-ink tabular-nums whitespace-nowrap">
                            {{ \App\Helpers\Money::format($lineTotal) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        @if(!empty($entry['note']))
            <div class="rounded-2xl border border-line bg-soft/40 p-3.5 text-xs text-muted">
                <strong class="text-ink">Note:</strong> {{ $entry['note'] }}
            </div>
        @endif
    </div>
</div>

<script>
window.addEventListener('DOMContentLoaded', function () {
    setTimeout(function () {
        window.print();
    }, 250);
});
</script>
@endsection
