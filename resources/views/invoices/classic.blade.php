@extends('invoices._base')

@php
    // Standard Bangladeshi business A4 Sales Invoice / Cash Memo, themed from the shop snapshot.
    $hex = fn ($value, $fallback) => preg_match('/^#[0-9a-f]{3,8}$/i', (string) $value) === 1 ? $value : $fallback;
    $primary = $hex($shop['primary_color'] ?? null, '#1e3a8a');
    $secondary = $hex($shop['secondary_color'] ?? null, '#b45309');
    $fmt = fn ($value) => \App\Helpers\Money::format($value, false);
    $settings = $shop['settings'] ?? [];
    $due = (float) ($totals['due'] ?? 0);
    $paid = (float) ($totals['paid'] ?? 0);
    $status = $due <= 0 ? 'PAID' : ($paid > 0 ? 'PARTIAL' : 'DUE');
    $minRows = max(8, count($lines));
@endphp

@section('title', 'Sales Invoice '.$invoice_no)
@section('page', 'A4')
@section('margin', '10mm 12mm')

@push('styles')
<style>
    :root {
        --p: {{ $primary }};
        --s: {{ $secondary }};
        --tint: color-mix(in srgb, var(--p) 6%, #ffffff);
        --tint-strong: color-mix(in srgb, var(--p) 12%, #ffffff);
        --border: #cbd5e1;
        --border-dark: #475569;
        --ink: #0f172a;
        --muted: #475569;
    }

    .page {
        display: flex;
        flex-direction: column;
        min-height: 277mm;
        color: var(--ink);
        font-size: 11px;
        line-height: 1.4;
    }

    /* Outer double-accent letterhead frame */
    .top-rule {
        height: 4px;
        background: var(--p);
        border-bottom: 2px solid var(--s);
        margin-bottom: 6px;
    }

    .bismillah {
        text-align: center;
        font-size: 10px;
        font-weight: 600;
        color: var(--muted);
        letter-spacing: .3px;
        margin-bottom: 6px;
    }

    /* Business Header */
    .hdr {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        padding-bottom: 10px;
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
        border: 1px solid var(--border);
        border-radius: 6px;
        padding: 3px;
        background: #fff;
        flex: none;
    }
    .brand h1 {
        font-size: 21px;
        font-weight: 800;
        line-height: 1.1;
        color: var(--p);
        letter-spacing: -.2px;
        text-transform: uppercase;
    }
    .brand .tagline {
        display: inline-block;
        margin-top: 3px;
        padding: 1px 8px;
        background: var(--tint-strong);
        color: var(--p);
        border-left: 2.5px solid var(--s);
        font-size: 9.5px;
        font-weight: 700;
        letter-spacing: .4px;
        text-transform: uppercase;
    }
    .brand .contact {
        margin-top: 5px;
        font-size: 10px;
        color: var(--muted);
        line-height: 1.45;
    }
    .brand .contact strong { color: var(--ink); }

    .doc-box {
        text-align: right;
        min-width: 190px;
    }
    .doc-pill {
        display: inline-block;
        background: var(--p);
        color: #ffffff;
        padding: 5px 14px;
        font-size: 13px;
        font-weight: 800;
        letter-spacing: 1px;
        text-transform: uppercase;
        border-radius: 3px;
    }
    .doc-bn {
        font-size: 9.5px;
        color: var(--muted);
        margin-top: 2px;
    }
    .doc-meta {
        margin-top: 6px;
        font-size: 10.5px;
        line-height: 1.5;
    }
    .doc-meta .inv-no {
        font-family: 'Courier New', Courier, monospace;
        font-size: 12.5px;
        font-weight: 800;
        color: var(--ink);
    }
    .status-badge {
        display: inline-block;
        margin-top: 4px;
        padding: 2px 10px;
        border-radius: 2px;
        font-size: 9.5px;
        font-weight: 800;
        letter-spacing: .8px;
        border: 1px solid currentColor;
    }
    .status-badge.PAID { color: #065f46; background: #ecfdf5; border-color: #10b981; }
    .status-badge.PARTIAL { color: #92400e; background: #fffbeb; border-color: #f59e0b; }
    .status-badge.DUE { color: #991b1b; background: #fef2f2; border-color: #ef4444; }

    /* Party & Invoice Info Grid */
    .info-grid {
        display: flex;
        gap: 12px;
        margin: 12px 0;
    }
    .info-card {
        flex: 1;
        border: 1px solid var(--border);
        border-radius: 3px;
        overflow: hidden;
    }
    .info-card-hd {
        background: var(--tint);
        border-bottom: 1px solid var(--border);
        padding: 4px 10px;
        font-size: 9.5px;
        font-weight: 800;
        letter-spacing: .7px;
        text-transform: uppercase;
        color: var(--p);
        display: flex;
        justify-content: space-between;
    }
    .info-card-bd {
        padding: 7px 10px;
        font-size: 10.5px;
    }
    .cust-name {
        font-size: 12.5px;
        font-weight: 700;
        color: var(--ink);
        margin-bottom: 2px;
    }
    .kv { width: 100%; border-collapse: collapse; }
    .kv td { padding: 1.5px 0; vertical-align: top; }
    .kv td:first-child { color: var(--muted); width: 42%; }
    .kv td:last-child { font-weight: 600; color: var(--ink); }

    /* Full-Grid Item Table (standard BD cash memo / invoice format) */
    table.items {
        width: 100%;
        border-collapse: collapse;
        border: 1.5px solid var(--p);
        margin-bottom: 10px;
    }
    table.items thead { display: table-header-group; }
    table.items th {
        background: var(--p);
        color: #ffffff;
        padding: 7px 8px;
        font-size: 10px;
        font-weight: 700;
        letter-spacing: .5px;
        text-transform: uppercase;
        text-align: left;
        border-right: 1px solid rgba(255, 255, 255, .25);
    }
    table.items th:last-child { border-right: 0; }
    table.items td {
        padding: 6.5px 8px;
        border-right: 1px solid var(--border);
        border-bottom: 1px solid #e2e8f0;
        vertical-align: top;
        font-size: 10.8px;
    }
    table.items td:last-child { border-right: 0; }
    table.items tr { page-break-inside: avoid; break-inside: avoid; }
    table.items tbody tr.alt td { background: var(--tint); }
    table.items tbody tr.filler td {
        height: 22px;
        border-bottom: 1px dotted #e2e8f0;
    }
    table.items .sl { width: 36px; text-align: center; color: var(--muted); font-weight: 600; }
    table.items .qty { width: 58px; text-align: center; font-weight: 600; }
    table.items .rate { width: 105px; text-align: right; white-space: nowrap; }
    table.items .amt { width: 118px; text-align: right; white-space: nowrap; font-weight: 700; }
    table.items .r { text-align: right; }
    table.items .c { text-align: center; }
    table.items .imei-tag {
        display: block;
        margin-top: 2px;
        font-family: 'Courier New', Courier, monospace;
        font-size: 9.2px;
        color: var(--muted);
    }

    /* Totals + Words + Terms */
    .bottom-grid {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 14px;
        break-inside: avoid;
        page-break-inside: avoid;
    }
    .left-col {
        flex: 1;
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    .words-box {
        border: 1px solid var(--border);
        border-left: 3.5px solid var(--p);
        background: var(--tint);
        padding: 7px 10px;
        border-radius: 2px;
    }
    .words-box .lbl {
        font-size: 9px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .6px;
        color: var(--muted);
    }
    .words-box .val {
        font-size: 11px;
        font-weight: 700;
        color: var(--ink);
        margin-top: 2px;
    }
    .notes-box {
        border: 1px solid var(--border);
        border-radius: 2px;
        padding: 6px 10px;
        font-size: 9.8px;
        color: var(--muted);
    }
    .notes-box h4 {
        font-size: 9.2px;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: .6px;
        color: var(--p);
        margin-bottom: 3px;
    }
    .notes-box .body { white-space: pre-line; line-height: 1.45; }

    .totals-box {
        width: 248px;
        flex: none;
        border: 1.5px solid var(--p);
        border-radius: 3px;
        overflow: hidden;
    }
    .totals-box table {
        width: 100%;
        border-collapse: collapse;
    }
    .totals-box td {
        padding: 5px 10px;
        font-size: 10.8px;
        border-bottom: 1px solid #e2e8f0;
    }
    .totals-box td:first-child { color: var(--muted); }
    .totals-box td:last-child { text-align: right; font-weight: 700; color: var(--ink); white-space: nowrap; }
    .totals-box tr.grand td {
        background: var(--p);
        color: #ffffff;
        font-size: 12.5px;
        font-weight: 800;
        padding: 7px 10px;
        border-bottom: 0;
    }
    .totals-box tr.due-row td {
        background: {{ $due > 0 ? '#fef2f2' : '#ecfdf5' }};
        color: {{ $due > 0 ? '#991b1b' : '#065f46' }};
        font-weight: 800;
        border-bottom: 0;
    }

    /* Signatures pinned cleanly to bottom of page */
    .footer-block {
        margin-top: auto;
        padding-top: 22px;
        break-inside: avoid;
        page-break-inside: avoid;
    }
    .signatures {
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
        gap: 24px;
        margin-top: 28px;
    }
    .sig-col {
        width: 185px;
        text-align: center;
    }
    .sig-line {
        border-top: 1px solid var(--border-dark);
        padding-top: 5px;
        font-size: 10.5px;
        font-weight: 700;
        color: var(--ink);
    }
    .sig-bn {
        font-size: 9.5px;
        color: var(--muted);
    }

    .footer-strip {
        margin-top: 14px;
        padding-top: 6px;
        border-top: 2px solid var(--s);
        display: flex;
        justify-content: space-between;
        align-items: center;
        font-size: 9.5px;
        color: var(--muted);
    }
    .footer-strip strong { color: var(--p); }
</style>
@endpush

@section('body')
<div class="page">
    <div class="top-rule"></div>
    <div class="bismillah bn">বিসমিল্লাহির রাহমানির রাহিম &nbsp;|&nbsp; Bismillahir Rahmanir Rahim</div>

    {{-- Letterhead --}}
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
                        @if (! empty($shop['phone']))<strong>Mobile:</strong> {{ $shop['phone'] }}@endif
                        @if (! empty($shop['email'])) &nbsp;|&nbsp; <strong>Email:</strong> {{ $shop['email'] }}@endif
                    </div>
                    @if (! empty($shop['vat_no']))
                        <div><strong>VAT / BIN Reg. No.:</strong> {{ $shop['vat_no'] }}</div>
                    @endif
                </div>
            </div>
        </div>

        <div class="doc-box">
            <div class="doc-pill">Sales Invoice</div>
            <div class="doc-bn bn">বিক্রয় চালান / ক্যাশ মেমো</div>
            <div class="doc-meta">
                <div>Invoice No: <span class="inv-no">{{ $invoice_no }}</span></div>
                <div>Date: <strong>{{ $date->format('d/m/Y, h:i A') }}</strong></div>
                <span class="status-badge {{ $status }}">{{ $status }}</span>
            </div>
        </div>
    </div>

    {{-- Customer & Invoice Details --}}
    <div class="info-grid">
        <div class="info-card">
            <div class="info-card-hd">
                <span>Bill To (Customer)</span>
                <span class="bn">ক্রেতার তথ্য</span>
            </div>
            <div class="info-card-bd">
                <div class="cust-name bn">{{ $customer['name'] }}</div>
                @if (! empty($customer['mobile']))
                    <div><strong>Mobile:</strong> {{ $customer['mobile'] }}</div>
                @endif
                @if (! empty($customer['address']))
                    <div class="bn"><strong>Address:</strong> {{ $customer['address'] }}</div>
                @endif
            </div>
        </div>

        <div class="info-card">
            <div class="info-card-hd">
                <span>Invoice Details</span>
                <span class="bn">চালানের বিবরণ</span>
            </div>
            <div class="info-card-bd">
                <table class="kv">
                    <tr><td>Invoice No.</td><td>{{ $invoice_no }}</td></tr>
                    <tr><td>Date</td><td>{{ $date->format('d M Y, h:i A') }}</td></tr>
                    @if (! empty($expected_date))
                        <tr><td>Expected:</td><td>{{ $expected_date->format('d/m/Y') }}</td></tr>
                    @endif
                    <tr><td>Payment Status</td><td>{{ ucfirst(strtolower($status)) }}</td></tr>
                </table>
            </div>
        </div>
    </div>

    {{-- Itemized Table --}}
    <table class="items">
        <thead>
            <tr>
                <th class="c" style="width:36px">Sl.</th>
                <th>Description of Goods / Model &amp; IMEI</th>
                <th class="c" style="width:58px">Qty</th>
                <th class="r" style="width:105px">Rate (Tk)</th>
                <th class="r" style="width:118px">Amount (Tk)</th>
            </tr>
        </thead>
        <tbody>
        @forelse ($lines as $idx => $line)
            <tr class="{{ $idx % 2 === 1 ? 'alt' : '' }}">
                <td class="sl">{{ str_pad((string) $line['sl'], 2, '0', STR_PAD_LEFT) }}</td>
                <td class="bn">
                    {{ $line['description'] }}
                    @if (! empty($line['imei']))
                        <span class="imei-tag">IMEI: {{ $line['imei'] }}</span>
                    @endif
                </td>
                <td class="qty">{{ $line['qty'] }}</td>
                <td class="rate">{{ $fmt($line['rate']) }}</td>
                <td class="amt">{{ $fmt($line['amount']) }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="c" style="color:#64748b;padding:16px">No line items</td></tr>
        @endforelse
        @for ($f = count($lines); $f < $minRows; $f++)
            <tr class="filler">
                <td class="sl"></td><td></td><td class="qty"></td><td class="rate"></td><td class="amt"></td>
            </tr>
        @endfor
        </tbody>
    </table>

    {{-- Words, Notes/Bank & Financial Summary --}}
    <div class="bottom-grid">
        <div class="left-col">
            <div class="words-box">
                <div class="lbl">In Words (<span class="bn">কথায়</span>)</div>
                <div class="val">{{ $in_words }}</div>
            </div>

            @if (! empty($shop['bank_info']))
                <div class="notes-box">
                    <h4>Bank / Payment Information</h4>
                    <div class="body">{{ str_replace(' | ', "\n", $shop['bank_info']) }}</div>
                </div>
            @endif

            @if (! empty($note) || ! empty($shop['terms']))
                <div class="notes-box">
                    <h4>Terms &amp; Warranty Conditions</h4>
                    <div class="body bn">@if (! empty($note)){{ $note }}{{ "\n" }}@endif{{ $shop['terms'] }}</div>
                </div>
            @endif
        </div>

        <div class="totals-box">
            <table>
                <tr><td>Sub Total</td><td>৳ {{ $fmt($totals['subtotal']) }}</td></tr>
                @if (($totals['discount'] ?? 0) > 0)
                    <tr><td>Less: Discount</td><td>- ৳ {{ $fmt($totals['discount']) }}</td></tr>
                @endif
                @if (($totals['tax'] ?? 0) > 0)
                    <tr><td>Add: VAT ({{ rtrim(rtrim(number_format($totals['tax_rate'], 2), '0'), '.') }}%)</td><td>৳ {{ $fmt($totals['tax']) }}</td></tr>
                @endif
                <tr class="grand"><td>Net Payable</td><td>৳ {{ $fmt($totals['total']) }}</td></tr>
                <tr><td>Paid Amount</td><td>৳ {{ $fmt($totals['paid']) }}</td></tr>
                <tr class="due-row"><td>{{ $due > 0 ? 'Balance Due' : 'Balance' }}</td><td>৳ {{ $fmt($totals['due']) }}</td></tr>
            </table>
        </div>
    </div>

    {{-- Signatures & Footer --}}
    <div class="footer-block">
        <div class="signatures">
            <div class="sig-col">
                <div class="sig-line">Customer's Signature</div>
                <div class="sig-bn bn">ক্রেতার স্বাক্ষর</div>
            </div>
            <div class="sig-col">
                <div class="sig-line">Checked By</div>
                <div class="sig-bn bn">যাচাইকারী</div>
            </div>
            <div class="sig-col">
                <div class="sig-line">For {{ $shop['display_name'] }}</div>
                <div class="sig-bn bn">বিক্রেতার স্বাক্ষর ও সিল</div>
            </div>
        </div>

        <div class="footer-strip">
            <span><strong>{{ $shop['footer_note'] ?: 'Thank you for your business.' }}</strong></span>
            <span>{{ $shop['display_name'] }} · {{ $shop['phone'] }}</span>
        </div>
    </div>
</div>
@endsection
