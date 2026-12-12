@extends('invoices._base')

@php
    $hex = fn ($value, $fallback) => preg_match('/^#[0-9a-f]{3,8}$/i', (string) $value) === 1 ? $value : $fallback;
    $primary = $hex($shop['primary_color'] ?? null, '#1e3a8a');
    $secondary = $hex($shop['secondary_color'] ?? null, '#6b7280');
    $fmt = fn ($value) => \App\Helpers\Money::format($value, false);
    $settings = $shop['settings'] ?? [];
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
        --p: {{ $primary }};
        --s: {{ $secondary }};
        --ink: #111827;
        --muted: #6b7280;
        --line: #e5e7eb;
    }

    .page {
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
        border-bottom: 1px solid var(--line);
        margin-bottom: 8px;
    }

    .hdr {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 18px;
        padding-bottom: 9px;
        border-bottom: 2px solid var(--p);
    }
    .brand {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        flex: 1;
    }
    .brand-logo {
        width: 56px;
        height: 56px;
        object-fit: contain;
        flex: none;
    }
    .brand h1 {
        font-size: 24px;
        font-weight: 700;
        line-height: 1.12;
        color: var(--ink);
        letter-spacing: -.2px;
    }
    .brand .tagline {
        font-size: 11.5px;
        font-weight: 600;
        color: var(--p);
        text-transform: uppercase;
        letter-spacing: .6px;
        margin-top: 2px;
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
        font-size: 23px;
        font-weight: 700;
        letter-spacing: 1.4px;
        text-transform: uppercase;
        color: var(--p);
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
        padding: 3px 11px;
        font-size: 11px;
        font-weight: 700;
        letter-spacing: 1px;
        border: 1.5px solid var(--line);
    }
    .status.PAID { border-color: #16a34a; color: #15803d; }
    .status.RECEIVED { border-color: #1d4ed8; color: #1e40af; }
    .status.PARTIAL { border-color: #d97706; color: #b45309; }
    .status.DUE, .status.UNBILLED { border-color: #dc2626; color: #b91c1c; }
    .status.CANCELLED { border-color: #6b7280; color: #4b5563; }

    .info-row {
        display: flex;
        justify-content: space-between;
        gap: 20px;
        padding: 8px 0 9px;
        border-bottom: 1px solid var(--line);
    }
    .info-col { flex: 1; }
    .info-col.right { max-width: 295px; }
    .micro {
        font-size: 10.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .9px;
        color: var(--muted);
        margin-bottom: 3px;
    }
    .cust-name { font-size: 16px; font-weight: 700; color: var(--ink); }
    .cust-sub { font-size: 12.5px; color: var(--muted); margin-top: 2px; }
    .kv { width: 100%; border-collapse: collapse; }
    .kv td { padding: 1.5px 0; font-size: 12.5px; }
    .kv td:first-child { color: var(--muted); }
    .kv td:last-child { text-align: right; font-weight: 600; color: var(--ink); }

    .items-wrap { min-height: 14mm; }
    table.items {
        width: 100%;
        border-collapse: collapse;
        margin-top: 8px;
    }
    table.items thead { display: table-header-group; }
    table.items th {
        padding: 7px 6px;
        font-size: 11.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .7px;
        color: var(--muted);
        text-align: left;
        border-bottom: 2px solid var(--p);
    }
    table.items td {
        padding: 7px 6px;
        border-bottom: 1px solid var(--line);
        vertical-align: top;
        font-size: 13.5px;
    }
    table.items tr { page-break-inside: avoid; break-inside: avoid; }
    table.items .sl { width: 34px; color: var(--muted); font-size: 12.5px; }
    table.items .qty { width: 54px; text-align: center; font-weight: 700; }
    table.items .r { text-align: right; white-space: nowrap; }
    table.items .amt { font-weight: 700; }
    table.items .item-title { font-weight: 700; color: var(--ink); line-height: 1.28; }
    table.items .item-specs {
        display: block;
        margin-top: 2px;
        font-size: 11.5px;
        color: var(--muted);
        line-height: 1.32;
    }
    table.items .imei {
        display: block;
        margin-top: 2px;
        font-family: 'Courier New', Courier, monospace;
        font-size: 12px;
        font-weight: 700;
        color: #111827;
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
    .summary-left { flex: 1; }
    .words {
        padding-bottom: 8px;
        border-bottom: 1px solid var(--line);
    }
    .words-val { font-size: 13px; font-weight: 600; color: var(--ink); }
    .paid-seal-slot {
        margin-top: 8px;
        padding-left: 6px;
    }

    .totals {
        width: 280px;
        flex: none;
        border-collapse: collapse;
    }
    .totals td { padding: 4px 0; font-size: 13px; }
    .totals td:first-child { color: var(--muted); }
    .totals td:last-child { text-align: right; font-weight: 600; color: var(--ink); white-space: nowrap; }
    .totals tr.grand td {
        padding: 7px 0;
        border-top: 2px solid var(--p);
        border-bottom: 2px solid var(--p);
        font-size: 16.5px;
        font-weight: 700;
        color: var(--ink);
    }
    .totals tr.due td {
        padding-top: 6px;
        font-weight: 700;
        color: {{ $due > 0 ? '#b91c1c' : '#15803d' }};
    }

    .footer-block {
        margin-top: 16px;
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
        border-top: 1px solid #9ca3af;
        padding-top: 6px;
        text-align: center;
        font-size: 12px;
        color: var(--muted);
    }
    .sig-col strong { display: block; color: var(--ink); font-size: 13.5px; }

    .footer-strip {
        margin-top: 12px;
        padding-top: 7px;
        border-top: 1px solid var(--line);
        display: flex;
        justify-content: space-between;
        font-size: 12px;
        font-weight: 500;
        color: #374151;
    }
</style>
@endpush

@section('body')
<div class="page">
    <div class="bismillah bn">বিসমিল্লাহির রাহমানির রাহিম &nbsp;|&nbsp; Bismillahir Rahmanir Rahim</div>

    <div class="hdr">
        <div class="brand">
            @if (! empty($shop['logo_uri']))
                <img class="brand-logo" src="{{ $shop['logo_uri'] }}" alt="{{ $shop['display_name'] }}">
            @endif
            <div>
                <h1>{{ $shop['display_name'] }}</h1>
                @if (! empty($settings['tagline']))
                    <div class="tagline">{{ $settings['tagline'] }}</div>
                @endif
                <div class="contact">
                    @if (! empty($shop['address']))<div>{{ $shop['address'] }}</div>@endif
                    <div>
                        @if (! empty($shop['phone']))Tel: {{ $shop['phone'] }}@endif
                        @if (! empty($shop['email'])) &nbsp;·&nbsp; {{ $shop['email'] }}@endif
                    </div>
                    @if (! empty($shop['vat_no']))<div>VAT / BIN: {{ $shop['vat_no'] }}</div>@endif
                </div>
            </div>
        </div>

        <div class="doc-box">
            <div class="doc-title">Purchase Invoice</div>
            <div class="doc-bn bn">ক্রয় চালান / পণ্য গ্রহণ রসিদ</div>
            <div class="doc-no">{{ $invoice_no }}</div>
            <span class="status {{ $status }}">{{ $status }}</span>
        </div>
    </div>

    <div class="info-row">
        <div class="info-col">
            <div class="micro">Supplier / Vendor · <span class="bn">সরবরাহকারী</span></div>
            <div class="cust-name bn">{{ $supplier['name'] }}</div>
            @if (! empty($supplier['phone']))<div class="cust-sub">{{ $supplier['phone'] }}</div>@endif
            @if (! empty($supplier['email']))<div class="cust-sub">{{ $supplier['email'] }}</div>@endif
            @if (! empty($supplier['address']))<div class="cust-sub bn">{{ $supplier['address'] }}</div>@endif
        </div>

        <div class="info-col right">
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
                    <th class="sl">#</th>
                    <th>Product Description &amp; IMEI</th>
                    <th class="qty">Qty</th>
                    <th class="r">Unit Cost (৳)</th>
                    <th class="r">Amount (৳)</th>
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
                <tr><td colspan="5" style="text-align:center;color:#9ca3af;padding:18px">No line items</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="summary">
        <div class="summary-left">
            <div class="words">
                <div class="micro">Amount in Words (<span class="bn">কথায়</span>)</div>
                <div class="words-val">{{ $in_words }}</div>
            </div>

            @if ($isPaid)
                <div class="paid-seal-slot">
                    @include('invoices.partials._paid-seal')
                </div>
            @endif
        </div>

        <table class="totals">
            <tr><td>Sub Total</td><td>৳ {{ $fmt($totals['subtotal']) }}</td></tr>
            @if (($totals['tax'] ?? 0) > 0)
                <tr><td>Purchase Tax ({{ rtrim(rtrim(number_format($totals['tax_rate'], 2), '0'), '.') }}%)</td><td>৳ {{ $fmt($totals['tax']) }}</td></tr>
            @endif
            <tr class="grand"><td>Grand Total</td><td>৳ {{ $fmt($totals['total']) }}</td></tr>
            @if ($hasBilling)
                <tr><td>Paid</td><td>৳ {{ $fmt($paid) }}</td></tr>
                <tr class="due"><td>{{ $due > 0 ? 'Balance Due' : 'Balance' }}</td><td>৳ {{ $fmt($due) }}</td></tr>
            @endif
        </table>
    </div>

    <div class="footer-block">
        <div class="policy-panel">
            <div class="policy-grid">
                <div class="policy-col">
                    <div class="policy-heading">Receiving Terms · <span class="bn">গ্রহণ শর্তাবলী</span></div>
                    <ol class="policy-list">
                        <li><strong>Quantity &amp; IMEI Verification:</strong> All received units and IMEI 1 serials have been counted and recorded into warehouse stock.</li>
                        <li><strong>Discrepancy Notice:</strong> Any shortage, seal-tampering, or transit damage must be reported to the supplier immediately upon receipt.</li>
                        <li><strong>Settlement:</strong> Supplier billing and payment settlement are tracked under the Supplier Due register against this receipt reference.</li>
                    </ol>
                </div>
                <div class="policy-col">
                    <div class="policy-heading">Warehouse Verification &amp; Audit</div>
                    <p class="policy-note">
                        <strong>Receiving Warehouse:</strong> {{ $receiving_branch }} ({{ $shop['display_name'] }}).
                    </p>
                    <p class="policy-note">
                        <strong>Document Reference:</strong> Computer-generated Purchase Invoice <strong>{{ $invoice_no }}</strong> in BDT (৳).
                    </p>
                    <div class="policy-declaration">
                        <strong>Receiving Acknowledgment:</strong> Goods received in good condition as listed above.
                        <span class="bn" style="display:block;margin-top:1.5px;color:#4b5563">উপরোক্ত পণ্যসমূহ সঠিক অবস্থায় বুঝে পাওয়া গেল।</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="signatures">
            <div class="sig-col"><strong>Supplier / Representative</strong><span class="bn">সরবরাহকারীর স্বাক্ষর</span></div>
            <div class="sig-col"><strong>Checked By</strong><span class="bn">যাচাইকারী</span></div>
            <div class="sig-col"><strong>For {{ $shop['display_name'] }}</strong><span class="bn">গ্রহণকারীর স্বাক্ষর ও সিল</span></div>
        </div>
        <div class="footer-strip">
            <span>{{ $shop['footer_note'] ?: 'Official Warehouse Purchase Invoice.' }}</span>
            <span>{{ $shop['display_name'] }} · {{ $shop['phone'] }}</span>
        </div>
    </div>
</div>
@endsection
