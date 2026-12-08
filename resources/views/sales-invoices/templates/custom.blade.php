@php
    $isA5 = ($paperSize ?? 'a4') === 'a5';
    $accent = $branding['accentColor'] ?? '#0f766e';
    $minRows = $isA5 ? 10 : 14;
    $itemRows = $invoice->items->values();
    $blankCount = max(0, $minRows - $itemRows->count() - ($cleanNote !== '' ? 1 : 0));
    $initials = collect(preg_split('/\s+/', $branding['shopName']) ?: [])
        ->filter()
        ->take(2)
        ->map(fn (string $word): string => strtoupper(mb_substr($word, 0, 1)))
        ->implode('') ?: 'BS';
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $invoice->invoice_no }} - {{ $branding['shopName'] }}</title>
    @include('sales-invoices.templates.partials._paper-styles', ['paperSize' => $paperSize])
    <style>
        .cb-sheet {
            min-height: {{ $isA5 ? '205mm' : '290mm' }};
            display: flex;
            flex-direction: column;
            background: #ffffff;
            border: 3px solid {{ $accent }};
        }
        .cb-banner {
            background: {{ $accent }};
            color: #ffffff;
            padding: {{ $isA5 ? '8px 12px' : '12px 18px' }};
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            position: relative;
        }
        .cb-bismillah {
            position: absolute;
            top: 2px;
            left: 50%;
            transform: translateX(-50%);
            font-size: {{ $isA5 ? '8px' : '9.5px' }};
            font-weight: 600;
            opacity: 0.9;
            white-space: nowrap;
        }
        .cb-logo-box {
            width: {{ $isA5 ? '46px' : '62px' }};
            height: {{ $isA5 ? '46px' : '62px' }};
            border-radius: 10px;
            background: #ffffff;
            color: {{ $accent }};
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 900;
            font-size: {{ $isA5 ? '17px' : '22px' }};
            flex-shrink: 0;
            overflow: hidden;
            padding: 3px;
        }
        .cb-logo-box img { max-width: 100%; max-height: 100%; object-fit: contain; }
        .cb-header-center {
            flex: 1;
            text-align: center;
            padding-top: {{ $branding['headerBismillah'] ? '6px' : '0' }};
        }
        .cb-shop-title {
            font-size: {{ $isA5 ? '19px' : '27px' }};
            font-weight: 900;
            letter-spacing: 0.02em;
            line-height: 1.08;
            text-transform: uppercase;
        }
        .cb-tagline {
            font-size: {{ $isA5 ? '10px' : '12.5px' }};
            font-weight: 600;
            font-style: italic;
            opacity: 0.95;
            margin-top: 2px;
        }
        .cb-memo-pill {
            border: 2px solid #ffffff;
            border-radius: 8px;
            padding: {{ $isA5 ? '5px 10px' : '7px 14px' }};
            text-align: center;
            font-weight: 900;
            font-size: {{ $isA5 ? '12px' : '15px' }};
            line-height: 1.05;
            letter-spacing: 0.05em;
            flex-shrink: 0;
        }
        .cb-subbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding: {{ $isA5 ? '5px 12px' : '7px 18px' }};
            background: #f8fafc;
            border-bottom: 1.5px solid {{ $accent }};
            font-size: {{ $isA5 ? '9.5px' : '11.5px' }};
            font-weight: 600;
            color: #0f172a;
        }
        .cb-digit-grid { display: inline-flex; border: 1px solid #334155; background: #ffffff; }
        .cb-digit-cell {
            width: {{ $isA5 ? '12px' : '16px' }};
            height: {{ $isA5 ? '17px' : '22px' }};
            border-right: 1px solid #334155;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Courier New', monospace;
            font-size: {{ $isA5 ? '9.5px' : '11.5px' }};
            font-weight: 700;
        }
        .cb-digit-cell:last-child { border-right: none; }

        .cb-body {
            flex: 1;
            display: flex;
            flex-direction: column;
            padding: {{ $isA5 ? '8px 12px 10px' : '12px 18px 14px' }};
        }
        .cb-meta-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 6px;
            font-size: {{ $isA5 ? '10.5px' : '13px' }};
            font-weight: 700;
        }
        .cb-date-boxes { display: inline-flex; gap: 3px; margin-left: 4px; }
        .cb-date-box {
            width: {{ $isA5 ? '26px' : '34px' }};
            height: {{ $isA5 ? '18px' : '22px' }};
            border: 1px solid {{ $accent }};
            background: #f8fafc;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: {{ $isA5 ? '10px' : '12px' }};
        }
        .cb-date-box.year { width: {{ $isA5 ? '36px' : '46px' }}; }
        .cb-party-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: 4px;
            margin-bottom: 8px;
        }
        .cb-party-row {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: {{ $isA5 ? '10px' : '12.5px' }};
            font-weight: 700;
        }
        .cb-party-label { min-width: {{ $isA5 ? '52px' : '64px' }}; color: {{ $accent }}; }
        .cb-party-val {
            flex: 1;
            min-height: {{ $isA5 ? '20px' : '24px' }};
            border: 1px solid #cbd5e1;
            border-left: 3px solid {{ $accent }};
            padding: 2px 8px;
            display: flex;
            align-items: center;
            background: #ffffff;
        }
        .cb-table-wrap {
            flex: 1;
            border: 1.5px solid {{ $accent }};
            display: flex;
            flex-direction: column;
        }
        .cb-table { width: 100%; border-collapse: collapse; font-size: {{ $isA5 ? '10px' : '12px' }}; }
        .cb-table thead th {
            background: {{ $accent }};
            color: #ffffff;
            padding: {{ $isA5 ? '5px 6px' : '7px 8px' }};
            font-weight: 800;
            border-right: 1px solid rgba(255,255,255,0.45);
            text-align: center;
        }
        .cb-table thead th:last-child { border-right: none; }
        .cb-table tbody td {
            padding: {{ $isA5 ? '4px 6px' : '5.5px 8px' }};
            border-bottom: 1px dashed #cbd5e1;
            border-right: 1px solid #cbd5e1;
            height: {{ $isA5 ? '19px' : '24px' }};
        }
        .cb-table tbody td:last-child { border-right: none; }
        .cb-total-row td {
            border-top: 1.5px solid {{ $accent }} !important;
            border-bottom: none !important;
            font-weight: 900;
        }
        .cb-footer {
            margin-top: 8px;
            padding-top: 6px;
        }
        .cb-inword-row {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: {{ $isA5 ? '10px' : '12px' }};
            font-weight: 700;
        }
        .cb-inword-box {
            flex: 1;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            padding: 3px 8px;
            min-height: {{ $isA5 ? '20px' : '24px' }};
            display: flex;
            align-items: center;
        }
        .cb-sign-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-top: {{ $isA5 ? '22px' : '34px' }};
            font-size: {{ $isA5 ? '10px' : '12px' }};
            font-weight: 700;
        }
        .cb-sign-box {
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
        <div class="cb-sheet">
            <div class="cb-banner">
                @if($branding['headerBismillah'])
                    <div class="cb-bismillah">Bismillahir Rahmanir Rahim</div>
                @endif

                <div class="cb-logo-box">
                    @if($branding['logoUrl'])
                        <img src="{{ $branding['logoUrl'] }}" alt="{{ $branding['shopName'] }}">
                    @else
                        <span>{{ $initials }}</span>
                    @endif
                </div>

                <div class="cb-header-center">
                    <div class="cb-shop-title">{{ $branding['shopName'] }}</div>
                    @if($branding['tagline'] !== '')
                        <div class="cb-tagline">{{ $branding['tagline'] }}</div>
                    @endif
                </div>

                <div class="cb-memo-pill">
                    <div>CASH</div>
                    <div>MEMO</div>
                </div>
            </div>

            <div class="cb-subbar">
                <div>
                    <div>{{ $branding['address'] }}</div>
                    <div>Cell: {{ $branding['phone'] }}</div>
                </div>
                <div style="display:flex;align-items:center;gap:6px;flex-shrink:0;">
                    <span style="font-size:{{ $isA5 ? '8.5px' : '10.5px' }};text-align:right;line-height:1.15;">Customer<br>Mobile No:</span>
                    <div class="cb-digit-grid">
                        @foreach($customerPhoneDigits as $digit)
                            <div class="cb-digit-cell">{{ $digit }}</div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="cb-body">
                <div class="cb-meta-row">
                    <div>No. <span style="font-family:'Courier New',monospace;font-size:{{ $isA5 ? '12px' : '15px' }};font-weight:900;margin-left:4px;">{{ $invoice->invoice_no }}</span></div>
                    <div>
                        Date:
                        <span class="cb-date-boxes">
                            <span class="cb-date-box">{{ $dateParts['day'] }}</span>
                            <span class="cb-date-box">{{ $dateParts['month'] }}</span>
                            <span class="cb-date-box year">{{ $dateParts['year'] }}</span>
                        </span>
                    </div>
                </div>

                @include('sales-invoices.templates.partials._order-reference')

                <div class="cb-party-grid">
                    <div class="cb-party-row">
                        <span class="cb-party-label">Name:</span>
                        <div class="cb-party-val">{{ $invoice->customer?->name ?? 'Walk-in Customer' }}</div>
                    </div>
                    <div class="cb-party-row">
                        <span class="cb-party-label">Address:</span>
                        <div class="cb-party-val">{{ $invoice->customer?->address ?? '—' }}</div>
                    </div>
                </div>

                <div class="cb-table-wrap">
                    <table class="cb-table">
                        <thead>
                            <tr>
                                <th style="width:{{ $isA5 ? '32px' : '44px' }};">Sl.No.</th>
                                <th>Description</th>
                                <th style="width:{{ $isA5 ? '40px' : '54px' }};">Qty.</th>
                                <th style="width:{{ $isA5 ? '60px' : '82px' }};">Rate</th>
                                <th style="width:{{ $isA5 ? '72px' : '102px' }};">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($itemRows as $index => $item)
                                <tr>
                                    <td style="text-align:center;font-weight:700;">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}.</td>
                                    <td style="font-weight:600;">
                                        {{ $item->unit?->displayName() ?? 'Unknown product' }}
                                        @if((float) $item->discount > 0)
                                            <span style="font-size:10px;color:#475569;">(Disc: ৳{{ number_format((float) $item->discount, 2) }})</span>
                                        @endif
                                    </td>
                                    <td style="text-align:center;font-weight:700;font-variant-numeric:tabular-nums;">{{ $item->quantity }}</td>
                                    <td style="text-align:right;font-variant-numeric:tabular-nums;">{{ number_format((float) $item->unit_price, 2) }}</td>
                                    <td style="text-align:right;font-weight:700;font-variant-numeric:tabular-nums;">{{ number_format((float) $item->subtotal, 2) }}</td>
                                </tr>
                            @endforeach

                            @if($cleanNote !== '')
                                <tr>
                                    <td></td>
                                    <td style="font-size:10.5px;color:#334155;">{{ $cleanNote }}</td>
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                </tr>
                            @endif

                            @for($i = 0; $i < $blankCount; $i++)
                                @php $rowNum = $itemRows->count() + ($cleanNote !== '' ? 1 : 0) + $i + 1; @endphp
                                <tr>
                                    <td style="text-align:center;color:#94a3b8;">{{ str_pad((string) $rowNum, 2, '0', STR_PAD_LEFT) }}.</td>
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                    <td></td>
                                </tr>
                            @endfor

                            <tr class="cb-total-row">
                                <td></td>
                                <td style="font-size:10.5px;font-weight:600;color:#475569;">{{ $branding['footerNote'] }}</td>
                                <td colspan="2" style="background:{{ $accent }};color:#ffffff;text-align:center;">TOTAL TAKA</td>
                                <td style="text-align:right;font-size:{{ $isA5 ? '11.5px' : '14px' }};font-variant-numeric:tabular-nums;">
                                    ৳{{ number_format((float) $invoice->grand_total, 2) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                @include('sales-invoices.templates.partials._erp-settlement-strip')

                <div class="cb-footer">
                    <div class="cb-inword-row">
                        <span>Taka in Word:</span>
                        <div class="cb-inword-box">{{ $amountInWords }}</div>
                    </div>
                    <div class="cb-sign-row">
                        <div class="cb-sign-box">Customer Sign</div>
                        <div class="cb-sign-box">{{ $branding['signatureFor'] }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @include('sales-invoices.templates.partials._autoprint')
</body>
</html>
