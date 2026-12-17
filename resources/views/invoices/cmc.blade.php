@extends('invoices._base')

@php
    $fmt = fn ($value) => \App\Helpers\Money::format($value, false);
    $settings = $shop['settings'] ?? [];
    // Always prioritize the Main Warehouse logo (public/cmc2-logo.jpeg)
    $logoUri = ! empty($brand_logos['cmc']) ? $brand_logos['cmc'] : ($shop['logo_uri'] ?? null);
    $waltonLogo = $brand_logos['walton'] ?? null;
    $due = (float) ($totals['due'] ?? 0);
    $previousDue = (float) ($totals['previous_due'] ?? 0);
    $totalDue = (float) ($totals['total_due'] ?? ($due + $previousDue));
    $paid = (float) ($totals['paid'] ?? 0);
    $isPaid = (bool) ($is_paid ?? false);
    $status = match (true) {
        ($invoice_status ?? null) === 'voided' || ($payment_status ?? null) === 'cancelled' => 'CANCELLED',
        ($invoice_status ?? null) === 'draft' => 'DRAFT',
        $isPaid => 'PAID',
        $paid > 0 => 'PARTIAL',
        default => 'DUE',
    };
@endphp

@section('title', 'Sales Invoice '.$invoice_no)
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

    .partner-row {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-top: 3px;
    }

    .partner-row img {
        height: 16px;
        width: auto;
        object-fit: contain;
    }

    .partner-row .tagline {
        font-size: 11px;
        font-weight: 700;
        color: var(--muted);
        text-transform: uppercase;
        letter-spacing: .5px;
    }

    .brand .contact {
        margin-top: 4px;
        font-size: 12px;
        color: var(--muted);
        line-height: 1.4;
    }

    .doc-box {
        text-align: right;
        min-width: 220px;
    }

    .doc-title {
        font-size: 23px;
        font-weight: 700;
        letter-spacing: 1.4px;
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
    .status.PARTIAL { border-color: #b45309; color: #b45309; }
    .status.DUE { border-color: #b91c1c; color: #b91c1c; }
    .status.DRAFT { border-color: #475569; color: #475569; }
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
        position: relative;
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

    /* Eco-print: crisp outlined white header with dark text (zero solid dark ink fill) */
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
        background: #ffffff !important;
        border-color: var(--line) !important;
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
                @if (! empty($settings['partner']) || ! empty($settings['tagline']))
                    <div class="partner-row">
                        @if (! empty($settings['partner']) && ! empty($waltonLogo))
                            <img src="{{ $waltonLogo }}" alt="Walton">
                        @endif
                        @if (! empty($settings['tagline']))
                            <span class="tagline">{{ $settings['tagline'] }}</span>
                        @endif
                    </div>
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
            <div class="doc-title">Sales Invoice</div>
            <div class="doc-bn bn">বিক্রয় চালান · Main Warehouse</div>
            <div class="doc-no">{{ $invoice_no }}</div>
            <span class="status {{ $status }}">{{ $status }}</span>
        </div>
    </div>

    <div class="info-grid">
        <div class="info-card">
            <div class="micro">Bill To · <span class="bn">ক্রেতার তথ্য</span></div>
            <div class="cust-name bn">{{ $customer['name'] }}</div>
            @if (! empty($customer['mobile']))<div class="cust-sub">Mobile: {{ $customer['mobile'] }}</div>@endif
            @if (! empty($customer['address']))<div class="cust-sub bn">{{ $customer['address'] }}</div>@endif
            @if (! empty($settings['sr_mobiles']))
                <div class="cust-sub" style="margin-top: 4px;"><strong>SR Hotline:</strong> {{ $settings['sr_mobiles'] }}</div>
            @endif
        </div>

        <div class="info-card details">
            <div class="micro">Invoice Details · <span class="bn">চালানের বিবরণ</span></div>
            <table class="kv">
                <tr><td>Invoice No.</td><td>{{ $invoice_no }}</td></tr>
                <tr><td>Date</td><td>{{ $date->format('d M Y, h:i A') }}</td></tr>
                @if (! empty($expected_date))
                    <tr><td>Expected:</td><td>{{ $expected_date->format('d/m/Y') }}</td></tr>
                @endif
                @if (! empty($order_reference))
                    <tr><td>Reference</td><td>{{ str_replace('Generated from Sales Order ', '', $order_reference) }}</td></tr>
                @endif
                <tr><td>Payment Status</td><td>{{ ucfirst(strtolower($status)) }}</td></tr>
            </table>
        </div>
    </div>

    <div class="items-wrap">
        <table class="items">
            <thead>
                <tr>
                    <th class="c" style="width: 38px;">Sl</th>
                    <th>Description, Specifications &amp; IMEI</th>
                    <th class="c" style="width: 56px;">Qty</th>
                    <th class="r" style="width: 106px;">Rate (৳)</th>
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
                            <span class="imei">IMEI: {{ implode(', ', $line['imeis']) }}</span>
                        @elseif (! empty($line['imei']))
                            <span class="imei">IMEI: {{ $line['imei'] }}</span>
                        @endif
                    </td>
                    <td class="qty">{{ $line['qty'] }}</td>
                    <td class="r">{{ $fmt($line['rate']) }}</td>
                    <td class="r amt">{{ $fmt($line['amount']) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" style="text-align:center;color:#64748b;padding:18px">No line items</td></tr>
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

            @if (! empty($order_reference))
                <div class="extra"><strong>Source Order:</strong> {{ $order_reference }}</div>
            @endif

            @if (! empty($shop['bank_info']))
                <div class="extra"><span class="micro" style="display:block;margin-bottom:2px">Bank Details</span>{{ str_replace(' | ', "\n", $shop['bank_info']) }}</div>
            @endif

            @if (! empty($note))
                <div class="extra bn"><span class="micro" style="display:block;margin-bottom:2px">Invoice Notes</span>{{ $note }}</div>
            @endif

            @if ($isPaid)
                <div class="paid-seal-slot">
                    @include('invoices.partials._paid-seal')
                </div>
            @endif
        </div>

        <table class="totals">
            <tr><td>Sub Total</td><td>৳ {{ $fmt($totals['subtotal']) }}</td></tr>
            @if (($totals['discount'] ?? 0) > 0)
                <tr><td>Discount</td><td>- ৳ {{ $fmt($totals['discount']) }}</td></tr>
            @endif
            @if (($totals['tax'] ?? 0) > 0)
                <tr><td>VAT ({{ rtrim(rtrim(number_format($totals['tax_rate'], 2), '0'), '.') }}%)</td><td>৳ {{ $fmt($totals['tax']) }}</td></tr>
            @endif
            <tr class="grand"><td>Net Payable</td><td>৳ {{ $fmt($totals['total']) }}</td></tr>
            <tr><td>Paid Amount</td><td>৳ {{ $fmt($totals['paid']) }}</td></tr>
            @if ($previousDue > 0)
                <tr><td>Current Invoice Due</td><td>৳ {{ $fmt($due) }}</td></tr>
                <tr><td>Previous Due</td><td style="color:#b91c1c;">৳ {{ $fmt($previousDue) }}</td></tr>
                <tr class="due" style="border-top: 1.5px solid var(--accent);"><td>Total Outstanding</td><td style="color:#b91c1c;">৳ {{ $fmt($totalDue) }}</td></tr>
            @else
                <tr class="due"><td>{{ $due > 0 ? 'Balance Due' : 'Balance' }}</td><td>৳ {{ $fmt($due) }}</td></tr>
            @endif
        </table>
    </div>

    <div class="footer-block">
        @include('invoices.partials._policy-block')
        <div class="signatures">
            <div class="sig-col"><strong>Customer's Signature</strong><span class="bn">ক্রেতার স্বাক্ষর</span></div>
            <div class="sig-col"><strong>Checked By</strong><span class="bn">যাচাইকারী</span></div>
            <div class="sig-col"><strong>For {{ $shop['display_name'] }}</strong><span class="bn">বিক্রেতার স্বাক্ষর ও সিল</span></div>
        </div>
        <div class="footer-strip">
            <span>{{ $shop['footer_note'] ?: 'Thank you for your business.' }}</span>
            <span>{{ $shop['display_name'] }} @if(! empty($shop['phone'])) · {{ $shop['phone'] }} @endif</span>
        </div>
    </div>
</div>
@endsection
