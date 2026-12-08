@php
    $a4Url = request()->fullUrlWithQuery(['paper' => 'a4']);
    $a5Url = request()->fullUrlWithQuery(['paper' => 'a5']);
@endphp

<div class="action-bar no-print">
    <div class="action-bar-left">
        <a href="{{ $backUrl }}" class="action-btn action-btn-secondary">
            <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            <span>Back to Invoice</span>
        </a>
        <div>
            <div class="action-bar-title">{{ $invoice->invoice_no }} &middot; {{ $branding['shopName'] }}</div>
            <div class="action-bar-subtitle">{{ $templateLabel }} &middot; {{ strtoupper($paperSize) }} Print Preview</div>
        </div>
    </div>

    <div class="action-bar-right">
        <div class="paper-switch" role="group" aria-label="Paper size">
            <a href="{{ $a4Url }}" class="paper-pill {{ $paperSize === 'a4' ? 'is-active' : '' }}">A4</a>
            <a href="{{ $a5Url }}" class="paper-pill {{ $paperSize === 'a5' ? 'is-active' : '' }}">A5</a>
        </div>

        <button type="button" onclick="window.print()" class="action-btn action-btn-primary">
            <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
            </svg>
            <span>Print / Save as PDF</span>
        </button>
    </div>
</div>
