@extends('invoices._base')

@php
    $hex = fn ($value, $fallback) => preg_match('/^#[0-9a-f]{3,8}$/i', (string) $value) === 1 ? $value : $fallback;
    $primary = $hex($from['primary_color'] ?? null, '#1e3a8a');
    $secondary = $hex($from['secondary_color'] ?? null, '#64748b');
    $fromSettings = $from['settings'] ?? [];
@endphp

@section('title', 'Delivery Challan '.$challan_no)
@section('page', 'A4')
@section('margin', '12mm 14mm')

@push('styles')
<style>
    :root { --p: {{ $primary }}; --s: {{ $secondary }}; --tint: color-mix(in srgb, var(--p) 7%, #fff); --line: #dfe3ea; --muted: #5b6472; }

    .page { color: #1b2230; font-size: 11.5px; line-height: 1.4; }
    .bar { height: 7px; background: linear-gradient(90deg, var(--p) 0 72%, var(--s) 72% 100%); margin-bottom: 14px; }
    .hd { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; padding-bottom: 14px; border-bottom: 1.5px solid var(--p); }
    .brand { display: flex; align-items: center; gap: 12px; }
    .brand img { width: 56px; height: 56px; object-fit: contain; }
    .brand h1 { font-size: 21px; line-height: 1.1; color: var(--p); }
    .brand .ct { margin-top: 4px; color: var(--muted); font-size: 10.5px; }
    .doc { text-align: right; }
    .doc .t { font-size: 22px; font-weight: 800; letter-spacing: 1.5px; color: var(--p); line-height: 1.05; text-transform: uppercase; }
    .doc .n { margin-top: 6px; font-size: 12.5px; font-weight: 700; }
    .doc .d { color: var(--muted); font-size: 10.5px; }

    .parties { display: flex; gap: 16px; margin: 16px 0 14px; }
    .box { flex: 1; border: 1px solid var(--line); border-radius: 4px; overflow: hidden; }
    .box h3 { background: var(--tint); color: var(--p); font-size: 10.5px; letter-spacing: .8px; text-transform: uppercase; padding: 5px 10px; border-bottom: 1px solid var(--line); }
    .box .c { padding: 8px 10px; }
    .box .nm { font-size: 13px; font-weight: 700; }

    table.items { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
    table.items thead { display: table-header-group; }
    table.items th { background: var(--p); color: #fff; padding: 7px 8px; font-size: 10.5px; letter-spacing: .5px; text-transform: uppercase; text-align: left; }
    table.items td { padding: 7px 8px; border-bottom: 1px solid var(--line); vertical-align: top; }
    table.items tr { page-break-inside: avoid; break-inside: avoid; }
    table.items tbody tr:nth-child(even) td { background: var(--tint); }
    table.items .r { text-align: right; white-space: nowrap; }
    table.items .sl { width: 34px; color: var(--muted); }
    table.items .imei { font-family: 'Courier New', Courier, monospace; font-size: 10px; color: #333; }
    table.items tfoot td { border-top: 1.5px solid var(--p); border-bottom: 0; font-weight: 800; color: var(--p); background: #fff; }

    .note { border-left: 3px solid var(--s); background: var(--tint); padding: 8px 12px; border-radius: 0 4px 4px 0; margin-top: 8px; break-inside: avoid; page-break-inside: avoid; }
    .note b { display: block; font-size: 9.5px; letter-spacing: .8px; text-transform: uppercase; color: var(--muted); margin-bottom: 2px; }

    .sign { display: flex; justify-content: space-between; gap: 20px; margin-top: 56px; break-inside: avoid; page-break-inside: avoid; }
    .sign div { flex: 1; border-top: 1px solid #333; padding-top: 5px; text-align: center; font-size: 10.5px; color: var(--muted); }
    .sign div small { display: block; color: #111; font-size: 10.5px; font-weight: 600; min-height: 14px; }

    .ft { margin-top: 20px; padding-top: 8px; border-top: 3px solid var(--s); text-align: center; font-size: 10.5px; color: var(--muted); }
</style>
@endpush

@section('body')
<div class="page">
    <div class="bar"></div>

    <div class="hd">
        <div class="brand">
            @if (! empty($from['logo_uri']))<img src="{{ $from['logo_uri'] }}" alt="">@endif
            <div>
                <h1>{{ $from['display_name'] }}</h1>
                <div class="ct">
                    {{ $from['address'] }}<br>
                    @if (! empty($from['phone']))Phone: {{ $from['phone'] }}@endif
                    @if (! empty($from['email']))&nbsp;·&nbsp; {{ $from['email'] }}@endif
                </div>
            </div>
        </div>
        <div class="doc">
            <div class="t">Delivery<br>Challan</div>
            <div class="n">{{ $challan_no }}</div>
            <div class="d">{{ $date->format('d M Y, h:i A') }}</div>
        </div>
    </div>

    <div class="parties">
        <div class="box">
            <h3>Dispatched From</h3>
            <div class="c">
                <div class="nm bn">{{ $from['name'] }}</div>
                @if (! empty($from['address']))<div class="bn">{{ $from['address'] }}</div>@endif
                @if (! empty($from['phone']))<div>{{ $from['phone'] }}</div>@endif
            </div>
        </div>
        <div class="box">
            <h3>Deliver To</h3>
            <div class="c">
                <div class="nm bn">{{ $to['name'] }}</div>
                @if (! empty($to['address']))<div class="bn">{{ $to['address'] }}</div>@endif
                @if (! empty($to['phone']))<div>{{ $to['phone'] }}</div>@endif
            </div>
        </div>
    </div>

    <table class="items">
        <thead>
            <tr><th class="sl">#</th><th>Product</th><th>IMEI / Serial</th><th class="r">Qty</th></tr>
        </thead>
        <tbody>
        @forelse ($lines as $line)
            <tr>
                <td class="sl">{{ $line['sl'] }}</td>
                <td class="bn">{{ $line['description'] }}</td>
                <td class="imei">@forelse ($line['imeis'] as $imei){{ $imei }}@if (! $loop->last)<br>@endif @empty — @endforelse</td>
                <td class="r">{{ $line['qty'] }}</td>
            </tr>
        @empty
            <tr><td colspan="4" style="text-align:center;color:#888">No items</td></tr>
        @endforelse
        </tbody>
        <tfoot>
            <tr><td colspan="3" class="r">Total Quantity</td><td class="r">{{ $total_qty }}</td></tr>
        </tfoot>
    </table>

    @if (! empty($note))
        <div class="note bn"><b>Remarks</b>{{ $note }}</div>
    @endif

    <div class="sign">
        <div><small>{{ $prepared_by }}</small>Prepared By</div>
        <div><small></small>Delivered By</div>
        <div><small></small>Received By ({{ $to['name'] }})</div>
    </div>

    <div class="ft">
        This is a stock transfer document, not a tax invoice. Please verify quantities and IMEIs on receipt.
    </div>
</div>
@endsection
