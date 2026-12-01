{{--
    Invoicing badge for a purchase receipt (PurchaseOrder::invoicingDisplayStatus()).
    "Not Invoiced" until its product lines are put on a supplier invoice,
    "Partly Invoiced" while some are, "Invoiced" once all are, and "Cancelled"
    for cancelled receipts.
--}}
@php
    [$invoicingKey, $invoicingLabel] = $order->invoicingDisplayStatus();
    $invoicingBadgeStatus = match ($invoicingKey) {
        'invoiced' => 'completed',
        'partial' => 'partial',
        default => $invoicingKey,
    };
@endphp
<x-status-badge :status="$invoicingBadgeStatus" :label="$invoicingLabel" />