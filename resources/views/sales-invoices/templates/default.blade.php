@php
    $isA5 = ($paperSize ?? 'a4') === 'a5';
    $accent = $branding['accentColor'] ?? '#1e3a8a';
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $invoice->invoice_no }} - Sales Invoice</title>
    @include('sales-invoices.templates.partials._paper-styles', ['paperSize' => $paperSize])
    <style>
        .def-sheet {
            padding: {{ $isA5 ? '16px 18px' : '28px 34px' }};
            font-size: {{ $isA5 ? '10.5px' : '12px' }};
            line-height: 1.45;
        }
        .def-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            padding-bottom: 14px;
            border-bottom: 2px solid {{ $accent }};
            margin-bottom: 14px;
            gap: 14px;
        }
        .def-identity { display: flex; align-items: center; gap: 12px; }
        .def-logo {
            width: {{ $isA5 ? '42px' : '52px' }};
            height: {{ $isA5 ? '42px' : '52px' }};
            border-radius: 10px;
            object-fit: contain;
            border: 1px solid #e2e8f0;
            padding: 2px;
            background: #ffffff;
            flex-shrink: 0;
        }
        .def-identity h1 { font-size: {{ $isA5 ? '15px' : '18px' }}; font-weight: 800; color: #0f172a; }
        .def-tagline { font-size: 10px; font-weight: 700; color: {{ $accent }}; text-transform: uppercase; letter-spacing: 0.05em; margin-top: 2px; }
        .def-contact { font-size: 10.5px; color: #64748b; margin-top: 2px; }
        .def-doc-meta { text-align: right; border-left: 1px solid #e2e8f0; padding-left: 14px; }
        .def-doc-title { font-size: {{ $isA5 ? '13px' : '16px' }}; font-weight: 800; color: {{ $accent }}; text-transform: uppercase; }
        .def-doc-detail { font-size: 10.5px; color: #64748b; margin-top: 2px; }
        .def-doc-detail strong { color: #0f172a; }
        .def-party {
            display: flex; justify-content: space-between; gap: 12px;
            background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px;
            padding: 10px 14px; margin-bottom: 14px;
        }
        .def-party .label { font-size: 9.5px; font-weight: 700; text-transform: uppercase; color: #64748b; }
        .def-party .value { font-size: 12.5px; font-weight: 700; color: #0f172a; margin-top: 2px; }
        .def-party .sub { font-size: 10.5px; color: #64748b; }
        .def-table { width: 100%; border-collapse: collapse; font-size: {{ $isA5 ? '10px' : '11.5px' }}; }
        .def-table thead th {
            background: #1e293b; color: #ffffff; padding: 8px 10px; text-align: left;
            font-size: 10px; text-transform: uppercase; border: 1px solid #1e293b;
        }
        .def-table tbody td { padding: 7px 10px; border: 1px solid #e2e8f0; color: #334155; }
        .def-totals { display: flex; justify-content: flex-end; margin-top: 14px; }
        .def-totals table { width: 260px; border-collapse: collapse; }
        .def-totals td { padding: 4px 8px; font-size: 11.5px; }
        .def-totals .grand td { border-top: 2px solid {{ $accent }}; font-weight: 800; font-size: 13px; color: {{ $accent }}; padding-top: 7px; }
        .def-signs { display: flex; justify-content: space-between; gap: 30px; margin-top: 40px; }
        .def-sign { flex: 1; text-align: center; }
        .def-sign .line { border-top: 1px dashed #94a3b8; margin-bottom: 5px; }
        .def-sign .cap { font-size: 10px; font-weight: 700; text-transform: uppercase; }
    </style>
</head>
<body>
    @include('sales-invoices.templates.partials._action-bar')

    <div class="paper-sheet">
        <div class="def-sheet">
            <div class="def-header">
                <div class="def-identity">
                    <img src="{{ $branding['logoUrl'] ?? asset('cmc2-logo.jpeg') }}" alt="{{ $branding['shopName'] }}" class="def-logo" onerror="this.onerror=null;this.src='{{ asset('images/logo.svg') }}'">
                    <div>
                        <h1>{{ $branding['shopName'] }}</h1>
                        <div class="def-tagline">{{ $branding['tagline'] }}</div>
                        <div class="def-contact">{{ $branding['address'] }} &middot; {{ $branding['phone'] }}</div>
                    </div>
                </div>
                <div class="def-doc-meta">
                    <div class="def-doc-title">Sales Invoice</div>
                    <div class="def-doc-detail">Invoice No: <strong>{{ $invoice->invoice_no }}</strong></div>
                    <div class="def-doc-detail">Date: <strong>{{ $invoice->invoice_date->format('d/m/Y h:i A') }}</strong></div>
                    <div class="def-doc-detail">Status: <strong>{{ $invoice->status->label() }}</strong></div>
                    <div class="def-doc-detail">Branch: <strong>{{ $branding['shopName'] }}</strong></div>
                    @if($invoice->salesOrder?->expected_date)
                        <div class="def-doc-detail">Expected: <strong>{{ $invoice->salesOrder->expected_date->format('d/m/Y') }}</strong></div>
                    @endif
                    @include('sales-invoices.templates.partials._order-reference')
                </div>
            </div>

            <div class="def-party">
                <div>
                    <div class="label">Billed To</div>
                    <div class="value">{{ $invoice->customer?->name ?? 'Walk-in Customer' }}</div>
                    <div class="sub">{{ $invoice->customer?->address ?? '' }}</div>
                    <div class="sub">{{ $invoice->customer?->mobile ?? '' }}</div>
                </div>
                <div>
                    <div class="label">Payment Status</div>
                    <div class="value">{{ $invoice->payment_status->label() }}</div>
                    <div class="sub">Due: ৳{{ number_format((float) $invoice->payment_due, 2) }}</div>
                </div>
            </div>

            <table class="def-table">
                <thead>
                    <tr>
                        <th style="text-align:center;width:36px;">#</th>
                        <th>Product</th>
                        <th style="text-align:center;width:64px;">Qty</th>
                        <th style="text-align:right;width:96px;">Rate</th>
                        <th style="text-align:right;width:96px;">Discount</th>
                        <th style="text-align:right;width:106px;">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($invoice->items as $index => $item)
                        <tr>
                            <td style="text-align:center;">{{ $index + 1 }}</td>
                            <td>
                                <strong>{{ $item->unit?->displayName() ?? 'Unknown product' }}</strong>
                                @if($item->unit?->unit)
                                    <span style="color:#64748b;">({{ $item->unit->unit }})</span>
                                @endif
                            </td>
                            <td style="text-align:center;">{{ $item->quantity }}</td>
                            <td style="text-align:right;">৳{{ number_format((float) $item->unit_price, 2) }}</td>
                            <td style="text-align:right;">৳{{ number_format((float) $item->discount, 2) }}</td>
                            <td style="text-align:right;"><strong>৳{{ number_format((float) $item->subtotal, 2) }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="def-totals">
                <table>
                    <tr><td>Subtotal</td><td style="text-align:right;">৳{{ number_format((float) $invoice->subtotal, 2) }}</td></tr>
                    <tr><td>Discount</td><td style="text-align:right;">৳{{ number_format((float) $invoice->discount_amount, 2) }}</td></tr>
                    <tr><td>Tax ({{ $invoice->tax_rate }}%)</td><td style="text-align:right;">৳{{ number_format((float) $invoice->tax_amount, 2) }}</td></tr>
                    @if((float) $invoice->credit_amount > 0)
                        <tr><td>Return Credits</td><td style="text-align:right;">−৳{{ number_format((float) $invoice->credit_amount, 2) }}</td></tr>
                    @endif
                    <tr class="grand"><td>Grand Total</td><td style="text-align:right;">৳{{ number_format((float) $invoice->grand_total, 2) }}</td></tr>
                    <tr><td style="color:#15803d;font-weight:700;">Paid</td><td style="text-align:right;color:#15803d;font-weight:700;">৳{{ number_format((float) $invoice->paid_amount, 2) }}</td></tr>
                    <tr><td style="color:#b91c1c;font-weight:700;">Due</td><td style="text-align:right;color:#b91c1c;font-weight:700;">৳{{ number_format((float) $invoice->payment_due, 2) }}</td></tr>
                </table>
            </div>

            <div style="margin-top:10px;font-size:11px;"><strong>In Words:</strong> {{ $amountInWords }}</div>

            @if($cleanNote !== '')
                <div style="margin-top:8px;font-size:10.5px;color:#475569;"><strong>Note:</strong> {{ $cleanNote }}</div>
            @endif

            <div class="def-signs">
                <div class="def-sign"><div class="line"></div><div class="cap">Prepared By</div></div>
                <div class="def-sign"><div class="line"></div><div class="cap">{{ $branding['signatureFor'] }}</div></div>
                <div class="def-sign"><div class="line"></div><div class="cap">Customer Signature</div></div>
            </div>
        </div>
    </div>

    @include('sales-invoices.templates.partials._autoprint')
</body>
</html>
