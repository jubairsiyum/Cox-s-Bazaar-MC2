@php
    $isA5 = ($paperSize ?? 'a4') === 'a5';
    $minRows = $isA5 ? 11 : 15;
    $itemRows = $invoice->items->values();
    $blankCount = max(0, $minRows - $itemRows->count() - ($cleanNote !== '' ? 1 : 0));
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $invoice->invoice_no }} - {{ $branding['shopName'] }}</title>
    @include('sales-invoices.templates.partials._paper-styles', ['paperSize' => $paperSize])
    <style>
        .cmc-outer {
            min-height: {{ $isA5 ? '205mm' : '290mm' }};
            background: linear-gradient(180deg, #1b2f78 0%, #243b94 50%, #162766 100%);
            padding: {{ $isA5 ? '7px' : '11px' }};
            display: flex;
            flex-direction: column;
            position: relative;
        }
        .cmc-stripe-left,
        .cmc-stripe-right {
            position: absolute;
            top: {{ $isA5 ? '92px' : '125px' }};
            bottom: {{ $isA5 ? '65px' : '88px' }};
            width: {{ $isA5 ? '7px' : '11px' }};
            background: repeating-linear-gradient(
                -35deg,
                #ffffff 0px,
                #ffffff 2.5px,
                #1b2f78 2.5px,
                #1b2f78 6px
            );
            opacity: 0.9;
        }
        .cmc-stripe-left { left: 0; }
        .cmc-stripe-right { right: 0; }

        .cmc-header {
            background: linear-gradient(180deg, #e2e8f0 0%, #f8fafc 45%, #dbeafe 100%);
            border: 1.5px solid #0f172a;
            border-radius: 3px;
            padding: {{ $isA5 ? '6px 8px' : '8px 12px' }};
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            color: #1b2f78;
        }
        .cmc-logo-wrap {
            width: {{ $isA5 ? '44px' : '62px' }};
            height: {{ $isA5 ? '44px' : '62px' }};
            flex-shrink: 0;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .cmc-logo-wrap img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
            border-radius: 4px;
        }
        .cmc-header-center {
            flex: 1;
            text-align: center;
            min-width: 0;
        }
        .cmc-title {
            font-family: 'Georgia', 'Times New Roman', serif;
            font-style: italic;
            font-weight: 900;
            font-size: {{ $isA5 ? '17px' : '25px' }};
            line-height: 1.05;
            color: #162766;
            letter-spacing: -0.01em;
        }
        .cmc-dist-row {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: 3px;
        }
        .cmc-walton-tag {
            font-size: {{ $isA5 ? '8px' : '9.5px' }};
            font-weight: 900;
            color: #1d4ed8;
            letter-spacing: 0.04em;
        }
        .cmc-dist-pill {
            background: #ffffff;
            border: 1px solid #1e3a8a;
            border-radius: 999px;
            padding: 1px 10px;
            font-size: {{ $isA5 ? '9.5px' : '12px' }};
            font-weight: 800;
            font-style: italic;
            color: #0f172a;
        }
        .cmc-address {
            font-size: {{ $isA5 ? '8.5px' : '11px' }};
            font-weight: 600;
            color: #0f172a;
            margin-top: 3px;
        }
        .cmc-cell {
            font-size: {{ $isA5 ? '9.5px' : '12px' }};
            font-weight: 800;
            font-style: italic;
            color: #0f172a;
            margin-top: 1px;
        }
        .cmc-memo-badge {
            flex-shrink: 0;
            text-align: center;
            font-weight: 900;
            font-size: {{ $isA5 ? '13px' : '18px' }};
            line-height: 1.05;
            color: #ffffff;
            -webkit-text-stroke: 1px #162766;
            text-shadow: 1px 1px 0 #162766, -1px -1px 0 #162766, 1px -1px 0 #162766, -1px 1px 0 #162766;
            letter-spacing: 0.03em;
        }

        .cmc-meta-band {
            background: linear-gradient(180deg, #dbeafe 0%, #eff6ff 100%);
            padding: {{ $isA5 ? '6px 8px 4px' : '8px 12px 6px' }};
            margin-top: 2px;
            border-left: 1px solid #0f172a;
            border-right: 1px solid #0f172a;
        }
        .cmc-meta-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 5px;
            font-size: {{ $isA5 ? '10.5px' : '13px' }};
            font-style: italic;
            font-weight: 700;
            color: #0f172a;
        }
        .cmc-inv-no {
            font-family: 'Courier New', monospace;
            font-style: normal;
            font-weight: 900;
            font-size: {{ $isA5 ? '12px' : '15px' }};
            margin-left: 6px;
        }
        .cmc-date-boxes { display: inline-flex; gap: 3px; margin-left: 5px; }
        .cmc-date-box {
            width: {{ $isA5 ? '26px' : '34px' }};
            height: {{ $isA5 ? '18px' : '22px' }};
            border: 1.5px solid #1e293b;
            background: #f8fafc;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-style: normal;
            font-size: {{ $isA5 ? '10px' : '12px' }};
            font-weight: 700;
        }
        .cmc-date-box.year { width: {{ $isA5 ? '36px' : '46px' }}; }

        .cmc-field-row {
            display: flex;
            align-items: center;
            gap: 6px;
            margin-bottom: 4px;
            font-size: {{ $isA5 ? '10px' : '12.5px' }};
            font-weight: 700;
            color: #0f172a;
        }
        .cmc-field-label { min-width: {{ $isA5 ? '48px' : '62px' }}; }
        .cmc-field-box {
            flex: 1;
            min-height: {{ $isA5 ? '20px' : '24px' }};
            border: 1px solid #1e293b;
            background: #ffffff;
            padding: 2px 8px;
            display: flex;
            align-items: center;
            font-weight: 700;
        }

        .cmc-table-card {
            flex: 1;
            display: flex;
            flex-direction: column;
            background: #ffffff;
            border: 1.5px solid #0f172a;
            position: relative;
            overflow: hidden;
        }
        .cmc-watermark {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            pointer-events: none;
            opacity: 0.11;
            z-index: 0;
        }
        .cmc-table {
            width: 100%;
            border-collapse: collapse;
            font-size: {{ $isA5 ? '10px' : '12px' }};
            position: relative;
            z-index: 1;
        }
        .cmc-table thead th {
            background: #1b2f78;
            color: #ffffff;
            padding: {{ $isA5 ? '4px 6px' : '6px 8px' }};
            font-weight: 700;
            border-right: 1px solid #ffffff;
            border-bottom: 1.5px solid #0f172a;
            text-align: center;
        }
        .cmc-table thead th:last-child { border-right: none; }
        .cmc-table tbody td {
            padding: {{ $isA5 ? '3.5px 6px' : '5px 8px' }};
            border-bottom: 1px dashed #64748b;
            border-right: 1.5px solid #1e293b;
            height: {{ $isA5 ? '19px' : '23px' }};
            vertical-align: middle;
        }
        .cmc-table tbody td:last-child { border-right: none; }
        .cmc-table tbody tr:last-child td { border-bottom: none; }
        .cmc-sl { width: {{ $isA5 ? '32px' : '44px' }}; text-align: center; font-weight: 700; }
        .cmc-desc { font-weight: 600; }
        .cmc-qty { width: {{ $isA5 ? '38px' : '54px' }}; text-align: center; font-weight: 700; font-variant-numeric: tabular-nums; }
        .cmc-rate { width: {{ $isA5 ? '60px' : '82px' }}; text-align: right; font-variant-numeric: tabular-nums; }
        .cmc-taka { width: {{ $isA5 ? '72px' : '102px' }}; text-align: right; font-weight: 700; font-variant-numeric: tabular-nums; }

        .cmc-bottom-band {
            background: linear-gradient(180deg, #eff6ff 0%, #dbeafe 100%);
            border: 1px solid #0f172a;
            border-top: none;
            padding: {{ $isA5 ? '6px 10px 8px' : '9px 14px 10px' }};
        }
        .cmc-total-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            font-size: {{ $isA5 ? '10.5px' : '13px' }};
        }
        .cmc-inword-text {
            flex: 1;
            border-bottom: 1px dotted #1e293b;
            padding-bottom: 2px;
            font-weight: 700;
        }
        .cmc-total-wrap {
            display: flex;
            align-items: center;
            gap: 6px;
            font-style: italic;
            font-weight: 900;
            font-size: {{ $isA5 ? '12px' : '15px' }};
        }
        .cmc-total-box {
            min-width: {{ $isA5 ? '86px' : '116px' }};
            height: {{ $isA5 ? '22px' : '27px' }};
            border: 1.5px solid #0f172a;
            background: #ffffff;
            display: inline-flex;
            align-items: center;
            justify-content: flex-end;
            padding: 0 8px;
            font-style: normal;
            font-weight: 900;
            font-variant-numeric: tabular-nums;
        }
        .cmc-sr-line {
            margin-top: 4px;
            font-size: {{ $isA5 ? '9.5px' : '11.5px' }};
            font-style: italic;
            font-weight: 700;
            color: #0f172a;
        }
        .cmc-sign-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-top: {{ $isA5 ? '20px' : '30px' }};
            font-size: {{ $isA5 ? '10px' : '12px' }};
            font-style: italic;
            font-weight: 700;
        }
        .cmc-sign-box {
            border-top: 1px dashed #334155;
            padding-top: 3px;
            min-width: {{ $isA5 ? '115px' : '155px' }};
            text-align: center;
        }
    </style>
</head>
<body>
    @include('sales-invoices.templates.partials._action-bar')

    <div class="paper-sheet">
        <div class="cmc-outer">
            <div class="cmc-stripe-left"></div>
            <div class="cmc-stripe-right"></div>

            <div class="cmc-header">
                <div class="cmc-logo-wrap">
                    @if($branding['logoUrl'])
                        <img src="{{ $branding['logoUrl'] }}" alt="{{ $branding['shopName'] }}">
                    @else
                        <svg viewBox="0 0 80 80" width="100%" height="100%" aria-hidden="true">
                            <path d="M12 68 L68 68 C64 58 58 55 52 55 L52 14 L20 14 L20 55 C14 55 12 60 12 68 Z" fill="#1e3a8a" opacity="0.15" stroke="#1b2f78" stroke-width="3.5"/>
                            <path d="M52 24 L30 24 L30 50 L52 50" fill="none" stroke="#1b2f78" stroke-width="4.5"/>
                            <text x="38" y="43" font-family="Arial, sans-serif" font-weight="900" font-size="16" fill="#1b2f78">MC</text>
                        </svg>
                    @endif
                </div>

                <div class="cmc-header-center">
                    <div class="cmc-title">{{ $branding['shopName'] }}</div>
                    <div class="cmc-dist-row">
                        <span class="cmc-walton-tag">WALTON</span>
                        <span class="cmc-dist-pill">{{ $branding['tagline'] }}</span>
                    </div>
                    <div class="cmc-address">{{ $branding['address'] }}</div>
                    <div class="cmc-cell">Cell: {{ $branding['phone'] }}</div>
                </div>

                <div class="cmc-memo-badge">
                    <div>CASH</div>
                    <div>MEMO</div>
                </div>
            </div>

            <div class="cmc-meta-band">
                <div class="cmc-meta-top">
                    <div>
                        Sl. No. : <span class="cmc-inv-no">{{ $invoice->invoice_no }}</span>
                    </div>
                    <div>
                        Date:
                        <span class="cmc-date-boxes">
                            <span class="cmc-date-box">{{ $dateParts['day'] }}</span>
                            <span class="cmc-date-box">{{ $dateParts['month'] }}</span>
                            <span class="cmc-date-box year">{{ $dateParts['year'] }}</span>
                        </span>
                    </div>
                </div>

                @include('sales-invoices.templates.partials._order-reference')

                <div class="cmc-field-row">
                    <span class="cmc-field-label">Name</span>
                    <div class="cmc-field-box">{{ $invoice->customer?->name ?? 'Walk-in Customer' }}</div>
                </div>
                <div class="cmc-field-row">
                    <span class="cmc-field-label">Address :</span>
                    <div class="cmc-field-box">
                        {{ trim(implode(' · ', array_filter([$invoice->customer?->address, $invoice->customer?->mobile]))) ?: '—' }}
                    </div>
                </div>
            </div>

            <div class="cmc-table-card">
                <div class="cmc-watermark" aria-hidden="true">
                    <svg viewBox="0 0 180 150" width="{{ $isA5 ? '170' : '240' }}" height="{{ $isA5 ? '140' : '200' }}">
                        <path d="M18 132 L162 132 C152 114 142 108 130 108 L130 18 L48 18 L48 108 C36 108 24 116 18 132 Z" fill="#1e3a8a"/>
                        <text x="58" y="88" font-family="Arial, sans-serif" font-weight="900" font-size="44" fill="#ffffff">MC</text>
                    </svg>
                </div>

                <table class="cmc-table">
                    <thead>
                        <tr>
                            <th style="width:{{ $isA5 ? '32px' : '44px' }};">Sl No:</th>
                            <th>Description</th>
                            <th style="width:{{ $isA5 ? '38px' : '54px' }};">Qnty</th>
                            <th style="width:{{ $isA5 ? '60px' : '82px' }};">Rate</th>
                            <th style="width:{{ $isA5 ? '72px' : '102px' }};">Taka</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($itemRows as $index => $item)
                            <tr>
                                <td class="cmc-sl">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</td>
                                <td class="cmc-desc">
                                    {{ $item->unit?->displayName() ?? 'Unknown product' }}
                                    @if((float) $item->discount > 0)
                                        <span style="font-size:10px;color:#475569;">(Disc: ৳{{ number_format((float) $item->discount, 2) }})</span>
                                    @endif
                                </td>
                                <td class="cmc-qty">{{ $item->quantity }}</td>
                                <td class="cmc-rate">{{ number_format((float) $item->unit_price, 2) }}</td>
                                <td class="cmc-taka">{{ number_format((float) $item->subtotal, 2) }}</td>
                            </tr>
                        @endforeach

                        @if($cleanNote !== '')
                            <tr>
                                <td class="cmc-sl"></td>
                                <td class="cmc-desc" style="font-size:10.5px;color:#334155;">{{ $cleanNote }}</td>
                                <td class="cmc-qty"></td>
                                <td class="cmc-rate"></td>
                                <td class="cmc-taka"></td>
                            </tr>
                        @endif

                        @for($i = 0; $i < $blankCount; $i++)
                            @php $rowNum = $itemRows->count() + ($cleanNote !== '' ? 1 : 0) + $i + 1; @endphp
                            <tr>
                                <td class="cmc-sl">{{ str_pad((string) $rowNum, 2, '0', STR_PAD_LEFT) }}</td>
                                <td class="cmc-desc"></td>
                                <td class="cmc-qty"></td>
                                <td class="cmc-rate"></td>
                                <td class="cmc-taka"></td>
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </div>

            <div class="cmc-bottom-band">
                <div class="cmc-total-row">
                    <div><strong>Tk. Inword:</strong></div>
                    <div class="cmc-inword-text">{{ $amountInWords }}</div>
                    <div class="cmc-total-wrap">
                        <span>Total</span>
                        <span class="cmc-total-box">৳{{ number_format((float) $invoice->grand_total, 2) }}</span>
                    </div>
                </div>

                @include('sales-invoices.templates.partials._erp-settlement-strip')

                @if($branding['srMobiles'] !== '')
                    <div class="cmc-sr-line">SR Mobile: {{ $branding['srMobiles'] }}</div>
                @endif
                @if($branding['footerNote'] !== '')
                    <div style="margin-top:3px;font-size:10px;color:#334155;">{{ $branding['footerNote'] }}</div>
                @endif

                <div class="cmc-sign-row">
                    <div class="cmc-sign-box">Customer Signature</div>
                    <div class="cmc-sign-box">{{ $branding['signatureFor'] }}</div>
                </div>
            </div>
        </div>
    </div>

    @include('sales-invoices.templates.partials._autoprint')
</body>
</html>
