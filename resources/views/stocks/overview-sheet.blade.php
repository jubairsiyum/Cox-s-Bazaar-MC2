<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $selectedBrandName ? $selectedBrandName . ' — ' : '' }}Stock Overview Sheet ({{ \Illuminate\Support\Carbon::parse($reportDate)->format('d-m-Y') }})</title>
    <style>
        :root {
            --ink: #0f172a;
            --muted: #475569;
            --border: #1e293b;
            --surface: #ffffff;
            --bg: #f1f5f9;
            --head-bg: #f8fafc;
            --subtotal-bg: #f1f5f9;
            --total-bg: #e2e8f0;
            --brand: #2563eb;
            --danger: #b91c1c;
            --success: #047857;
        }

        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            padding: 0;
            background: var(--bg);
            color: var(--ink);
            font-family: 'Segoe UI', -apple-system, BlinkMacSystemFont, Roboto, Helvetica, Arial, sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        /* Screen Toolbar (Hidden on Print) */
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 20;
            background: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            padding: 12px 20px;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06);
        }

        .toolbar-group {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 10px;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border-radius: 10px;
            padding: 8px 14px;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: var(--ink);
            transition: all 0.15s ease;
        }

        .btn:hover {
            background: #f8fafc;
            border-color: #94a3b8;
        }

        .btn-primary {
            background: var(--brand);
            border-color: var(--brand);
            color: #ffffff;
        }

        .btn-primary:hover {
            background: #1d4ed8;
            border-color: #1d4ed8;
        }

        .filter-input {
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            padding: 7px 12px;
            font-size: 13px;
            font-weight: 600;
            color: var(--ink);
            background: #ffffff;
        }

        .toggle-label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            font-weight: 600;
            color: var(--muted);
            cursor: pointer;
            user-select: none;
        }

        .toggle-label input {
            width: 15px;
            height: 15px;
            accent-color: var(--brand);
            cursor: pointer;
        }

        /* Printable A4 Portrait Sheet */
        .page-wrap {
            padding: 20px 16px 40px;
        }

        .sheet {
            width: 100%;
            max-width: 210mm;
            margin: 0 auto;
            background: var(--surface);
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            padding: 10mm 9mm;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.08);
        }

        .sheet-header {
            text-align: center;
            margin-bottom: 10px;
        }

        .company-name {
            margin: 0;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            color: var(--muted);
        }

        .sheet-title {
            margin: 2px 0;
            font-size: 20px;
            font-weight: 800;
            letter-spacing: -0.01em;
            color: var(--ink);
        }

        .sheet-meta {
            margin: 0;
            font-size: 12.5px;
            font-weight: 600;
            color: #334155;
        }

        .summary-bar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 10px;
            margin: 8px 0 10px;
            padding: 6px 10px;
            border: 1px solid var(--border);
            background: var(--head-bg);
            font-size: 11.5px;
            font-weight: 600;
        }

        .summary-bar strong {
            color: var(--ink);
            font-weight: 800;
            font-variant-numeric: tabular-nums;
        }

        /* Crisp Spreadsheet Table */
        table.stock-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: auto;
            font-size: 11.5px;
        }

        table.stock-table thead {
            display: table-header-group;
        }

        table.stock-table tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }

        table.stock-table th,
        table.stock-table td {
            border: 1px solid var(--border);
            padding: 4px 6px;
            vertical-align: middle;
        }

        table.stock-table thead th {
            background: var(--head-bg);
            font-size: 11px;
            font-weight: 800;
            text-align: center;
            color: var(--ink);
            white-space: nowrap;
        }

        table.stock-table td.brand-cell {
            width: 38px;
            text-align: center;
            font-weight: 800;
            font-size: 12.5px;
            letter-spacing: 0.03em;
            background: #ffffff;
            color: var(--ink);
            padding: 6px 3px;
        }

        .brand-vertical {
            writing-mode: vertical-rl;
            transform: rotate(180deg);
            display: inline-block;
            white-space: nowrap;
        }

        table.stock-table td.col-product {
            text-align: left;
            font-weight: 600;
            color: var(--ink);
        }

        .product-variant {
            font-weight: 500;
            color: var(--muted);
            font-size: 11px;
        }

        table.stock-table td.col-center {
            text-align: center;
            color: #1e293b;
        }

        table.stock-table td.col-qty {
            text-align: center;
            font-weight: 600;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        table.stock-table td.col-received {
            text-align: center;
            font-weight: 700;
            color: var(--success);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        table.stock-table td.col-issued {
            text-align: center;
            font-weight: 700;
            color: var(--danger);
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        table.stock-table td.col-closing {
            text-align: center;
            font-weight: 800;
            color: var(--ink);
            background: #f8fafc;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        table.stock-table td.col-num {
            text-align: right;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        table.stock-table td.col-note {
            min-width: 78px;
            color: var(--muted);
            font-size: 10.5px;
        }

        table.stock-table tr.brand-subtotal td {
            background: var(--subtotal-bg);
            font-weight: 700;
            font-size: 11px;
        }

        table.stock-table tfoot td {
            background: var(--total-bg);
            font-weight: 800;
            font-size: 12px;
            padding: 6px 6px;
            border-top: 2px solid var(--border);
        }

        .empty-state {
            border: 1px solid var(--border);
            padding: 32px 16px;
            text-align: center;
            color: var(--muted);
            font-size: 13px;
        }

        /* Signature & Audit Footer */
        .sheet-footer {
            margin-top: 24px;
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 28px;
            page-break-inside: avoid;
        }

        .sig-box {
            text-align: center;
            font-size: 11px;
            color: var(--muted);
        }

        .sig-line {
            border-top: 1px solid var(--border);
            margin-bottom: 4px;
            padding-top: 4px;
            font-weight: 700;
            color: var(--ink);
        }

        .print-stamp {
            margin-top: 12px;
            display: flex;
            justify-content: space-between;
            font-size: 10px;
            color: var(--muted);
            border-top: 1px dashed #cbd5e1;
            padding-top: 5px;
        }

        @page {
            size: A4 portrait;
            margin: 10mm;
        }

        @media print {
            body {
                background: #ffffff;
            }

            .no-print {
                display: none !important;
            }

            .page-wrap {
                padding: 0;
            }

            .sheet {
                max-width: none;
                border: none;
                border-radius: 0;
                box-shadow: none;
                padding: 0;
                margin: 0;
            }

            table.stock-table thead th,
            table.stock-table td.col-closing,
            table.stock-table tr.brand-subtotal td,
            table.stock-table tfoot td,
            .summary-bar {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
        }
    </style>
</head>
<body>
    {{-- Screen Controls (Never Printed) --}}
    <div class="toolbar no-print">
        <div class="toolbar-group">
            <a href="{{ route('stocks.index', array_filter(request()->only(['search', 'brand_id', 'category_id', 'stock_status', 'branch', 'location_id']))) }}" class="btn">
                <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                <span>Back to Stocks</span>
            </a>

            <form method="GET" action="{{ route('stocks.overview-sheet') }}" class="toolbar-group" id="sheetFilterForm">
                @foreach(['search', 'category_id', 'stock_status'] as $preserveKey)
                    @if(request()->filled($preserveKey))
                        <input type="hidden" name="{{ $preserveKey }}" value="{{ request($preserveKey) }}">
                    @endif
                @endforeach

                <input type="date"
                       name="date"
                       value="{{ $reportDate }}"
                       max="{{ today()->toDateString() }}"
                       class="filter-input"
                       onchange="document.getElementById('sheetFilterForm').submit()"
                       aria-label="Report Date">

                @if($canSelectBranch ?? false)
                    <select name="branch" class="filter-input" onchange="document.getElementById('sheetFilterForm').submit()" aria-label="Filter by Branch">
                        <option value="all" @selected(($selectedBranchId ?? null) === null)>All Branches</option>
                        @foreach($locations as $loc)
                            <option value="{{ $loc->id }}" @selected((string) ($selectedBranchId ?? '') === (string) $loc->id)>
                                {{ $loc->name }}
                            </option>
                        @endforeach
                    </select>
                @endif

                <select name="brand_id" class="filter-input" onchange="document.getElementById('sheetFilterForm').submit()" aria-label="Filter by Brand">
                    <option value="">All Brands</option>
                    @foreach($brands as $brand)
                        <option value="{{ $brand->id }}" @selected((string) request('brand_id') === (string) $brand->id)>
                            {{ $brand->name }}
                        </option>
                    @endforeach
                </select>

                <label class="toggle-label">
                    <input type="checkbox"
                           name="include_zero"
                           value="1"
                           @checked($includeZero)
                           onchange="document.getElementById('sheetFilterForm').submit()">
                    <span>Include zero-stock items</span>
                </label>
            </form>
        </div>

        <div class="toolbar-group">
            <button type="button" onclick="window.print()" class="btn btn-primary">
                <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z" />
                </svg>
                <span>Print Stock Sheet</span>
            </button>
        </div>
    </div>

    {{-- Printable A4 Landscape Sheet --}}
    <div class="page-wrap">
        <div class="sheet">
            <div class="sheet-header">
                <p class="company-name">{{ config('app.name', "Cox's Bazaar Mobile Center") }}</p>
                <h1 class="sheet-title">
                    {{ $selectedBrandName ? $selectedBrandName . ' Stock Overview Sheet' : 'Stock Overview Sheet' }}
                </h1>
                <p class="sheet-meta">
                    Date: {{ \Illuminate\Support\Carbon::parse($reportDate)->format('d-m-Y') }}
                    &nbsp;|&nbsp;
                    Scope: {{ $scopeLabel }}
                    &nbsp;|&nbsp;
                    {{ $includeZero ? 'All Products (Incl. Zero Stock)' : 'Available & Active Inventory' }}
                </p>
            </div>

            <div class="summary-bar">
                <span>Models / SKUs: <strong>{{ number_format($totalSkus) }}</strong></span>
                <span>Opening: <strong>{{ number_format($grandOpeningQty) }}</strong></span>
                <span>Received: <strong>{{ number_format($grandReceivedQty) }}</strong></span>
                <span>Total: <strong>{{ number_format($grandTotalAvailableQty) }}</strong></span>
                <span>Issued: <strong>{{ number_format($grandIssuedQty) }}</strong></span>
                <span>Balance: <strong>{{ number_format($grandClosingQty) }}</strong></span>
                <span>Total Value: <strong>&#2547; {{ number_format($grandTotalValue, 2) }}</strong></span>
            </div>

            @if($groupedByBrand->isEmpty())
                <div class="empty-state">
                    No inventory products matched the selected date and scope.
                </div>
            @else
                <table class="stock-table">
                    <thead>
                        <tr>
                            <th style="width: 38px;">Brand</th>
                            <th style="text-align: left;">Product Name</th>
                            <th style="width: 64px;">Opening</th>
                            <th style="width: 64px;">Received</th>
                            <th style="width: 58px;">Total</th>
                            <th style="width: 58px;">Issued</th>
                            <th style="width: 64px;">Balance</th>
                            <th style="width: 108px; text-align: right;">Total Value (&#2547;)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($groupedByBrand as $group)
                            @php
                                $rowCount = $group['rows']->count();
                                $useVertical = $rowCount >= 3;
                            @endphp
                            @foreach($group['rows'] as $rowIndex => $row)
                                @php
                                    $variantParts = array_values(array_filter([
                                        $row['variant'] !== '—' ? $row['variant'] : null,
                                        $row['color'] !== '—' ? $row['color'] : null,
                                    ]));
                                @endphp
                                <tr>
                                    @if($rowIndex === 0)
                                        <td class="brand-cell" rowspan="{{ $rowCount }}">
                                            <span class="{{ $useVertical ? 'brand-vertical' : '' }}">{{ $group['brand'] }}</span>
                                        </td>
                                    @endif
                                    <td class="col-product">
                                        {{ $row['product_name'] }}@if($variantParts !== []) <span class="product-variant">({{ implode(' · ', $variantParts) }})</span>@endif
                                    </td>
                                    <td class="col-qty">{{ number_format($row['opening_qty']) }}</td>
                                    <td class="col-received">{{ $row['received_qty'] > 0 ? number_format($row['received_qty']) : '' }}</td>
                                    <td class="col-qty">{{ number_format($row['total_qty']) }}</td>
                                    <td class="col-issued">{{ $row['issued_qty'] > 0 ? number_format($row['issued_qty']) : '' }}</td>
                                    <td class="col-closing">{{ number_format($row['closing_qty']) }}</td>
                                    <td class="col-num" style="font-weight: 700;">{{ number_format($row['stock_value'], 2) }}</td>
                                </tr>
                            @endforeach

                            @if($groupedByBrand->count() > 1)
                                <tr class="brand-subtotal">
                                    <td colspan="2" style="text-align: right;">Subtotal — {{ $group['brand'] }} ({{ $rowCount }} {{ \Illuminate\Support\Str::plural('item', $rowCount) }})</td>
                                    <td class="col-qty">{{ number_format($group['opening_qty']) }}</td>
                                    <td class="col-received">{{ $group['received_qty'] > 0 ? number_format($group['received_qty']) : '0' }}</td>
                                    <td class="col-qty">{{ number_format($group['total_qty']) }}</td>
                                    <td class="col-issued">{{ $group['issued_qty'] > 0 ? number_format($group['issued_qty']) : '0' }}</td>
                                    <td class="col-closing">{{ number_format($group['closing_qty']) }}</td>
                                    <td class="col-num">{{ number_format($group['total_value'], 2) }}</td>
                                </tr>
                            @endif
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="2" style="text-align: left;">TOTAL ({{ number_format($totalSkus) }} {{ \Illuminate\Support\Str::plural('Product', $totalSkus) }})</td>
                            <td class="col-qty">{{ number_format($grandOpeningQty) }}</td>
                            <td class="col-qty">{{ number_format($grandReceivedQty) }}</td>
                            <td class="col-qty">{{ number_format($grandTotalAvailableQty) }}</td>
                            <td class="col-qty">{{ number_format($grandIssuedQty) }}</td>
                            <td class="col-qty">{{ number_format($grandClosingQty) }}</td>
                            <td class="col-num">&#2547; {{ number_format($grandTotalValue, 2) }}</td>
                        </tr>
                    </tfoot>
                </table>
            @endif

            <div class="sheet-footer">
                <div class="sig-box">
                    <div class="sig-line">Prepared By</div>
                    <span>{{ $generatedBy }}</span>
                </div>
                <div class="sig-box">
                    <div class="sig-line">Verified By</div>
                    <span>Inventory / Store In-Charge</span>
                </div>
                <div class="sig-box">
                    <div class="sig-line">Authorized Signature</div>
                    <span>Management</span>
                </div>
            </div>

            <div class="print-stamp">
                <span>Generated on {{ $generatedAt->format('d M Y, h:i A') }} · Formula: Opening + Received − Issued = Balance</span>
                <span>{{ config('app.name', "Cox's Bazaar Mobile Center") }} — Inventory Control</span>
            </div>
        </div>
    </div>
</body>
</html>
