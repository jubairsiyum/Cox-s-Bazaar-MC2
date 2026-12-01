@php
    $reportGrandTotal = (float) $orders->sum('grand_total');
@endphp

<x-report-document
    title="Purchase Receipts List"
    mode="print"
    :landscape="true"
    :compact="true"
    record-label="Official Purchasing Register"
    footer-right="Confidential · Official Purchasing Statement"
>
    <x-slot:summary>
        Showing <strong>{{ count($orders) }}</strong> purchase {{ Str::plural('receipt', count($orders)) }}
        &middot; Grand Total: <strong>{{ \App\Helpers\Money::format($reportGrandTotal) }}</strong>
        @if(request('search'))
            &middot; Filter: <strong>"{{ request('search') }}"</strong>
        @endif
    </x-slot:summary>

    @include('purchase-invoices._report-table')
</x-report-document>
