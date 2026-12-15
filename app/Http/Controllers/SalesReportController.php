<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\SalesInvoiceStatus;
use App\Models\Customer;
use App\Models\Location;
use App\Models\SalesInvoice;
use App\Services\SalesScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Sales report (reports.sales): invoice-wise listing over a date range with
 * totals and a payment-status breakdown, filterable by branch and location.
 */
class SalesReportController extends Controller
{
    /**
     * Show the sales report.
     */
    public function sales(Request $request): View
    {
        $perPage = (int) $request->input('per_page', 50);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 50;
        }

        $query = $this->filteredQuery($request);

        $invoices = (clone $query)->orderByDesc('invoice_date')->paginate($perPage)->withQueryString();

        $voided = SalesInvoiceStatus::Voided->value;

        $sums = (clone $query)->toBase()
            ->selectRaw(
                'coalesce(sum(case when status != ? then grand_total else 0 end), 0) as grand_total,
                 coalesce(sum(case when status != ? then credit_amount else 0 end), 0) as credit_amount,
                 coalesce(sum(case when status != ? then paid_amount else 0 end), 0) as paid_amount,
                 coalesce(sum(case when status != ? then due_amount else 0 end), 0) as due_amount,
                 coalesce(sum(case when status != ? then 1 else 0 end), 0) as total',
                [$voided, $voided, $voided, $voided, $voided]
            )
            ->first();

        $paymentBreakdown = (clone $query)->toBase()
            ->selectRaw('payment_status, count(*) as total, coalesce(sum(grand_total), 0) as grand_total, coalesce(sum(paid_amount), 0) as paid_amount, coalesce(sum(due_amount), 0) as due_amount')
            ->groupBy('payment_status')
            ->get()
            ->keyBy('payment_status');

        $statusBreakdown = (clone $query)->toBase()
            ->selectRaw('status, count(*) as total, coalesce(sum(grand_total), 0) as grand_total')
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        return view('reports.sales', [
            'invoices' => $invoices,
            'perPage' => $perPage,
            'totals' => [
                'count' => (int) ($sums->total ?? 0),
                'grand_total' => round((float) ($sums->grand_total ?? 0), 2),
                'credit_amount' => round((float) ($sums->credit_amount ?? 0), 2),
                'paid_amount' => round((float) ($sums->paid_amount ?? 0), 2),
                'due_amount' => round((float) ($sums->due_amount ?? 0), 2),
            ],
            'paymentBreakdown' => $paymentBreakdown,
            'statusBreakdown' => $statusBreakdown,
            'customers' => Customer::query()->active()->orderBy('name')->get(['id', 'name']),
            'locations' => SalesScope::scopeQuery(Location::query(), $request->user(), 'id')->active()->orderBy('name')->get(['id', 'name']),
            'statusOptions' => SalesInvoiceStatus::options(),
        ]);
    }

    /**
     * Base query with all report filters and the viewer's scope applied.
     */
    private function filteredQuery(Request $request): Builder
    {
        return SalesInvoice::query()
            ->with(['customer', 'location', 'branch'])
            ->applyFilters($request->all(), $request->user());
    }
}
