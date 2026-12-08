@php
    $isA5 = ($paperSize ?? 'a4') === 'a5';
@endphp
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body {
        font-family: 'Plus Jakarta Sans', 'Segoe UI', Roboto, Arial, sans-serif;
        background: #eef2f6;
        color: #0f172a;
        padding: 20px 14px 36px;
        -webkit-font-smoothing: antialiased;
    }
    .action-bar {
        max-width: {{ $isA5 ? '148mm' : '210mm' }};
        margin: 0 auto 16px auto;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
        background: #ffffff;
        padding: 10px 16px;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.06);
    }
    .action-bar-left { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
    .action-bar-right { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .action-bar-title { font-size: 13.5px; font-weight: 700; color: #0f172a; }
    .action-bar-subtitle { font-size: 11px; color: #64748b; }
    .action-btn {
        display: inline-flex; align-items: center; gap: 7px;
        padding: 7px 14px; font-size: 12.5px; font-weight: 600;
        border-radius: 10px; text-decoration: none; cursor: pointer; border: none;
        transition: all 0.15s ease;
    }
    .action-btn-primary { background: #2563eb; color: #ffffff; box-shadow: 0 2px 6px rgba(37, 99, 235, 0.25); }
    .action-btn-primary:hover { background: #1d4ed8; }
    .action-btn-secondary { background: #ffffff; color: #0f172a; border: 1px solid #e2e8f0; }
    .action-btn-secondary:hover { background: #f8fafc; color: #2563eb; }
    .paper-switch {
        display: inline-flex; align-items: center; background: #f1f5f9;
        border: 1px solid #e2e8f0; border-radius: 10px; padding: 2px;
    }
    .paper-pill {
        padding: 5px 11px; font-size: 11.5px; font-weight: 700; border-radius: 8px;
        color: #475569; text-decoration: none; transition: all 0.15s ease;
    }
    .paper-pill.is-active { background: #0f172a; color: #ffffff; }
    .order-reference-line { margin-top: 3px; font-size: 10px; font-weight: 600; color: #64748b; line-height: 1.3; }
    .order-reference-line strong { color: #0f172a; }
    .paper-sheet {
        width: {{ $isA5 ? '148mm' : '210mm' }};
        min-height: {{ $isA5 ? '205mm' : '290mm' }};
        margin: 0 auto;
        background: #ffffff;
        box-shadow: 0 12px 34px rgba(15, 23, 42, 0.1);
        position: relative;
        overflow: hidden;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }
    .erp-settlement-strip {
        display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 12px;
        margin-top: 4px; font-size: {{ $isA5 ? '9.5px' : '11px' }}; font-weight: 600;
    }
    .erp-settlement-pill {
        padding: 2px 8px; border-radius: 4px; border: 1px solid #cbd5e1; background: #f8fafc;
        -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important;
    }
    @media print {
        @page {
            size: {{ $isA5 ? 'A5 portrait' : 'A4 portrait' }};
            margin: {{ $isA5 ? '4mm' : '6mm' }};
        }
        html, body {
            background: #ffffff !important;
            padding: 0 !important;
            margin: 0 !important;
        }
        .no-print { display: none !important; }
        .paper-sheet {
            width: 100% !important;
            min-height: {{ $isA5 ? '198mm' : '280mm' }} !important;
            box-shadow: none !important;
            margin: 0 !important;
            page-break-after: auto;
        }
    }
</style>
