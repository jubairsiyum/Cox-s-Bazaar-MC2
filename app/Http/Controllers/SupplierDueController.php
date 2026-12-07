<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Helpers\Money;
use App\Http\Requests\SupplierDue\StoreSupplierInvoiceRequest;
use App\Models\Account;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\User;
use App\Services\AuditService;
use App\Services\BranchScope;
use App\Services\SupplierInvoiceService;
use App\Services\SupplierPaymentService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;

/**
 * "Supplier Due": turns the products received from a supplier into supplier
 * invoices. Staff pick a supplier and a date, the products received from that
 * supplier on that date fill the product dropdown, and the selected products
 * become one invoice tracking total, paid and remaining due. Any payment made at
 * generation is recorded as a supplier payment on that invoice.
 */
class SupplierDueController extends Controller
{
    /**
     * List supplier invoices with their totals and payment status.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', SupplierInvoice::class);

        $user = $request->user();

        $base = $this->filteredQuery($request);

        $invoices = (clone $base)
            ->with(['supplier', 'location'])
            ->withCount('items')
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $sums = (clone $base)->toBase()
            ->selectRaw('coalesce(sum(total_amount), 0) as total, coalesce(sum(paid_amount), 0) as paid, coalesce(sum(due_amount), 0) as due')
            ->first();

        return view('supplier-dues.index', [
            'invoices' => $invoices,
            'totals' => [
                'total' => round((float) ($sums->total ?? 0), 2),
                'paid' => round((float) ($sums->paid ?? 0), 2),
                'due' => round((float) ($sums->due ?? 0), 2),
            ],
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'locations' => BranchScope::isUnrestricted($user)
                ? Location::query()->active()->orderBy('name')->get(['id', 'name'])
                : collect(),
            'canFilterBranch' => BranchScope::isUnrestricted($user),
        ]);
    }

    /**
     * Show the invoice generation form.
     */
    public function create(Request $request): View
    {
        $this->authorize('create', SupplierInvoice::class);

        return view('supplier-dues.create', [
            'suppliers' => Supplier::query()->active()->orderBy('name')->get(['id', 'supplier_id', 'name']),
            'accounts' => BranchScope::scopeQueryWithShared(Account::query(), $request->user())->active()->orderBy('name')->get(['id', 'name', 'type', 'current_balance']),
            'methods' => PaymentMethod::options(),
        ]);
    }

    /**
     * Products received from a supplier on a given day that are not on an
     * invoice yet, for the product dropdown of the generation form.
     */
    public function products(Request $request): JsonResponse
    {
        $this->authorize('create', SupplierInvoice::class);

        $request->validate([
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'date' => ['required', 'date'],
        ]);

        $items = $this->receivedProducts(
            (int) $request->input('supplier_id'),
            (string) $request->input('date'),
            $request->user()
        )->map(fn (PurchaseOrderItem $line): array => [
            'id' => $line->id,
            'label' => $line->displayName(),
            'reference_no' => $line->purchaseOrder?->reference_no,
            'location' => $line->purchaseOrder?->location?->name,
            'quantity' => (int) $line->quantity,
            'unit_price' => round((float) $line->unit_price, 2),
            'line_total' => SupplierInvoiceService::lineFigures($line)['line_total'],
        ])->values();

        return response()->json(['success' => true, 'items' => $items]);
    }

    /**
     * Generate the invoice from the selected products and record any amount
     * paid at generation.
     */
    public function store(StoreSupplierInvoiceRequest $request, SupplierPaymentService $payments): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $lines = PurchaseOrderItem::query()
            ->with(['purchaseOrder.location', 'brand', 'supplierInvoiceItem'])
            ->whereIn('id', array_unique(array_map('intval', $validated['item_ids'])))
            ->get();

        if ($lines->count() !== count(array_unique($validated['item_ids']))) {
            return back()->withInput()->with('error', 'Some selected products no longer exist.');
        }

        foreach ($lines as $line) {
            if (! BranchScope::canAccess($user, $line->purchaseOrder?->location_id)) {
                return back()->withInput()->with('error', 'You can only invoice products received at your own branch.');
            }
        }

        $paid = round((float) ($validated['paid_amount'] ?? 0), 2);

