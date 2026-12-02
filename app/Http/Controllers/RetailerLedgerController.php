<?php

namespace App\Http\Controllers;

use App\Enums\SalesInvoiceStatus;
use App\Enums\SalesReturnStatus;
use App\Models\CustomerCollection;
use App\Models\CustomerCollectionAllocation;
use App\Models\Retailer;
use App\Models\SalesInvoice;
use App\Models\SalesReturn;
use App\Services\MoneyMath;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RetailerLedgerController extends Controller
{
    public function show(Request $request, Retailer $retailer): View
    {
        $this->authorize('view', $retailer);
        $dates = $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date', 'after_or_equal:from']]);
        $from = $dates['from'] ?? now()->startOfMonth()->toDateString();
        $to = $dates['to'] ?? today()->toDateString();
        $customerId = $retailer->customer_id;

        $invoices = SalesInvoice::query()->where('customer_id', $customerId)->where('status', SalesInvoiceStatus::Posted)
            ->whereBetween('invoice_date', [$from.' 00:00:00', $to.' 23:59:59'])->with(['creator', 'representative.user'])->get();
        $collections = CustomerCollection::query()->where('customer_id', $customerId)
            ->whereBetween('collection_date', [$from.' 00:00:00', $to.' 23:59:59'])
            ->whereHas('allocations.salesInvoice', fn ($query) => $query->where('customer_id', $customerId))
            ->with(['dsr.user'])
            ->withSum(['allocations as ledger_credit' => fn ($query) => $query->whereHas('salesInvoice', fn ($invoice) => $invoice->where('customer_id', $customerId))], 'amount')
            ->get();
        $returns = SalesReturn::query()->where('customer_id', $customerId)->whereIn('status', [SalesReturnStatus::Approved, SalesReturnStatus::Completed])
            ->whereBetween('return_date', [$from.' 00:00:00', $to.' 23:59:59'])->with('salesInvoice.representative.user')->get();

        $openingSales = SalesInvoice::query()->where('customer_id', $customerId)->where('status', SalesInvoiceStatus::Posted)->where('invoice_date', '<', $from)->sum('grand_total');
        $openingCollections = CustomerCollectionAllocation::query()
            ->whereHas('customerCollection', fn ($query) => $query->where('customer_id', $customerId)->where('collection_date', '<', $from))
            ->whereHas('salesInvoice', fn ($query) => $query->where('customer_id', $customerId))
            ->sum('amount');
        $openingReturns = SalesReturn::query()->where('customer_id', $customerId)->whereIn('status', [SalesReturnStatus::Approved, SalesReturnStatus::Completed])->where('return_date', '<', $from)->sum('refund_amount');
        $openingDue = MoneyMath::max('0.00', MoneyMath::sub(MoneyMath::sub((string) $openingSales, (string) $openingCollections), (string) $openingReturns));

        $rows = collect()
            ->concat($invoices->map(fn ($invoice) => ['date' => $invoice->invoice_date, 'type' => 'Sale', 'reference' => $invoice->invoice_no, 'debit' => (string) $invoice->grand_total, 'credit' => '0.00', 'representative' => $invoice->representative?->user?->name]))
            ->concat($collections->map(fn ($collection) => ['date' => $collection->collection_date, 'type' => 'Collection', 'reference' => $collection->collection_no, 'debit' => '0.00', 'credit' => (string) $collection->ledger_credit, 'representative' => $collection->dsr?->user?->name]))
            ->concat($returns->map(fn ($return) => ['date' => $return->return_date, 'type' => 'Approved return', 'reference' => $return->return_no, 'debit' => '0.00', 'credit' => (string) $return->refund_amount, 'representative' => $return->salesInvoice?->representative?->user?->name]))
            ->sortBy('date')->values();

        $balance = $openingDue;
        $transactions = $rows->map(function (array $row) use (&$balance): array {
            $balance = MoneyMath::add($balance, MoneyMath::sub($row['debit'], $row['credit']));

            return [...$row, 'balance' => $balance];
        });

        return view('retailers.ledger', compact('retailer', 'from', 'to', 'openingDue', 'balance', 'transactions'));
    }
}
