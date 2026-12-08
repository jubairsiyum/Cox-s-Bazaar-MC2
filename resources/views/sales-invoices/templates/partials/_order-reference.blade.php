{{-- Order traceability for a sales order that was paid at the counter. Prints
     in the document header (next to the invoice number/date), never inside the
     product description rows, which stay purely product lines. --}}
@if(filled($invoice->salesOrder?->order_no))
    <div class="order-reference-line">Generated from Sales Order <strong>{{ $invoice->salesOrder->order_no }}</strong></div>
@endif
