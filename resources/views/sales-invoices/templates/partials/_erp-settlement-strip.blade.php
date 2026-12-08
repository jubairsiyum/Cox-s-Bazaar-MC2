@php
    $hasAdjustments = (float) $invoice->discount_amount > 0
        || (float) $invoice->tax_amount > 0
        || (float) $invoice->credit_amount > 0
        || (float) $invoice->paid_amount > 0
        || (float) $invoice->payment_due > 0;
@endphp

@if($hasAdjustments)
    <div class="erp-settlement-strip">
        @if((float) $invoice->discount_amount > 0)
            <span class="erp-settlement-pill">Discount: −৳{{ number_format((float) $invoice->discount_amount, 2) }}</span>
        @endif
        @if((float) $invoice->tax_amount > 0)
            <span class="erp-settlement-pill">Tax ({{ $invoice->tax_rate }}%): ৳{{ number_format((float) $invoice->tax_amount, 2) }}</span>
        @endif
        @if((float) $invoice->credit_amount > 0)
            <span class="erp-settlement-pill">Return Credit: −৳{{ number_format((float) $invoice->credit_amount, 2) }}</span>
        @endif
        <span class="erp-settlement-pill" style="color:#15803d;">Paid: ৳{{ number_format((float) $invoice->paid_amount, 2) }}</span>
        <span class="erp-settlement-pill" style="color:{{ (float) $invoice->payment_due > 0 ? '#b91c1c' : '#15803d' }};">
            {{ (float) $invoice->payment_due > 0 ? 'Due: ৳'.number_format((float) $invoice->payment_due, 2) : 'Status: '.$invoice->payment_status->label() }}
        </span>
    </div>
@endif
