<!DOCTYPE html>
{{--
    Shared shell for every invoice / challan template.
    Required view data: $fonts (embedded font data URIs).
    Sections: title, page (CSS @page size, e.g. "148mm 210mm"), body.
    Stacks:   styles (template CSS).
--}}
<html lang="bn">
<head>
    <meta charset="utf-8">
    <title>@yield('title', 'Document')</title>
    <style>
        @font-face {
            font-family: 'Noto Sans Bengali';
            src: url('{{ $fonts['bengali'] }}') format('truetype');
            font-weight: 100 900;
            font-stretch: 62.5% 100%;
        }
        @font-face {
            font-family: 'Oswald';
            src: url('{{ $fonts['display'] }}') format('truetype');
            font-weight: 200 700;
        }

        @page { size: @yield('page'); margin: @yield('margin', '0'); }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        html, body { background: #fff; }

        body {
            /* Latin glyphs come from Arial; Bangla glyphs fall back to the embedded Noto Sans Bengali. */
            font-family: Arial, Helvetica, 'Noto Sans Bengali', sans-serif;
            font-size: 11px;
            line-height: 1.25;
            color: #111;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }

        .bn { font-family: 'Noto Sans Bengali', Arial, sans-serif; }
        .display { font-family: 'Oswald', 'Arial Narrow', Arial, sans-serif; }
        .num { font-family: 'Courier New', Courier, monospace; font-weight: 700; }
        .right { text-align: right; }
        .center { text-align: center; }
        .nowrap { white-space: nowrap; }

        /* One printed page. */
        .sheet { position: relative; overflow: hidden; page-break-after: always; break-after: page; }
        .sheet:last-child { page-break-after: auto; break-after: auto; }

        /* Date written into three boxes: day / month / year. */
        .datebox { display: inline-flex; gap: var(--gap, 3px); vertical-align: middle; }
        .datebox span {
            display: inline-flex; align-items: center; justify-content: center;
            width: var(--w, 34px); height: var(--h, 24px);
            background: var(--bg, #fff); border: var(--bw, 1px) solid var(--bd, #333);
            font-size: var(--fs, 11px); font-weight: 700; text-align: center;
        }

        /* Row of single-character boxes (mobile no., IMEI). */
        .cells { display: inline-flex; vertical-align: middle; }
        .cells span {
            display: inline-flex; align-items: center; justify-content: center;
            width: var(--w, 14px); height: var(--h, 18px);
            background: var(--bg, #fff); border: var(--bw, 1px) solid var(--bd, #333);
            margin-left: calc(var(--bw, 1px) * -1);
            font-size: var(--fs, 10px); font-weight: 700;
        }
        .cells span:first-child { margin-left: 0; }

        .clip { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

        /* Authentic rubber-stamp PAID seal for settled e-Invoices. */
        .paid-seal {
            display: inline-block;
            border: 2.5px solid #15803d;
            border-radius: 6px;
            padding: 3px;
            background: rgba(22, 163, 74, 0.045);
            transform: rotate(-13deg);
            opacity: 0.84;
            pointer-events: none;
            user-select: none;
            text-align: center;
        }
        .paid-seal-inner {
            border: 1px solid rgba(21, 128, 61, 0.65);
            border-radius: 3px;
            padding: 4px 16px 5px;
        }
        .paid-seal-text {
            font-family: 'Oswald', 'Arial Narrow', Arial, sans-serif;
            font-size: 25px;
            font-weight: 700;
            line-height: 1;
            letter-spacing: 4px;
            color: #15803d;
            text-transform: uppercase;
        }
        .paid-seal-sub {
            margin-top: 2px;
            padding-top: 2px;
            border-top: 1px solid rgba(21, 128, 61, 0.35);
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9px;
            font-weight: 700;
            letter-spacing: 1.2px;
            color: #166534;
            text-transform: uppercase;
            white-space: nowrap;
        }
        .paid-seal--compact {
            border-width: 2px;
            padding: 2px;
        }
        .paid-seal--compact .paid-seal-inner {
            padding: 3px 11px 4px;
        }
        .paid-seal--compact .paid-seal-text {
            font-size: 18px;
            letter-spacing: 3px;
        }
        .paid-seal--compact .paid-seal-sub {
            font-size: 6.5px;
            letter-spacing: 1px;
        }

        /* Structured Terms, Warranty & Customer Care panel for A4 e-Invoices. */
        .policy-panel {
            margin-top: 8px;
            border: 1px solid #e5e7eb;
            border-radius: 4px;
            background: #fafafa;
            padding: 8px 11px;
            break-inside: avoid;
            page-break-inside: avoid;
        }
        .policy-grid {
            display: flex;
            gap: 15px;
            align-items: flex-start;
        }
        .policy-col {
            flex: 1;
            min-width: 0;
        }
        .policy-col + .policy-col {
            border-left: 1px solid #e5e7eb;
            padding-left: 14px;
        }
        .policy-heading {
            font-size: 10.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .7px;
            color: #374151;
            margin-bottom: 4px;
        }
        .policy-list {
            margin: 0;
            padding-left: 15px;
            font-size: 10.5px;
            line-height: 1.34;
            color: #4b5563;
        }
        .policy-list li {
            margin-bottom: 2px;
        }
        .policy-list li:last-child {
            margin-bottom: 0;
        }
        .policy-list strong {
            color: #111827;
        }
        .policy-note {
            font-size: 10.5px;
            line-height: 1.34;
            color: #4b5563;
            margin-bottom: 4px;
        }
        .policy-note strong {
            color: #111827;
        }
        .policy-declaration {
            margin-top: 5px;
            padding-top: 5px;
            border-top: 1px dashed #d1d5db;
            font-size: 10px;
            line-height: 1.32;
            color: #374151;
        }

        @if (! empty($printBar))
        @media screen {
            html, body { background: #f1f5f9; }
            body {
                display: flex; flex-direction: column; align-items: center;
                padding: 20px 16px 40px; min-height: 100vh;
            }
            .print-toolbar {
                width: 100%; max-width: 820px; margin-bottom: 18px;
                display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;
                background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px;
                padding: 10px 16px; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
                font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif;
            }
            .print-toolbar-brand { display: flex; align-items: center; gap: 10px; }
            .print-toolbar-brand img { width: 34px; height: 34px; object-fit: contain; border-radius: 6px; border: 1px solid #e2e8f0; padding: 2px; background: #fff; }
            .print-toolbar-title { font-size: 13.5px; font-weight: 700; color: #0f172a; }
            .print-toolbar-sub { font-size: 11px; color: #64748b; }
            .print-toolbar-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
            .pt-btn {
                display: inline-flex; align-items: center; gap: 6px;
                padding: 7px 14px; border-radius: 8px; font-size: 12.5px; font-weight: 600;
                text-decoration: none; cursor: pointer; border: 1px solid #e2e8f0;
                background: #ffffff; color: #0f172a;
            }
            .pt-btn:hover { background: #f8fafc; }
            .pt-btn-primary { background: #1e3a8a; border-color: #1e3a8a; color: #ffffff; }
            .pt-btn-primary:hover { background: #1d4ed8; }
            .print-stage { box-shadow: 0 12px 32px rgba(15, 23, 42, 0.12); background: #ffffff; }
            .print-stage > .page { width: 210mm; min-height: 297mm; padding: 8mm 10mm; background: #ffffff; }
        }
        @media print {
            .print-toolbar { display: none !important; }
            .print-stage { box-shadow: none !important; }
        }
        @endif
    </style>
    @stack('styles')
</head>
<body>
@if (! empty($printBar))
    <div class="print-toolbar">
        <div class="print-toolbar-brand">
            <img src="{{ asset('cmc2-logo.jpeg') }}" alt="Logo" onerror="this.onerror=null;this.src='{{ asset('images/logo.svg') }}'">
            <div>
                <div class="print-toolbar-title">{{ $printBar['title'] }} · {{ $printBar['invoice_no'] }}</div>
                <div class="print-toolbar-sub">
                    Template: {{ $printBar['template_label'] }}
                    @if (! empty($expected_date))
                        · Expected: {{ $expected_date->format('d/m/Y') }}
                    @endif
                    @if (! empty($order_reference))
                        · {{ $order_reference }}
                    @endif
                </div>
            </div>
        </div>
        <div class="print-toolbar-actions">
            <a href="{{ $printBar['back_url'] }}" class="pt-btn">Back</a>
            <a href="{{ $printBar['pdf_url'] }}" class="pt-btn" target="_blank">Download PDF</a>
            <button type="button" class="pt-btn pt-btn-primary" onclick="window.print()">Print / Save as PDF</button>
        </div>
    </div>
    <div class="print-stage">@yield('body')</div>
@else
    @yield('body')
@endif
</body>
</html>
