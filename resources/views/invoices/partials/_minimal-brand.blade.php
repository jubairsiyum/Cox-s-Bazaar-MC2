{{--
    Minimalist, print-ready A4 brand showroom invoice.
    Vars: $brand (['key', 'label', 'accent', 'accent2', 'logo_height', 'doc_title', 'show_imei_boxes']).
--}}
@php
    $fmt = fn ($value) => \App\Helpers\Money::format($value, false);
    $settings = $shop['settings'] ?? [];
    $due = (float) ($totals['due'] ?? 0);
    $paid = (float) ($totals['paid'] ?? 0);
    $status = $due <= 0 ? 'PAID' : ($paid > 0 ? 'PARTIAL' : 'DUE');
    $brandLogo = $brand_logos[$brand['key']] ?? $shop['logo_uri'] ?? null;
    $primaryImei = collect($lines)->pluck('imei')->filter()->first();
    $accent = $brand['accent'];
    $accent2 = $brand['accent2'] ?? $accent;
    $logoHeight = $brand['logo_height'] ?? 26;
@endphp

@section('title', ($brand['doc_title'] ?? 'Invoice').' '.$invoice_no)
@section('page', 'A4')
@section('margin', '14mm 15mm')

@push('styles')
<style>
    :root {
        --accent: {{ $accent }};
        --accent2: {{ $accent2 }};
        --ink: #111827;
        --muted: #6b7280;
        --line: #e5e7eb;
        --line-strong: #111827;
    }

    .page {
        display: flex;
        flex-direction: column;
        min-height: 269mm;
        background: #ffffff;
        color: var(--ink);
        font-size: 10.5px;
        line-height: 1.45;
    }

    .accent-bar {
        height: 3px;
        background: var(--accent);
        margin-bottom: 18px;
    }
    .accent-bar.split {
        background: linear-gradient(90deg, var(--accent) 0 78%, var(--accent2) 78% 100%);
    }

    /* Header */
    .hdr {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 24px;
        padding-bottom: 16px;
        border-bottom: 1px solid var(--line);
    }
    .brand-col { flex: 1; }
    .brand-logo {
        display: block;
        height: {{ $logoHeight }}px;
        width: auto;
        max-width: 170px;
        object-fit: contain;
        margin-bottom: 8px;
    }
    .shop-name {
        font-size: 15px;
        font-weight: 700;
        color: var(--ink);
        letter-spacing: -.1px;
    }
    .shop-tagline {
        font-size: 9.5px;
        color: var(--muted);
        text-transform: uppercase;
        letter-spacing: .8px;
        margin-top: 1px;
    }
    .shop-contact {
        margin-top: 6px;
        font-size: 9.8px;
        color: var(--muted);
        line-height: 1.5;
    }

    .doc-col {
        text-align: right;
        min-width: 185px;
    }
    .doc-title {
        font-size: 20px;
        font-weight: 700;
        letter-spacing: 2px;
        text-transform: uppercase;
        color: var(--ink);
        line-height: 1;
    }
    .doc-no {
        margin-top: 8px;
        font-family: 'Courier New', Courier, monospace;
        font-size: 12px;
        font-weight: 700;
        color: var(--ink);
    }
    .doc-date {
        margin-top: 3px;
        font-size: 10px;
        color: var(--muted);
    }
    .status {
        display: inline-block;
        margin-top: 7px;
        padding: 2px 8px;
        font-size: 8.8px;
        font-weight: 700;
        letter-spacing: 1px;
        text-transform: uppercase;
        border: 1px solid var(--line);
        color: var(--ink);
    }
    .status.PAID { border-color: #16a34a; color: #15803d; }
    .status.PARTIAL { border-color: #d97706; color: #b45309; }
    .status.DUE { border-color: #dc2626; color: #b91c1c; }

    /* Bill To & Meta */
    .meta-row {
        display: flex;
        justify-content: space-between;
        gap: 32px;
        padding: 14px 0 16px;
        border-bottom: 1px solid var(--line);
    }
    .meta-block { flex: 1; }
    .meta-block.right { max-width: 240px; }
    .micro {
        font-size: 8.5px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 1.1px;
        color: var(--muted);
        margin-bottom: 5px;
    }
    .cust-name {
        font-size: 12px;
        font-weight: 700;
        color: var(--ink);
    }
    .cust-line {
        font-size: 10px;
        color: var(--muted);
        margin-top: 2px;
    }
    .kv { width: 100%; border-collapse: collapse; }
    .kv td { padding: 2px 0; font-size: 10px; }
    .kv td:first-child { color: var(--muted); }
    .kv td:last-child { text-align: right; font-weight: 600; color: var(--ink); }

    /* Items Table */
    table.items {
        width: 100%;
        border-collapse: collapse;
        margin-top: 14px;
    }
    table.items thead { display: table-header-group; }
    table.items th {
        padding: 8px 6px;
        font-size: 8.8px;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .9px;
        color: var(--muted);
        text-align: left;
        border-bottom: 1.5px solid var(--accent);
    }
    table.items td {
        padding: 9px 6px;
        border-bottom: 1px solid var(--line);
        vertical-align: top;
        font-size: 10.5px;
        color: var(--ink);
    }
    table.items tr { page-break-inside: avoid; break-inside: avoid; }
    table.items .sl { width: 32px; color: var(--muted); }
    table.items .qty { width: 52px; text-align: center; }
    table.items .r { text-align: right; white-space: nowrap; }
    table.items .amt { font-weight: 600; }
    table.items .imei {
        display: block;
        margin-top: 2px;
        font-family: 'Courier New', Courier, monospace;
        font-size: 9px;
        color: var(--muted);
    }

    /* Optional IMEI strip (OPPO Brandshop) */
    .imei-strip {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-top: 12px;
        padding: 8px 0;
        border-bottom: 1px solid var(--line);
    }
    .imei-strip .micro { margin-bottom: 0; white-space: nowrap; }

    /* Summary */
    .summary {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 32px;
        margin-top: 18px;
        break-inside: avoid;
        page-break-inside: avoid;
    }
    .summary-left { flex: 1; }
    .words {
        padding-bottom: 10px;
        border-bottom: 1px solid var(--line);
    }
    .words-val {
        font-size: 10.5px;
        font-weight: 600;
        color: var(--ink);
    }
    .extra-note {
        margin-top: 10px;
        font-size: 9.5px;
        color: var(--muted);
        white-space: pre-line;
        line-height: 1.5;
    }

    .totals {
        width: 235px;
        flex: none;
        border-collapse: collapse;
    }
    .totals td {
        padding: 4.5px 0;
        font-size: 10.2px;
    }
    .totals td:first-child { color: var(--muted); }
    .totals td:last-child { text-align: right; font-weight: 600; color: var(--ink); white-space: nowrap; }
    .totals tr.grand td {
        padding: 8px 0;
        border-top: 1.5px solid var(--line-strong);
        border-bottom: 1.5px solid var(--line-strong);
        font-size: 12.5px;
        font-weight: 700;
        color: var(--ink);
    }
    .totals tr.due td {
        padding-top: 6px;
        font-weight: 700;
        color: {{ $due > 0 ? '#b91c1c' : '#15803d' }};
    }

    /* Footer & Signatures */
    .footer-area {
        margin-top: auto;
        padding-top: 28px;
        break-inside: avoid;
        page-break-inside: avoid;
    }
    .sigs {
        display: flex;
        justify-content: space-between;
        gap: 40px;
        margin-top: 32px;
    }
    .sig {
        width: 190px;
        border-top: 1px solid #9ca3af;
        padding-top: 6px;
        font-size: 9.5px;
        color: var(--muted);
    }
    .sig strong {
        display: block;
        color: var(--ink);
        font-size: 10px;
    }
    .sig.right { text-align: right; }

    .foot-note {
        margin-top: 16px;
        padding-top: 8px;
        border-top: 1px solid var(--line);
        display: flex;
        justify-content: space-between;
        font-size: 9px;
        color: var(--muted);
    }
</style>
@endpush

@section('body')
<div class="page">
    <div class="accent-bar {{ $accent !== $accent2 ? 'split' : '' }}"></div>

    <div class="hdr">
        <div class="brand-col">
            @if (! empty($brandLogo))
                <img class="brand-logo" src="{{ $brandLogo }}" alt="{{ $brand['label'] }}" style="{{ $brand['logo_style'] ?? '' }}">
            @endif
            <div class="shop-name">{{ $shop['display_name'] }}</div>
            @if (! empty($settings['tagline']))
                <div class="shop-tagline">{{ $settings['tagline'] }}</div>
            @endif
            <div class="shop-contact">
                @if (! empty($shop['address']))<div>{{ $shop['address'] }}</div>@endif
                <div>
                    @if (! empty($shop['phone']))Tel: {{ $shop['phone'] }}@endif
                    @if (! empty($shop['email'])) &nbsp;·&nbsp; {{ $shop['email'] }}@endif
                </div>
                @if (! empty($shop['vat_no']))<div>VAT / BIN: {{ $shop['vat_no'] }}</div>@endif
                @if (! empty($settings['sr_mobiles']))<div>SR Mobile: {{ $settings['sr_mobiles'] }}</div>@endif
            </div>
        </div>

        <div class="doc-col">
            <div class="doc-title">{{ $brand['doc_title'] ?? 'Invoice' }}</div>
            <div class="doc-no">{{ $invoice_no }}</div>
            <div class="doc-date">{{ $date->format('d M Y, h:i A') }}</div>
            <span class="status {{ $status }}">{{ $status }}</span>
        </div>
    </div>

    <div class="meta-row">
        <div class="meta-block">
            <div class="micro">Bill To</div>
            <div class="cust-name bn">{{ $customer['name'] }}</div>
            @if (! empty($customer['mobile']))<div class="cust-line">{{ $customer['mobile'] }}</div>@endif
            @if (! empty($customer['address']))<div class="cust-line bn">{{ $customer['address'] }}</div>@endif
        </div>

        <div class="meta-block right">
            <div class="micro">Invoice Details</div>
            <table class="kv">
                <tr><td>Invoice No.</td><td>{{ $invoice_no }}</td></tr>
                <tr><td>Date</td><td>{{ $date->format('d/m/Y') }}</td></tr>
                @if (! empty($expected_date))
                    <tr><td>Expected:</td><td>{{ $expected_date->format('d/m/Y') }}</td></tr>
                @endif
                @if (! empty($order_reference))
                    <tr><td>Reference</td><td>{{ str_replace('Generated from Sales Order ', '', $order_reference) }}</td></tr>
                @endif
            </table>
        </div>
    </div>

    <table class="items">
        <thead>
            <tr>
                <th class="sl">#</th>
                <th>Description</th>
                <th class="qty">Qty</th>
                <th class="r">Rate (৳)</th>
                <th class="r">Amount (৳)</th>
            </tr>
        </thead>
        <tbody>
        @forelse ($lines as $line)
            <tr>
                <td class="sl">{{ str_pad((string) $line['sl'], 2, '0', STR_PAD_LEFT) }}</td>
                <td class="bn">
                    {{ $line['description'] }}
                    @if (! empty($line['imei']))
                        <span class="imei">IMEI: {{ $line['imei'] }}</span>
                    @endif
                </td>
                <td class="qty">{{ $line['qty'] }}</td>
                <td class="r">{{ $fmt($line['rate']) }}</td>
                <td class="r amt">{{ $fmt($line['amount']) }}</td>
            </tr>
        @empty
            <tr><td colspan="5" style="text-align:center;color:#9ca3af;padding:18px">No items</td></tr>
        @endforelse
        </tbody>
    </table>

    @if (! empty($brand['show_imei_boxes']))
        <div class="imei-strip">
            <span class="micro">IMEI No.</span>
            @include('invoices.partials._cells', ['value' => $primaryImei, 'count' => 15, 'style' => '--w:20px;--h:22px;--bd:#9ca3af;--bw:1px;--fs:10px;--bg:#fff'])
        </div>
    @endif

    <div class="summary">
        <div class="summary-left">
            <div class="words">
                <div class="micro">Amount in Words</div>
                <div class="words-val">{{ $in_words }}</div>
            </div>

            @if (! empty($shop['bank_info']))
                <div class="extra-note"><span class="micro" style="display:block;margin-bottom:2px">Bank Details</span>{{ str_replace(' | ', "\n", $shop['bank_info']) }}</div>
            @endif

            @if (! empty($note) || ! empty($shop['terms']))
                <div class="extra-note bn"><span class="micro" style="display:block;margin-bottom:2px">Notes &amp; Warranty</span>@if (! empty($note)){{ $note }}{{ "\n" }}@endif{{ $shop['terms'] }}</div>
            @endif
        </div>

        <table class="totals">
            <tr><td>Subtotal</td><td>৳ {{ $fmt($totals['subtotal']) }}</td></tr>
            @if (($totals['discount'] ?? 0) > 0)
                <tr><td>Discount</td><td>- ৳ {{ $fmt($totals['discount']) }}</td></tr>
            @endif
            @if (($totals['tax'] ?? 0) > 0)
                <tr><td>VAT ({{ rtrim(rtrim(number_format($totals['tax_rate'], 2), '0'), '.') }}%)</td><td>৳ {{ $fmt($totals['tax']) }}</td></tr>
            @endif
            <tr class="grand"><td>Total</td><td>৳ {{ $fmt($totals['total']) }}</td></tr>
            <tr><td>Paid</td><td>৳ {{ $fmt($totals['paid']) }}</td></tr>
            <tr class="due"><td>{{ $due > 0 ? 'Balance Due' : 'Balance' }}</td><td>৳ {{ $fmt($totals['due']) }}</td></tr>
        </table>
    </div>

    <div class="footer-area">
        <div class="sigs">
            <div class="sig"><strong>Customer Signature</strong><span class="bn">ক্রেতার স্বাক্ষর</span></div>
            <div class="sig right"><strong>For {{ $shop['display_name'] }}</strong><span class="bn">বিক্রেতার স্বাক্ষর</span></div>
        </div>
        <div class="foot-note">
            <span>{{ $shop['footer_note'] ?: 'Thank you for your business.' }}</span>
            <span>{{ $shop['display_name'] }} · {{ $shop['phone'] }}</span>
        </div>
    </div>
</div>
@endsection