        if ($paid > 0 && empty($validated['account_id'])) {
            return back()->withInput()->with('error', 'Choose the cash/bank account the payment is made from.');
        }

        if ($paid > 0) {
            $account = Account::query()->find((int) $validated['account_id']);

            if ($account === null || ($account->location_id !== null && ! BranchScope::canAccess($user, $account->location_id))) {
                return back()->withInput()->with('error', 'You can only pay from accounts of your own branch.');
            }
        }

        try {
            $invoice = DB::transaction(function () use ($validated, $lines, $user, $paid, $payments) {
                $supplier = Supplier::query()->findOrFail((int) $validated['supplier_id']);

                $invoice = SupplierInvoiceService::generate(
                    $supplier,
                    $lines,
                    $validated['invoice_date'],
                    $validated['notes'] ?? null,
                    $user->id,
                );

                if ($paid > 0) {
                    if ($paid > round((float) $invoice->total_amount, 2)) {
                        throw new RuntimeException('The amount paid cannot exceed the invoice total of '.Money::format($invoice->total_amount).'.');
                    }

                    $payments->record([
                        'supplier_id' => $supplier->id,
                        'payment_date' => $validated['invoice_date'],
                        'account_id' => (int) $validated['account_id'],
                        'method' => $validated['method'] ?? null,
                        'note' => "Paid at generation of invoice {$invoice->invoice_no}.",
                    ], [$invoice->id => $paid], $user);
                }

                return $invoice->refresh();
            });
        } catch (RuntimeException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        AuditService::created($invoice, "Supplier invoice '{$invoice->invoice_no}' generated with ".Money::format($invoice->total_amount).' total.');

        return redirect()->route('supplier-dues.show', $invoice)
            ->with('success', "Invoice {$invoice->invoice_no} generated. Remaining due: ".Money::format($invoice->due_amount).'.');
    }

    /**
     * Show one invoice: the products it covers and the payments that cleared it.
     */
    public function show(Request $request, SupplierInvoice $supplierInvoice): View
    {
        $this->authorize('view', $supplierInvoice);

        $supplierInvoice->load([
            'supplier',
            'location',
            'creator',
            'items.purchaseOrder',
            'allocations.purchasePayment.account',
        ]);

        return view('supplier-dues.show', [
            'invoice' => $supplierInvoice,
        ]);
    }

    /**
     * Products received from a supplier on a day, not yet invoiced, within the
     * user's branch scope.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, PurchaseOrderItem>
     */
    private function receivedProducts(int $supplierId, string $date, User $user): Collection
    {
        $query = PurchaseOrderItem::query()
            ->with(['purchaseOrder.location', 'brand'])
            ->whereDoesntHave('supplierInvoiceItem')
            ->whereHas('purchaseOrder', fn (Builder $orders) => $orders
                ->where('supplier_id', $supplierId)
                ->where('purchase_status', 'received')
                ->where('order_date', '>=', $date)
                ->where('order_date', '<', Carbon::parse($date)->addDay()->toDateString()));

        return BranchScope::scopeQueryHas($query, $user, 'purchaseOrder')
            ->orderBy('id')
            ->get();
    }

    /**
     * Invoices visible to the viewer, filtered by the page's inputs.
     */
    private function filteredQuery(Request $request): Builder
    {
        return BranchScope::scopeQuery(SupplierInvoice::query(), $request->user())
            ->when($request->filled('search'), fn (Builder $q) => $q->search($request->string('search')->toString()))
            ->when($request->filled('supplier_id'), fn (Builder $q) => $q->where('supplier_id', (int) $request->input('supplier_id')))
            ->when($request->filled('payment_status'), fn (Builder $q) => $q->where('payment_status', $request->string('payment_status')->toString()))
            ->when($request->filled('date_from'), fn (Builder $q) => $q->where('invoice_date', '>=', Carbon::parse($request->string('date_from')->toString())->toDateString()))
            ->when($request->filled('date_to'), fn (Builder $q) => $q->where('invoice_date', '<', Carbon::parse($request->string('date_to')->toString())->addDay()->toDateString()))
            ->when(
                $request->filled('location_id') && BranchScope::isUnrestricted($request->user()),
                fn (Builder $q) => $q->where('location_id', (int) $request->input('location_id'))
            );
    }
}
