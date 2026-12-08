@php
    $isA5 = ($paperSize ?? 'a4') === 'a5';
    $isRealme = ($variant ?? 'tecno') === 'realme';

    $headerBg = $isRealme ? '#f5b81d' : '#0f3b8c';
    $headerText = $isRealme ? '#0f172a' : '#ffffff';
    $cornerBg = $isRealme ? '#1d4ed8' : '#f5b81d';
    $cornerText = $isRealme ? '#ffffff' : '#0f172a';
    $metaBg = $isRealme ? '#cfd8b6' : '#dccdb0';
    $tableHeadBg = $isRealme ? '#f5b81d' : '#1d4ed8';
    $tableHeadText = $isRealme ? '#0f172a' : '#ffffff';
    $takaCellBg = $isRealme ? '#f5b81d' : '#1d4ed8';
    $takaCellText = $isRealme ? '#0f172a' : '#ffffff';
    $colSlBg = $isRealme ? '#fbf6fa' : '#fcf1f8';
    $colDescBg = $isRealme ? '#fdf6fb' : '#f7fdf6';
    $colQtyBg = $isRealme ? '#fbf4fa' : '#fcf2f8';

    $minRows = $isA5 ? 12 : 16;
    $itemRows = $invoice->items->values();
    $blankCount = max(0, $minRows - $itemRows->count());
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $invoice->invoice_no }} - {{ $branding['shopName'] }}</title>
    @include('sales-invoices.templates.partials._paper-styles', ['paperSize' => $paperSize])
    <style>
        .cc-memo {
            display: flex;
            flex-direction: column;
            min-height: {{ $isA5 ? '205mm' : '290mm' }};
            background: #ffffff;
            position: relative;
        }
        .cc-top-banner {
            background: {{ $headerBg }};
            color: {{ $headerText }};
            position: relative;
            padding: {{ $isA5 ? '6px 12px 8px' : '9px 18px 11px' }};
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            overflow: hidden;
        }
        .cc-bismillah {
            position: absolute;
            top: 2px;
            left: 50%;
            transform: translateX(-50%);
            font-size: {{ $isA5 ? '8px' : '9.5px' }};
            font-weight: 600;
            letter-spacing: 0.04em;
            color: {{ $isRealme ? '#1e293b' : '#dbeafe' }};
            white-space: nowrap;
        }
        .cc-brand-box {
            width: {{ $isA5 ? '68px' : '92px' }};
            height: {{ $isA5 ? '40px' : '52px' }};
            border: 1.5px solid {{ $isRealme ? '#ffffff' : '#ffffff' }};
            border-radius: {{ $isRealme ? '6px' : '3px' }};
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            background: {{ $isRealme ? 'rgba(255,255,255,0.12)' : 'rgba(255,255,255,0.08)' }};
            flex-shrink: 0;
            margin-top: 6px;
            padding: 3px 5px;
            text-align: center;
        }
        .cc-brand-box img {
            max-width: 100%;
            max-height: 100%;
            object-fit: contain;
        }
        .cc-brand-title-wrap {
            flex: 1;
            text-align: center;
            padding-top: 8px;
        }
        .cc-store-name {
            font-size: {{ $isA5 ? '20px' : '29px' }};
            font-weight: 900;
            letter-spacing: 0.03em;
            line-height: 1.05;
            text-transform: uppercase;
            color: {{ $headerText }};
        }
        .cc-store-sub {
            font-size: {{ $isA5 ? '10.5px' : '13px' }};
            font-style: italic;
            font-weight: 700;
            margin-top: 2px;
            color: {{ $isRealme ? '#0f172a' : '#e2e8f0' }};
        }
        .cc-cash-corner {
            background: {{ $cornerBg }};
            color: {{ $cornerText }};
            padding: {{ $isA5 ? '8px 10px 8px 18px' : '10px 16px 10px 26px' }};
            margin: -12px -18px -12px 0;
            clip-path: polygon(18% 0%, 100% 0%, 100% 100%, 0% 100%);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            font-weight: 900;
            line-height: 1.05;
            min-width: {{ $isA5 ? '76px' : '108px' }};
            min-height: {{ $isA5 ? '56px' : '74px' }};
            font-size: {{ $isA5 ? '13px' : '17px' }};
            letter-spacing: 0.04em;
            text-transform: uppercase;
            flex-shrink: 0;
        }
        .cc-subbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            padding: {{ $isA5 ? '4px 10px' : '6px 16px' }};
            background: #ffffff;
            border-bottom: 2px solid #1e293b;
            font-size: {{ $isA5 ? '9px' : '11.5px' }};
            font-weight: 600;
        }
        .cc-address-block { line-height: 1.3; color: #0f172a; }
        .cc-mobile-boxes-wrap {
            display: flex;
            align-items: center;
            gap: 6px;
            flex-shrink: 0;
        }
        .cc-mobile-label {
            font-size: {{ $isA5 ? '8.5px' : '10.5px' }};
            font-weight: 700;
            line-height: 1.15;
            text-align: right;
            color: #0f172a;
        }
        .cc-digit-grid {
            display: inline-flex;
            border: 1px solid #334155;
            background: #ffffff;
        }
        .cc-digit-cell {
            width: {{ $isA5 ? '12px' : '16px' }};
            height: {{ $isA5 ? '17px' : '22px' }};
            border-right: 1px solid #334155;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: {{ $isA5 ? '9.5px' : '11.5px' }};
            font-weight: 700;
            font-family: 'Courier New', monospace;
            color: #0f172a;
        }
        .cc-digit-cell:last-child { border-right: none; }

        .cc-body-shell {
            flex: 1;
            display: flex;
            flex-direction: column;
            background: {{ $metaBg }};
            padding: {{ $isA5 ? '6px 12px 10px' : '10px 18px 14px' }};
            position: relative;
        }
        .cc-side-ribbon-left,
        .cc-side-ribbon-right {
            position: absolute;
            top: 90px;
            bottom: 40px;
            width: {{ $isA5 ? '8px' : '12px' }};
            background: repeating-linear-gradient(
                135deg,
                rgba(16, 185, 129, 0.25) 0px,
                rgba(16, 185, 129, 0.25) 14px,
                rgba(59, 130, 246, 0.25) 14px,
                rgba(59, 130, 246, 0.25) 28px
            );
            pointer-events: none;
        }
        .cc-side-ribbon-left { left: 0; }
        .cc-side-ribbon-right { right: 0; }

        .cc-meta-top {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: {{ $isA5 ? '4px' : '6px' }};
            font-size: {{ $isA5 ? '10.5px' : '13px' }};
        }
        .cc-inv-no {
            font-weight: 700;
            font-style: italic;
        }
        .cc-inv-stamp {
            font-family: 'Courier New', monospace;
            font-weight: 900;
            font-style: normal;
            font-size: {{ $isA5 ? '12px' : '15px' }};
            margin-left: 6px;
            color: #0f172a;
        }
        .cc-date-wrap {
            display: flex;
            align-items: center;
            gap: 5px;
            font-weight: 700;
            font-style: italic;
        }
        .cc-date-boxes { display: inline-flex; gap: 3px; }
        .cc-date-box {
            width: {{ $isA5 ? '26px' : '34px' }};
            height: {{ $isA5 ? '18px' : '23px' }};
            border: 1px solid #334155;
            background: #f4f7e8;
            display: flex;
            align-items: center;
            justify-content: center;
            font-style: normal;
            font-size: {{ $isA5 ? '10px' : '12px' }};
            font-weight: 700;
        }
        .cc-date-box.year { width: {{ $isA5 ? '36px' : '46px' }}; }

        .cc-field-row {
            display: flex;
            align-items: center;
            gap: 6px;
            margin-bottom: {{ $isA5 ? '4px' : '6px' }};
            font-size: {{ $isA5 ? '10.5px' : '13px' }};
            font-weight: 600;
        }
        .cc-field-box {
            flex: 1;
            min-height: {{ $isA5 ? '20px' : '25px' }};
            border: 1px solid #334155;
            background: #f5f9eb;
            padding: 2px 8px;
            display: flex;
            align-items: center;
            font-weight: 700;
            color: #0f172a;
        }

        .cc-table-wrap {
            flex: 1;
            display: flex;
            flex-direction: column;
            border: 1.5px solid #0f172a;
            background: #ffffff;
            margin-top: 2px;
        }
        .cc-table {
            width: 100%;
            border-collapse: collapse;
            font-size: {{ $isA5 ? '10px' : '12px' }};
        }
        .cc-table thead th {
            background: {{ $tableHeadBg }};
            color: {{ $tableHeadText }};
            padding: {{ $isA5 ? '4px 6px' : '6px 8px' }};
            font-weight: 800;
            border-bottom: 1.5px solid #0f172a;
            border-right: 1px solid #0f172a;
            text-align: center;
        }
        .cc-table thead th:last-child { border-right: none; }
        .cc-table tbody td {
            padding: {{ $isA5 ? '3.5px 6px' : '5px 8px' }};
            border-bottom: 1px dashed #64748b;
            border-right: 1px solid #334155;
            height: {{ $isA5 ? '18px' : '22px' }};
            vertical-align: middle;
        }
        .cc-table tbody td:last-child { border-right: none; }
        .cc-table tbody tr:last-child td { border-bottom: none; }
        .cc-col-sl { width: {{ $isA5 ? '30px' : '42px' }}; text-align: center; font-weight: 700; background: {{ $colSlBg }}; }
        .cc-col-desc { background: {{ $colDescBg }}; font-weight: 600; }
        .cc-col-rate { width: {{ $isA5 ? '58px' : '82px' }}; text-align: right; font-variant-numeric: tabular-nums; }
        .cc-col-qty { width: {{ $isA5 ? '38px' : '52px' }}; text-align: center; font-weight: 700; background: {{ $colQtyBg }}; font-variant-numeric: tabular-nums; }
        .cc-col-amt { width: {{ $isA5 ? '72px' : '102px' }}; text-align: right; font-weight: 700; font-variant-numeric: tabular-nums; }

        .cc-total-row td {
            border-top: 1.5px solid #0f172a !important;
            border-bottom: none !important;
            height: {{ $isA5 ? '22px' : '28px' }} !important;
            padding: 4px 8px !important;
        }
        .cc-taka-cell {
            background: {{ $takaCellBg }} !important;
            color: {{ $takaCellText }} !important;
            font-weight: 900;
            text-align: center;
            letter-spacing: 0.04em;
        }

        .cc-footer {
            margin-top: {{ $isA5 ? '6px' : '10px' }};
            background: linear-gradient(135deg, rgba(16,185,129,0.18) 0%, rgba(255,255,255,0.8) 50%, {{ $isRealme ? 'rgba(245,184,29,0.28)' : 'rgba(15,59,140,0.18)' }} 100%);
            padding: {{ $isA5 ? '4px 4px 6px' : '6px 6px 8px' }};
            border-radius: 4px;
        }
        .cc-inword-row {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: {{ $isA5 ? '10px' : '12px' }};
            font-weight: 700;
        }
        .cc-inword-box {
            flex: 1;
            min-height: {{ $isA5 ? '19px' : '24px' }};
            border: 1px solid #334155;
            background: #fdf6fb;
            padding: 2px 8px;
            display: flex;
            align-items: center;
            font-weight: 700;
            color: #0f172a;
        }
        .cc-sign-row {
            display: flex;
            justify-content: space-between;
            align-items: flex-end;
            margin-top: {{ $isA5 ? '22px' : '34px' }};
            padding: 0 10px;
            font-size: {{ $isA5 ? '10px' : '12px' }};
            font-weight: 700;
        }
        .cc-sign-item {
            min-width: {{ $isA5 ? '110px' : '150px' }};
            text-align: center;
            border-top: 1px dashed #0f172a;
            padding-top: 3px;
        }
    </style>
</head>
<body>
    @include('sales-invoices.templates.partials._action-bar')

    <div class="paper-sheet">
        <div class="cc-memo">
            <div class="cc-top-banner">
                @if($branding['headerBismillah'])
                    <div class="cc-bismillah">Bismillahir Rahmanir Rahim</div>
                @endif

                <div class="cc-brand-box">
                    @if($branding['logoUrl'])
                        <img src="{{ $branding['logoUrl'] }}" alt="{{ $branding['shopName'] }}">
                    @elseif($isRealme)
                        <div style="font-size:{{ $isA5 ? '13px' : '16px' }};font-weight:900;letter-spacing:-0.02em;line-height:1;">realme</div>
                        <div style="font-size:{{ $isA5 ? '7.5px' : '9px' }};font-weight:700;margin-top:2px;">Make it real</div>
                    @else
                        <div style="font-size:{{ $isA5 ? '11px' : '14px' }};font-weight:900;letter-spacing:0.06em;line-height:1;">TECNO</div>
                        <div style="font-size:{{ $isA5 ? '7px' : '8.5px' }};font-weight:600;align-self:flex-end;">Mobile</div>
                    @endif
                </div>

                <div class="cc-brand-title-wrap">
                    <div class="cc-store-name">{{ $branding['shopName'] }}</div>
                    <div class="cc-store-sub">{{ $branding['tagline'] }}</div>
                </div>

                <div class="cc-cash-corner">
                    <span>CASH</span>
                    <span>MEMO</span>
                </div>
            </div>

            <div class="cc-subbar">
                <div class="cc-address-block">
                    <div>{{ $branding['address'] }}</div>
                    <div>Cell: {{ $branding['phone'] }}</div>
                </div>
                <div class="cc-mobile-boxes-wrap">
                    <div class="cc-mobile-label">Customer<br>Mobile No:</div>
                    <div class="cc-digit-grid">
                        @foreach($customerPhoneDigits as $digit)
                            <div class="cc-digit-cell">{{ $digit }}</div>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="cc-body-shell">
                <div class="cc-side-ribbon-left"></div>
                <div class="cc-side-ribbon-right"></div>

                <div class="cc-meta-top">
                    <div class="cc-inv-no">
                        No. <span class="cc-inv-stamp">{{ $invoice->invoice_no }}</span>
                    </div>
                    <div class="cc-date-wrap">
                        <span>Date:</span>
                        <div class="cc-date-boxes">
                            <div class="cc-date-box">{{ $dateParts['day'] }}</div>
                            <div class="cc-date-box">{{ $dateParts['month'] }}</div>
                            <div class="cc-date-box year">{{ $dateParts['year'] }}</div>
                        </div>
                    </div>
                </div>

                @include('sales-invoices.templates.partials._order-reference')

                <div class="cc-field-row">
                    <span>Name:</span>
                    <div class="cc-field-box">{{ $invoice->customer?->name ?? 'Walk-in Customer' }}</div>
                </div>

                <div class="cc-field-row">
                    <span>Address:</span>
                    <div class="cc-field-box" style="{{ $isRealme ? 'max-width:58%;' : '' }}">{{ $invoice->customer?->address ?? '—' }}</div>
                </div>

                <div class="cc-table-wrap">
                    <table class="cc-table">
                        <thead>
                            <tr>
                                <th style="width:{{ $isA5 ? '30px' : '42px' }};">Sl.No.</th>
                                <th>Description</th>
                                <th style="width:{{ $isA5 ? '58px' : '82px' }};">Rate</th>
                                <th style="width:{{ $isA5 ? '38px' : '52px' }};">Qty.</th>
                                <th style="width:{{ $isA5 ? '72px' : '102px' }};">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($itemRows as $index => $item)
                                <tr>
                                    <td class="cc-col-sl">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}.</td>
                                    <td class="cc-col-desc">
                                        {{ $item->unit?->displayName() ?? 'Unknown product' }}
                                        @if((float) $item->discount > 0)
                                            <span style="font-size:10px;color:#475569;">(Disc: ৳{{ number_format((float) $item->discount, 2) }})</span>
                                        @endif
                                    </td>
                                    <td class="cc-col-rate">{{ number_format((float) $item->unit_price, 2) }}</td>
                                    <td class="cc-col-qty">{{ $item->quantity }}</td>
                                    <td class="cc-col-amt">{{ number_format((float) $item->subtotal, 2) }}</td>
                                </tr>
                            @endforeach

                            @if($cleanNote !== '')
                                <tr>
                                    <td class="cc-col-sl"></td>
                                    <td class="cc-col-desc" style="font-size:10.5px;color:#334155;">{{ $cleanNote }}</td>
                                    <td class="cc-col-rate"></td>
                                    <td class="cc-col-qty"></td>
                                    <td class="cc-col-amt"></td>
                                </tr>
                            @endif

                            @for($i = 0; $i < max(0, $blankCount - ($cleanNote !== '' ? 1 : 0)); $i++)
                                @php $rowNum = $itemRows->count() + ($cleanNote !== '' ? 1 : 0) + $i + 1; @endphp
                                <tr>
                                    <td class="cc-col-sl">{{ str_pad((string) $rowNum, 2, '0', STR_PAD_LEFT) }}.</td>
                                    <td class="cc-col-desc"></td>
                                    <td class="cc-col-rate"></td>
                                    <td class="cc-col-qty"></td>
                                    <td class="cc-col-amt"></td>
                                </tr>
                            @endfor

                            <tr class="cc-total-row">
                                <td class="cc-col-sl"></td>
                                <td class="cc-col-desc" style="font-size:10.5px;color:#475569;">
                                    @if($branding['footerNote'] !== '')
                                        {{ $branding['footerNote'] }}
                                    @endif
                                </td>
                                <td class="cc-col-rate"></td>
                                <td class="cc-col-qty cc-taka-cell">TAKA</td>
                                <td class="cc-col-amt" style="font-size:{{ $isA5 ? '11.5px' : '14px' }};font-weight:900;">
                                    ৳{{ number_format((float) $invoice->grand_total, 2) }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                @include('sales-invoices.templates.partials._erp-settlement-strip')

                <div class="cc-footer">
                    <div class="cc-inword-row">
                        <span>Taka in Word:</span>
                        <div class="cc-inword-box">{{ $amountInWords }}</div>
                    </div>
                    <div class="cc-sign-row">
                        <div class="cc-sign-item">Customer Sign</div>
                        <div class="cc-sign-item">{{ $branding['signatureFor'] }}</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @include('sales-invoices.templates.partials._autoprint')
</body>
</html>
