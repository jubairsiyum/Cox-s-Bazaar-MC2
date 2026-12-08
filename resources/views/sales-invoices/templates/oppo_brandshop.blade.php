@php
    $isA5 = ($paperSize ?? 'a4') === 'a5';
    $itemRows = $invoice->items->values();
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $invoice->invoice_no }} - {{ $branding['shopName'] }}</title>
    @include('sales-invoices.templates.partials._paper-styles', ['paperSize' => $paperSize])
    <style>
        .oppo-sheet {
            min-height: {{ $isA5 ? '205mm' : '290mm' }};
            background: radial-gradient(circle at 50% 48%, #ffffff 42%, #dceee2 100%);
            padding: {{ $isA5 ? '10px 12px 12px' : '16px 20px 18px' }};
            display: flex;
            flex-direction: column;
            color: #064e28;
        }
        .oppo-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: {{ $isA5 ? '6px' : '10px' }};
        }
        .oppo-brand-col {
            flex: 1;
            min-width: 0;
        }
        .oppo-wordmark-row {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .oppo-logo-img {
            max-height: {{ $isA5 ? '30px' : '40px' }};
            max-width: 130px;
            object-fit: contain;
        }
        .oppo-wordmark {
            font-size: {{ $isA5 ? '26px' : '38px' }};
            font-weight: 800;
            letter-spacing: 0.04em;
            line-height: 0.9;
            color: #046a38;
            font-family: 'Plus Jakarta Sans', 'Arial Rounded MT Bold', Arial, sans-serif;
        }
        .oppo-brandshop-text {
            font-size: {{ $isA5 ? '14px' : '20px' }};
            font-weight: 800;
            letter-spacing: 0.06em;
            color: #046a38;
            text-transform: uppercase;
            margin-top: 2px;
        }
        .oppo-contact-lines {
            margin-top: 4px;
            padding-left: {{ $isA5 ? '30px' : '54px' }};
            font-size: {{ $isA5 ? '9.5px' : '12px' }};
            font-weight: 700;
            color: #0f172a;
            line-height: 1.35;
        }
        .oppo-contact-item {
            display: flex;
            align-items: center;
            gap: 5px;
        }
        .oppo-contact-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 15px;
            height: 15px;
            border-radius: 999px;
            background: #046a38;
            color: #ffffff;
            flex-shrink: 0;
        }
        .oppo-memo-col {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 6px;
            flex-shrink: 0;
        }
        .oppo-cash-pill {
            background: #046a38;
            color: #ffffff;
            padding: {{ $isA5 ? '3px 14px' : '5px 20px' }};
            border-radius: 4px;
            font-family: 'Georgia', 'Times New Roman', serif;
            font-style: italic;
            font-weight: 700;
            font-size: {{ $isA5 ? '14px' : '19px' }};
            letter-spacing: 0.02em;
        }
        .oppo-no-date-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: {{ $isA5 ? '6px' : '8px' }};
            font-size: {{ $isA5 ? '10.5px' : '13px' }};
            font-weight: 700;
            color: #0f172a;
        }
        .oppo-no-value {
            font-family: 'Courier New', monospace;
            font-size: {{ $isA5 ? '12.5px' : '16px' }};
            font-weight: 900;
            margin-left: 8px;
        }
        .oppo-date-boxes { display: inline-flex; gap: 3px; margin-left: 5px; }
        .oppo-date-box {
            width: {{ $isA5 ? '26px' : '34px' }};
            height: {{ $isA5 ? '18px' : '22px' }};
            border: 1px solid #046a38;
            background: rgba(255, 255, 255, 0.85);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: {{ $isA5 ? '10px' : '12px' }};
            font-weight: 700;
        }
        .oppo-date-box.year { width: {{ $isA5 ? '36px' : '46px' }}; }

        .oppo-party-row {
            display: flex;
            align-items: stretch;
            gap: 4px;
            margin-bottom: {{ $isA5 ? '4px' : '5px' }};
        }
        .oppo-label-badge {
            background: #046a38;
            color: #ffffff;
            font-weight: 700;
            font-size: {{ $isA5 ? '10px' : '12.5px' }};
            padding: 3px 10px;
            min-width: {{ $isA5 ? '66px' : '86px' }};
            display: flex;
            align-items: center;
        }
        .oppo-party-box {
            flex: 1;
            border: 1px solid #046a38;
            background: rgba(255, 255, 255, 0.72);
            padding: 3px 10px;
            font-size: {{ $isA5 ? '10.5px' : '12.5px' }};
            font-weight: 700;
            color: #0f172a;
            display: flex;
            align-items: center;
            min-height: {{ $isA5 ? '20px' : '25px' }};
        }

        .oppo-table-shell {
            flex: 1;
            display: flex;
            flex-direction: column;
            border: 1px solid #046a38;
            background: rgba(255, 255, 255, 0.92);
            margin-top: 4px;
        }
        .oppo-table {
            width: 100%;
            border-collapse: collapse;
            flex: 1;
            font-size: {{ $isA5 ? '10.5px' : '12.5px' }};
        }
        .oppo-table thead th {
            background: #046a38;
            color: #ffffff;
            padding: {{ $isA5 ? '5px 8px' : '7px 10px' }};
            font-weight: 700;
            border-right: 1px solid #ffffff;
            text-align: center;
        }
        .oppo-table thead th:last-child { border-right: none; }
        .oppo-table tbody td {
            padding: {{ $isA5 ? '6px 8px' : '8px 10px' }};
            border-right: 1px solid #046a38;
            vertical-align: top;
            color: #0f172a;
        }
        .oppo-table tbody td:last-child { border-right: none; }
        .oppo-item-line {
            padding: {{ $isA5 ? '3px 0' : '4px 0' }};
            border-bottom: 1px dashed #cbd5e1;
        }
        .oppo-item-line:last-child { border-bottom: none; }
        .oppo-body-row {
            height: 100%;
        }
        .oppo-desc-cell {
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: {{ $isA5 ? '115mm' : '175mm' }};
        }
        .oppo-imei-bar {
            margin-top: 12px;
            padding-top: 8px;
        }
        .oppo-imei-title {
            font-size: {{ $isA5 ? '10px' : '12px' }};
            font-weight: 700;
            color: #0f172a;
            margin-bottom: 4px;
        }
        .oppo-imei-grid {
            display: inline-flex;
            border: 1px solid #475569;
            background: #ffffff;
        }
        .oppo-imei-cell {
            width: {{ $isA5 ? '14px' : '20px' }};
            height: {{ $isA5 ? '18px' : '24px' }};
            border-right: 1px solid #475569;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Courier New', monospace;
            font-weight: 800;
            font-size: {{ $isA5 ? '10px' : '12.5px' }};
            color: #0f172a;
        }
        .oppo-imei-cell:last-child { border-right: none; }

        .oppo-total-bar {
            display: flex;
            align-items: stretch;
            gap: 4px;
            margin-top: 6px;
        }
        .oppo-inword-badge {
            background: #046a38;
            color: #ffffff;
            font-weight: 700;
            font-size: {{ $isA5 ? '9.5px' : '11.5px' }};
            padding: 4px 10px;
            display: flex;
            align-items: center;
        }
        .oppo-inword-val {
            flex: 1;
            border: 1px solid #046a38;
            background: #ffffff;
            padding: 4px 8px;
            font-size: {{ $isA5 ? '9.5px' : '11.5px' }};
            font-weight: 700;
            color: #0f172a;
            display: flex;
            align-items: center;
        }
        .oppo-total-badge {
            background: #046a38;
            color: #ffffff;
            font-weight: 800;
            font-size: {{ $isA5 ? '11px' : '14px' }};
            padding: 4px 12px;
            display: flex;
            align-items: center;
        }
        .oppo-total-val {
            min-width: {{ $isA5 ? '78px' : '110px' }};
            border: 1px solid #046a38;
            background: #ffffff;
            padding: 4px 10px;
            font-size: {{ $isA5 ? '11.5px' : '14.5px' }};
            font-weight: 900;
            color: #0f172a;
            display: flex;
            align-items: center;
            justify-content: flex-end;
            font-variant-numeric: tabular-nums;
        }
        .oppo-sign-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-top: {{ $isA5 ? '22px' : '32px' }};
            font-size: {{ $isA5 ? '10px' : '12px' }};
            color: #0f172a;
        }
        .oppo-sign-left { font-weight: 600; }
        .oppo-sign-right { font-weight: 800; color: #046a38; }
    </style>
</head>
<body>
    @include('sales-invoices.templates.partials._action-bar')

    <div class="paper-sheet">
        <div class="oppo-sheet">
            <div class="oppo-header">
                <div class="oppo-brand-col">
                    <div class="oppo-wordmark-row">
                        @if($branding['logoUrl'])
                            <img src="{{ $branding['logoUrl'] }}" alt="{{ $branding['shopName'] }}" class="oppo-logo-img">
                        @else
                            <span class="oppo-wordmark">oppo</span>
                        @endif
                        <span class="oppo-brandshop-text">{{ $branding['tagline'] ?: 'BRANDSHOP' }}</span>
                    </div>
                    <div class="oppo-contact-lines">
                        <div class="oppo-contact-item">
                            <span class="oppo-contact-icon">
                                <svg width="9" height="9" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/></svg>
                            </span>
                            <span>{{ $branding['address'] }}</span>
                        </div>
                        <div class="oppo-contact-item">
                            <span class="oppo-contact-icon">
                                <svg width="9" height="9" viewBox="0 0 24 24" fill="currentColor"><path d="M6.62 10.79a15.05 15.05 0 006.59 6.59l2.2-2.2a1 1 0 011.01-.24c1.12.37 2.33.57 3.58.57a1 1 0 011 1V20a1 1 0 01-1 1C10.61 21 3 13.39 3 4a1 1 0 011-1h3.5a1 1 0 011 1c0 1.25.2 2.46.57 3.58a1 1 0 01-.25 1.01l-2.2 2.2z"/></svg>
                            </span>
                            <span>{{ $branding['phone'] }}</span>
                        </div>
                    </div>
                </div>

                <div class="oppo-memo-col">
                    <div class="oppo-cash-pill">Cash Memo</div>
                </div>
            </div>

            <div class="oppo-no-date-bar">
                <div>No. <span class="oppo-no-value">{{ $invoice->invoice_no }}</span></div>
                <div>
                    Date:
                    <span class="oppo-date-boxes">
                        <span class="oppo-date-box">{{ $dateParts['day'] }}</span>
                        <span class="oppo-date-box">{{ $dateParts['month'] }}</span>
                        <span class="oppo-date-box year">{{ $dateParts['year'] }}</span>
                    </span>
                </div>
            </div>

            @include('sales-invoices.templates.partials._order-reference')

            <div class="oppo-party-row">
                <div class="oppo-label-badge">Name:</div>
                <div class="oppo-party-box">{{ $invoice->customer?->name ?? 'Walk-in Customer' }}</div>
            </div>
            <div class="oppo-party-row">
                <div class="oppo-label-badge">Address:</div>
                <div class="oppo-party-box">
                    {{ trim(implode(' · ', array_filter([$invoice->customer?->address, $invoice->customer?->mobile]))) ?: '—' }}
                </div>
            </div>

            <div class="oppo-table-shell">
                <table class="oppo-table">
                    <thead>
                        <tr>
                            <th>Description</th>
                            <th style="width:{{ $isA5 ? '42px' : '58px' }};">Qty.</th>
                            <th style="width:{{ $isA5 ? '64px' : '88px' }};">Rate</th>
                            <th style="width:{{ $isA5 ? '78px' : '112px' }};">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr class="oppo-body-row">
                            <td>
                                <div class="oppo-desc-cell">
                                    <div>
                                        @foreach($itemRows as $index => $item)
                                            <div class="oppo-item-line">
                                                <strong>{{ $index + 1 }}.</strong> {{ $item->unit?->displayName() ?? 'Unknown product' }}
                                                @if((float) $item->discount > 0)
                                                    <span style="font-size:10px;color:#475569;">(Disc: ৳{{ number_format((float) $item->discount, 2) }})</span>
                                                @endif
                                            </div>
                                        @endforeach
                                        @if($cleanNote !== '')
                                            <div style="margin-top:8px;font-size:11px;color:#334155;">{{ $cleanNote }}</div>
                                        @endif
                                    </div>

                                    <div class="oppo-imei-bar">
                                        <div class="oppo-imei-title">IMEI No.</div>
                                        <div class="oppo-imei-grid">
                                            @foreach($imeiDigits as $digit)
                                                <div class="oppo-imei-cell">{{ $digit }}</div>
                                            @endforeach
                                        </div>
                                        @if(count($imeiList) > 1)
                                            <div style="margin-top:4px;font-size:10px;color:#334155;">
                                                All IMEIs: {{ implode(', ', $imeiList) }}
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td style="text-align:center;font-weight:700;font-variant-numeric:tabular-nums;">
                                @foreach($itemRows as $item)
                                    <div class="oppo-item-line">{{ $item->quantity }}</div>
                                @endforeach
                            </td>
                            <td style="text-align:right;font-variant-numeric:tabular-nums;">
                                @foreach($itemRows as $item)
                                    <div class="oppo-item-line">{{ number_format((float) $item->unit_price, 2) }}</div>
                                @endforeach
                            </td>
                            <td style="text-align:right;font-weight:700;font-variant-numeric:tabular-nums;">
                                @foreach($itemRows as $item)
                                    <div class="oppo-item-line">{{ number_format((float) $item->subtotal, 2) }}</div>
                                @endforeach
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="oppo-total-bar">
                <div class="oppo-inword-badge">In Words:</div>
                <div class="oppo-inword-val">{{ $amountInWords }}</div>
                <div class="oppo-total-badge">Total:</div>
                <div class="oppo-total-val">৳{{ number_format((float) $invoice->grand_total, 2) }}</div>
            </div>

            @include('sales-invoices.templates.partials._erp-settlement-strip')

            @if($branding['footerNote'] !== '')
                <div style="margin-top:4px;font-size:10px;color:#064e28;text-align:center;">{{ $branding['footerNote'] }}</div>
            @endif

            <div class="oppo-sign-row">
                <div class="oppo-sign-left">Customer Signature</div>
                <div class="oppo-sign-right">{{ $branding['signatureFor'] }}</div>
            </div>
        </div>
    </div>

    @include('sales-invoices.templates.partials._autoprint')
</body>
</html>
