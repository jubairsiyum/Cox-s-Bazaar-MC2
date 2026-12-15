@extends('invoices._base')

@php
    $fmt = fn ($value) => \App\Helpers\Money::format($value, false);
    $settings = $shop['settings'] ?? [];
    // Always prioritize the Main Warehouse logo (public/cmc2-logo.jpeg)
    $logoUri = ! empty($brand_logos['cmc']) ? $brand_logos['cmc'] : ($shop['logo_uri'] ?? null);
    $isPaid = (bool) ($is_paid ?? false);
    $status = strtoupper((string) ($doc_status ?? 'RECEIVED'));
    $due = (float) ($totals['due'] ?? 0);
    $paid = (float) ($totals['paid'] ?? 0);
    $hasBilling = (bool) ($has_billing ?? false);
@endphp

@section('title', 'Purchase Invoice '.$invoice_no)
@section('page', 'A4')
@section('margin', '8mm 10mm')

@push('styles')
<style>
    :root {
        --ink: #0f172a;
        --accent: #1e293b;
        --muted: #475569;
        --line: #cbd5e1;
        --line-soft: #e2e8f0;
    }

    .page {
        position: relative;
        display: flex;
        flex-direction: column;
        min-height: 272mm;
        background: #ffffff;
        color: var(--ink);
        font-size: 13px;
        line-height: 1.38;
    }

    .bismillah {
        text-align: center;
        font-size: 11px;
        color: var(--muted);
        letter-spacing: .3px;
        padding-bottom: 4px;
        border-bottom: 1px solid var(--line-soft);
        margin-bottom: 8px;
    }

    .hdr {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 18px;
        padding-bottom: 10px;
        border-bottom: 2px solid var(--accent);
    }

    .brand {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        flex: 1;
    }

    .brand-logo {
        width: 62px;
        height: 62px;
        object-fit: contain;
        flex: none;
        border: 1px solid var(--line-soft);
        border-radius: 6px;
        padding: 2px;
        background: #ffffff;
    }

    .brand h1 {
        font-size: 22px;
        font-weight: 700;
        line-height: 1.12;
        color: var(--ink);
        letter-spacing: -.2px;
    }

    .brand .tagline {
        font-size: 11px;
        font-weight: 700;
        color: var(--muted);
        text-transform: uppercase;
        letter-spacing: .5px;
        margin-top: 3px;
    }

    .brand .contact {
        margin-top: 4px;
        font-size: 12px;
        color: var(--muted);
        line-height: 1.4;
    }

    .doc-box {
        text-align: right;
        min-width: 225px;
    }

    .doc-title {
        font-size: 22px;
        font-weight: 700;
        letter-spacing: 1.2px;
        text-transform: uppercase;
        color: var(--ink);
        line-height: 1;
    }

    .doc-bn {
        font-size: 11.5px;
        color: var(--muted);
        margin-top: 3px;
    }

    .doc-no {
        margin-top: 6px;
        font-family: 'Courier New', Courier, monospace;
        font-size: 15px;
        font-weight: 700;
        color: var(--ink);
    }

    .status {
        display: inline-block;
        margin-top: 5px;
        padding: 2.5px 11px;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 1px;
        border: 1.5px solid var(--accent);
        border-radius: 3px;
        background: #ffffff;
        color: var(--ink);
    }

    .status.PAID { border-color: #15803d; color: #15803d; }
    .status.RECEIVED { border-color: #1e293b; color: #1e293b; }
    .status.PARTIAL { border-color: #b45309; color: #b45309; }
    .status.DUE, .status.UNBILLED { border-color: #b91c1c; color: #b91c1c; }
    .status.CANCELLED { border-color: #64748b; color: #64748b; }

    .info-grid {
        display: flex;
        justify-content: space-between;
        gap: 14px;
        margin-top: 10px;
    }

    .info-card {
        flex: 1;
        border: 1px solid var(--line);
        border-radius: 4px;
        background: #ffffff;
        padding: 8px 12px;
    }

    .info-card.details {
        max-width: 295px;
    }

    .micro {
        font-size: 10px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .85px;
        color: var(--muted);
        margin-bottom: 4px;
    }

    .cust-name {
        font-size: 15.5px;
        font-weight: 700;
        color: var(--ink);
    }

    .cust-sub {
        font-size: 12px;
        color: #334155;
        margin-top: 2px;
    }

    .kv {
        width: 100%;
        border-collapse: collapse;
    }

    .kv td {
        padding: 1.5px 0;
        font-size: 12px;
    }

    .kv td:first-child {
        color: var(--muted);
    }

    .kv td:last-child {
        text-align: right;
        font-weight: 600;
        color: var(--ink);
    }

    .items-wrap {
        min-height: 16mm;
        margin-top: 10px;
    }

    table.items {
        width: 100%;
        border-collapse: collapse;
        border: 1px solid var(--accent);
    }

    table.items thead {
        display: table-header-group;
    }

    table.items tr {
        break-inside: avoid;
        page-break-inside: avoid;
    }

    /* Eco-print: crisp outlined white header with dark text */
    table.items thead th {
        padding: 7.5px 9px;
        font-size: 11px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .6px;
        color: var(--ink);
        background: #ffffff;
        border-bottom: 1.5px solid var(--accent);
        border-right: 1px solid var(--line);
        text-align: left;
    }

    table.items thead th:last-child,
    table.items tbody td:last-child {
        border-right: 0;
    }

    table.items thead th.r { text-align: right; }
    table.items thead th.c { text-align: center; }

    table.items tbody td {
        padding: 7.5px 9px;
        font-size: 13px;
        color: var(--ink);
        background: #ffffff;
        border-bottom: 1px solid var(--line-soft);
        border-right: 1px solid var(--line-soft);
        vertical-align: top;
    }

    table.items tbody tr:last-child td {
        border-bottom: 0;
    }

    table.items tbody td.sl {
        width: 38px;
        text-align: center;
        color: var(--muted);
        font-weight: 600;
    }

    table.items tbody td.qty {
        width: 56px;
        text-align: center;
        font-weight: 700;
    }

    table.items tbody td.r {
        width: 106px;
        text-align: right;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }

    table.items tbody td.amt {
        width: 118px;
        font-weight: 700;
    }

    .item-title {
        font-weight: 700;
        font-size: 13.5px;
        color: var(--ink);
    }

    .item-specs {
        display: block;
        margin-top: 2px;
        font-size: 11.5px;
        color: var(--muted);
    }

    .imei {
        display: block;
        margin-top: 2.5px;
        font-family: 'Courier New', Courier, monospace;
        font-size: 11.5px;
        font-weight: 700;
        color: var(--ink);
    }

    .summary {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 20px;
        margin-top: 10px;
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .summary-left {
        flex: 1;
    }

    .words {
        padding: 6px 10px;
        border: 1px solid var(--line);
        border-left: 3px solid var(--accent);
        background: #ffffff;
        border-radius: 3px;
    }

    .words-val {
        font-size: 12.5px;
        font-weight: 700;
        color: var(--ink);
    }

    .extra {
        margin-top: 7px;
        font-size: 11.5px;
        color: #334155;
        line-height: 1.45;
        white-space: pre-line;
    }

    .paid-seal-slot {
        margin-top: 10px;
        padding-left: 10px;
    }

    table.totals {
        width: 268px;
        flex: none;
        border-collapse: collapse;
        border: 1px solid var(--accent);
        background: #ffffff;
    }

    table.totals td {
        padding: 5.5px 10px;
        font-size: 12.5px;
        border-bottom: 1px solid var(--line-soft);
    }

    table.totals td:first-child {
        color: var(--muted);
    }

    table.totals td:last-child {
        text-align: right;
        font-weight: 600;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }

    table.totals tr.grand td {
        padding: 8px 10px;
        background: #ffffff;
        border-top: 1.5px solid var(--accent);
        border-bottom: 1.5px solid var(--accent);
        font-size: 15px;
        font-weight: 700;
        color: var(--ink);
    }

    table.totals tr.due td {
        padding: 6.5px 10px;
        font-weight: 700;
        border-bottom: 0;
        color: {{ $due > 0 ? '#b91c1c' : '#15803d' }};
    }

    .policy-panel {
        margin-top: 10px;
        border: 1px solid var(--line);
        border-radius: 4px;
        background: #ffffff !important;
        padding: 9px 12px;
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .footer-block {
        margin-top: 14px;
        padding-top: 6px;
        break-inside: avoid;
        page-break-inside: avoid;
    }

    .signatures {
        display: flex;
        justify-content: space-between;
        gap: 24px;
        margin-top: 26px;
    }

    .sig-col {
        flex: 1;
        border-top: 1px solid #64748b;
        padding-top: 6px;
        text-align: center;
        font-size: 12px;
        color: var(--muted);
    }

    .sig-col strong {
        display: block;
        color: var(--ink);
        font-size: 13px;
    }

    .footer-strip {
        margin-top: 12px;
        padding-top: 7px;
        border-top: 1px solid var(--line);
        display: flex;
        justify-content: space-between;
        gap: 12px;
        font-size: 11.5px;
        font-weight: 500;
        color: #334155;
    }
</style>
@endpush

@section('body')
<div class="page">
    <div class="bismillah bn">বিসমিল্লাহির রাহমানির রাহিম &nbsp;|&nbsp; Bismillahir Rahmanir Rahim</div>

    <div class="hdr">
        <div class="brand">
            @if (! empty($logoUri))
                <img class="brand-logo" src="{{ $logoUri }}" alt="{{ $shop['display_name'] }}">
            @endif
            <div>
                <h1>{{ $shop['display_name'] }}</h1>
                @if (! empty($settings['tagline']))
                    <div class="tagline">{{ $settings['tagline'] }}</div>
                @endif
                <div class="contact">
                    @if (! empty($shop['address']))<div>{{ $shop['address'] }}</div>@endif
                    <div>
                        @if (! empty($shop['phone']))Cell: {{ $shop['phone'] }}@endif
                        @if (! empty($shop['email'])) &nbsp;·&nbsp; {{ $shop['email'] }}@endif
                    </div>
                    @if (! empty($shop['vat_no']))<div>VAT / BIN: {{ $shop['vat_no'] }}</div>@endif
                </div>
            </div>
        </div>

        <div class="doc-box">
            <div class="doc-title">Purchase Invoice</div>
            <div class="doc-bn bn">ক্রয় চালান · Main Warehouse</div>
            <div class="doc-no">{{ $invoice_no }}</div>
            <span class="status {{ $status }}">{{ $status }}</span>
        </div>
    </div>

    <div class="info-grid">
        <div class="info-card">
            <div class="micro">Supplier / Vendor · <span class="bn">সরবরাহকারী</span></div>
            <div class="cust-name bn">{{ $supplier['name'] }}</div>
            @if (! empty($supplier['phone']))<div class="cust-sub">Mobile: {{ $supplier['phone'] }}</div>@endif
            @if (! empty($supplier['email']))<div class="cust-sub">{{ $supplier['email'] }}</div>@endif
            @if (! empty($supplier['address']))<div class="cust-sub bn">{{ $supplier['address'] }}</div>@endif
        </div>

        <div class="info-card details">
            <div class="micro">Purchase Details · <span class="bn">ক্রয়ের বিবরণ</span></div>
            <table class="kv">
                <tr><td>Reference No.</td><td>{{ $invoice_no }}</td></tr>
                <tr><td>Date</td><td>{{ $date->format('d M Y, h:i A') }}</td></tr>
                <tr><td>Receiving Branch</td><td>{{ $receiving_branch }}</td></tr>
                @if (! empty($recorded_by))
                    <tr><td>Recorded By</td><td>{{ $recorded_by }}</td></tr>
                @endif
            </table>
        </div>
    </div>

    <div class="items-wrap">
        <table class="items">
            <thead>
                <tr>
                    <th class="c" style="width: 38px;">Sl</th>
                    <th>Product Description, Specs &amp; IMEI</th>
                    <th class="c" style="width: 56px;">Qty</th>
                    <th class="r" style="width: 106px;">Unit Price (৳)</th>
                    <th class="r" style="width: 118px;">Amount (৳)</th>
                </tr>
            </thead>
            <tbody>
            @forelse ($lines as $line)
                <tr>
                    <td class="sl">{{ str_pad((string) $line['sl'], 2, '0', STR_PAD_LEFT) }}</td>
                    <td class="bn">
                        <div class="item-title">{{ $line['description'] }}</div>
                        @if (! empty($line['specs']))
                            <span class="item-specs">{{ implode(' · ', $line['specs']) }}</span>
                        @endif
                        @if (! empty($line['imeis']))
                            <span class="imei">IMEI 1: {{ implode(', ', $line['imeis']) }}</span>
                        @endif
                    </td>
                    <td class="qty">{{ $line['qty'] }}</td>
                    <td class="r">{{ $fmt($line['rate']) }}</td>
                    <td class="r amt">{{ $fmt($line['amount']) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" style="text-align:center;color:#64748b;padding:18px">No products received</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="summary">
        <div class="summary-left">
            <div class="words">
                <div class="micro">Amount In Words (<span class="bn">কথায়</span>)</div>
                <div class="words-val">{{ $in_words }}</div>
            </div>

            @if (! empty($supplier_invoice_nos))
                <div class="extra"><strong>Linked Supplier Invoices:</strong> {{ implode(', ', $supplier_invoice_nos) }}</div>
            @endif

            @if ($isPaid)
                <div class="paid-seal-slot">
                    @include('invoices.partials._paid-seal')
                </div>
            @endif
        </div>

        <table class="totals">
            <tr><td>Sub Total</td><td>৳ {{ $fmt($totals['subtotal']) }}</td></tr>
            @if (($totals['tax'] ?? 0) > 0)
                <tr><td>Tax / VAT ({{ rtrim(rtrim(number_format($totals['tax_rate'], 2), '0'), '.') }}%)</td><td>৳ {{ $fmt($totals['tax']) }}</td></tr>
            @endif
            <tr class="grand"><td>Grand Total</td><td>৳ {{ $fmt($totals['total']) }}</td></tr>
            @if ($hasBilling)
                <tr><td>Paid Amount</td><td>৳ {{ $fmt($totals['paid']) }}</td></tr>
                <tr class="due"><td>{{ $due > 0 ? 'Balance Due' : 'Settled' }}</td><td>৳ {{ $fmt($totals['due']) }}</td></tr>
            @endif
        </table>
    </div>

    <div class="footer-block">
        <div class="policy-panel">
            <div class="policy-grid">
                <div class="policy-col">
                    <div class="policy-heading">Receiving &amp; Inventory Terms</div>
                    <ul class="policy-list">
                        <li>All listed quantities and IMEI 1 records have been verified and added to {{ $receiving_branch }} inventory.</li>
                        <li>Any discrepancy or transit damage must be reported to the supplier within 24 hours of receipt.</li>
                    </ul>
                </div>
                <div class="policy-col">
                    <div class="policy-heading">Billing &amp; Settlement</div>
                    <ul class="policy-list">
                        <li>Supplier settlements are tracked under Finance &amp; Supplier Dues against this reference number.</li>
                        <li>Keep this Purchase Invoice for warranty claims, returns, and audit verification.</li>
                    </ul>
                </div>
            </div>
        </div>

        <div class="signatures">
            <div class="sig-col"><strong>Supplier / Delivery Representative</strong><span class="bn">সরবরাহকারীর স্বাক্ষর</span></div>
            <div class="sig-col"><strong>Received &amp; Verified By</strong><span class="bn">গ্রহণকারীর স্বাক্ষর</span></div>
            <div class="sig-col"><strong>For {{ $shop['display_name'] }}</strong><span class="bn">অনুমোদিত স্বাক্ষর ও সিল</span></div>
        </div>
        <div class="footer-strip">
            <span>{{ $shop['footer_note'] ?: 'Official Main Warehouse Purchase Receipt.' }}</span>
            <span>{{ $shop['display_name'] }} @if(! empty($shop['phone'])) · {{ $shop['phone'] }} @endif</span>
        </div>
    </div>
</div>
@endsection
