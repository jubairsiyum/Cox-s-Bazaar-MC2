<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\ProductUnitStatus;
use App\Enums\SalesInvoiceStatus;
use App\Enums\SalesOrderStatus;
use App\Enums\StockTransferStatus;
use App\Exceptions\DayClosedException;
use App\Exceptions\InsufficientStockException;
use App\Helpers\Money;
use App\Http\Requests\SalesOrder\ConfirmSalesOrderPaymentRequest;
use App\Http\Requests\SalesOrder\StoreSalesOrderRequest;
use App\Http\Requests\SalesOrder\UpdateSalesOrderRequest;
use App\Models\AccountTransaction;
use App\Models\Customer;
use App\Models\CustomerCollection;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Services\AuditService;
use App\Services\BranchScope;
use App\Services\CustomerCollectionService;
use App\Services\CustomerResolver;
use App\Services\SalesInvoiceService;
use App\Services\SalesScope;
use App\Services\StockService;
use App\Services\StockTransferService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SalesOrderController extends Controller
{
    /**
     * Columns that the list can be sorted by.
     *
     * @var array<string>
     */
    protected const SORTABLE = ['order_date', 'order_no', 'status', 'grand_total', 'expected_date'];

    /**
     * How many available products the order form lists under its search bar.
     */
    protected const PICKER_LIMIT = 60;

    /**
     * Display the sales order register.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', SalesOrder::class);

        $perPage = (int) $request->input('per_page', 25);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 25;
        }

        $sort = in_array($request->string('sort')->toString(), self::SORTABLE, true)
            ? $request->string('sort')->toString()
            : 'order_date';
        $direction = $request->string('direction')->toString() === 'asc' ? 'asc' : 'desc';

        $orders = $this->filteredQuery($request)
            ->with('invoices')
            ->orderBy($sort, $direction)
            ->paginate($perPage)
            ->withQueryString();

        return view('sales-orders.index', [
            'orders' => $orders,
            'perPage' => $perPage,
            'sort' => $sort,
            'direction' => $direction,
            'totals' => $this->totals($request),
            'customers' => Customer::query()->active()->orderBy('name')->get(['id', 'name']),
            'locations' => SalesScope::scopeQuery(Location::query(), $request->user(), 'id')->active()->orderBy('name')->get(['id', 'name']),
            'statusOptions' => SalesOrderStatus::options(),
        ]);
    }

    /**
     * Show the sales order creation form.
     *
     * The order always belongs to the branch the user is logged into (their
     * assigned business location): the form neither offers a location picker
     * nor a delivery date, and the product picker only lists what that branch
     * has in stock.
     */
    public function create(Request $request): View
    {
        $this->authorize('create', SalesOrder::class);

        $branchLocation = $this->branchLocation($request);
        $isUnrestricted = ! BranchScope::isRestricted($request->user());

        return view('sales-orders.create', [
            'customers' => self::customersWithDueSummary(),
            'branchLocation' => $branchLocation,
            'branchName' => self::branchName($branchLocation),
            'rows' => $this->oldItems(null, $branchLocation?->id),
            'defaultLocationId' => $branchLocation?->id,
            'initialUnits' => $branchLocation !== null ? self::resolveUnitsPayloadForLocation($branchLocation, '', [], self::PICKER_LIMIT) : [],
            'locations' => $isUnrestricted ? Location::query()->active()->orderBy('name')->get(['id', 'name']) : collect(),
            'canSelectLocation' => $isUnrestricted,
        ]);
    }

    /**
     * Store a newly created sales order.
     *
     * Saving the order only captures it: no invoice exists yet and no stock
     * moves. The sale takes effect on the "Confirm Payment & Generate
     * Invoice" step — the business never sells on credit, so the invoice is
     * generated (and its stock-out posted) exactly once, when the payment
     * has been confirmed in full.
     */
    public function store(StoreSalesOrderRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $locationId = $this->branchLocation($request)?->id;
        $confirmAndInvoice = $request->boolean('confirm_and_invoice');

        if ($locationId === null || ! SalesScope::canAccess($request->user(), $locationId)) {
            return back()->withInput()->with('error', 'You are not assigned to a branch, so you cannot create sales orders.');
        }

        try {
            [$order, $invoice, $settledCollection] = DB::transaction(function () use ($request, $validated, $locationId, $confirmAndInvoice): array {
                $customer = CustomerResolver::resolveOrCreate(
                    self::customerId($validated),
                    $validated['customer_name'] ?? null,
                    $validated['mobile_no'] ?? null,
                    $validated['customer_email'] ?? null,
                    $request->user()?->id
                );

                $order = SalesOrder::create([
                    'order_date' => $validated['order_date'],
                    'customer_id' => $customer->id,
                    'location_id' => $locationId,
                    // The creator's branch: the branch of their assigned outlet.
                    'branch_id' => $request->user()?->branch?->branch_id,
                    'status' => SalesOrderStatus::Draft,
                    'tax_rate' => (float) ($validated['tax_rate'] ?? 0),
                    'cart_discount' => (float) ($validated['cart_discount'] ?? 0),
                    'note' => $validated['note'] ?? null,
                    'created_by' => $request->user()?->id,
                ]);

                $this->saveItems($order, $validated['items']);
                $this->recalculate($order, (float) ($validated['tax_rate'] ?? 0), (float) ($validated['cart_discount'] ?? 0));

                $invoice = null;
                $settledCollection = null;
                if ($confirmAndInvoice) {
                    $previousDuePaid = max(0.0, round((float) ($validated['previous_due_paid'] ?? 0), 2));
                    $totalReceived = max(0.0, round((float) ($validated['amount_received'] ?? 0), 2));

                    if ($previousDuePaid > 0) {
                        $settledCollection = self::settlePreviousCustomerDue(
                            $customer,
                            $locationId,
                            $request->user()?->branch?->branch_id,
                            min($previousDuePaid, $totalReceived),
                            $validated['payment_method'],
                            $order->order_no,
                            $request->user()?->id
                        );
                    }

                    $settledAmount = $settledCollection !== null ? (float) $settledCollection->amount : 0.0;
                    $newOrderPaid = max(0.0, round($totalReceived - $settledAmount, 2));

                    $invoice = SalesInvoiceService::generateFromOrder(
                        $order,
                        $request->user()?->id,
                        $validated['payment_method'],
                        $newOrderPaid
                    );

                    $order->update([
                        'payment_method' => $validated['payment_method'],
                        'paid_at' => (float) $invoice->due_amount <= 0.0 ? now() : null,
                    ]);
                }

                return [$order, $invoice, $settledCollection];
            });
        } catch (InsufficientStockException|DayClosedException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        AuditService::created($order, "Sales order '{$order->order_no}' created.");
        if ($settledCollection !== null) {
            AuditService::created($settledCollection, "Collection '{$settledCollection->collection_no}' settled previous due with order '{$order->order_no}'.");
        }

        if ($invoice !== null) {
            AuditService::updated($order, ['status' => SalesOrderStatus::Draft->value], "Payment confirmed for sales order '{$order->order_no}'.");
            AuditService::created($invoice, "Sales invoice '{$invoice->invoice_no}' generated from sales order '{$order->order_no}'.");
            AuditService::posted($invoice, "Sales invoice '{$invoice->invoice_no}' posted. Stock issued.");

            $msg = (float) $invoice->due_amount > 0
                ? "Sale completed on Due! Invoice '{$invoice->invoice_no}' generated (Due: ".Money::format((float) $invoice->due_amount).').'
                : "Sale completed! Invoice '{$invoice->invoice_no}' generated and paid in full.";
            if ($settledCollection !== null) {
                $msg .= ' Previous due settled: '.Money::format((float) $settledCollection->amount).'.';
            }

            return redirect()->route('sales-invoices.show', $invoice)
                ->with('success', $msg);
        }

        return redirect()->route('sales-orders.show', $order)
            ->with('success', "Sales order '{$order->order_no}' created. Confirm the payment to generate the invoice.");
    }

    /**
     * Display the specified sales order.
     */
    public function show(SalesOrder $salesOrder): View
    {
        $this->authorize('view', $salesOrder);

        $salesOrder->load([
            'items.unit.product.brand',
            'items.unit.product.category',
            'customer',
            'location',
            'branch',
            'creator',
            'invoices.location',
            'invoices.allocations.customerCollection',
            'invoices.returns',
        ]);

        $invoiceNumbers = $salesOrder->invoices->pluck('invoice_no')->filter()->values()->all();
        $financeTransactions = $invoiceNumbers === []
            ? collect()
            : AccountTransaction::query()
                ->with('account')
                ->whereIn('reference_no', $invoiceNumbers)
                ->latest('id')
                ->get();

        $customerPreviousDue = 0.0;
        if ($salesOrder->customer_id !== null && in_array($salesOrder->status, [SalesOrderStatus::Draft, SalesOrderStatus::Confirmed], true)) {
            $customerPreviousDue = round((float) SalesInvoice::query()
                ->where('customer_id', $salesOrder->customer_id)
                ->where('status', SalesInvoiceStatus::Posted->value)
                ->where('due_amount', '>', 0)
                ->sum('due_amount'), 2);
        }

        return view('sales-orders.show', [
            'order' => $salesOrder,
            'financeTransactions' => $financeTransactions,
            'customerPreviousDue' => $customerPreviousDue,
        ]);
    }

    /**
     * Show the form for editing a sales order.
     */
    public function edit(SalesOrder $salesOrder): View|RedirectResponse
    {
        $this->authorize('update', $salesOrder);

        if (! $salesOrder->status->isEditable()) {
            return redirect()->route('sales-orders.show', $salesOrder)
                ->with('error', "Sales order '{$salesOrder->order_no}' can no longer be edited.");
        }

        $salesOrder->load('items');

        return view('sales-orders.edit', [
            'order' => $salesOrder,
            'customers' => self::customersWithDueSummary(),
            'branchLocation' => $salesOrder->location,
            'branchName' => self::branchName($salesOrder->location),
            'rows' => $this->oldItems($salesOrder, (int) $salesOrder->location_id),
            'defaultLocationId' => (int) $salesOrder->location_id,
        ]);
    }

    /**
     * Update a sales order.
     */
    public function update(UpdateSalesOrderRequest $request, SalesOrder $salesOrder): RedirectResponse
    {
        if (! $salesOrder->status->isEditable()) {
            return redirect()->route('sales-orders.show', $salesOrder)
                ->with('error', "Sales order '{$salesOrder->order_no}' can no longer be edited.");
        }

        $original = $salesOrder->getOriginal();
        $validated = $request->validated();

        DB::transaction(function () use ($salesOrder, $validated, $request) {
            $customer = CustomerResolver::resolveOrCreate(
                self::customerId($validated),
                $validated['customer_name'] ?? null,
                $validated['mobile_no'] ?? null,
                $validated['customer_email'] ?? null,
                $request->user()?->id
            );

            $salesOrder->items()->delete();
            $this->saveItems($salesOrder, $validated['items']);

            $salesOrder->update([
                'order_date' => $validated['order_date'],
                'customer_id' => $customer->id,
                'tax_rate' => (float) ($validated['tax_rate'] ?? 0),
                'cart_discount' => (float) ($validated['cart_discount'] ?? 0),
                'note' => $validated['note'] ?? null,
            ]);

            $this->recalculate($salesOrder, (float) ($validated['tax_rate'] ?? 0), (float) ($validated['cart_discount'] ?? 0));
        });

        AuditService::updated($salesOrder, $original, "Sales order '{$salesOrder->order_no}' updated.");

        return redirect()->route('sales-orders.show', $salesOrder)
            ->with('success', "Sales order '{$salesOrder->order_no}' updated successfully.");
    }

    /**
     * Remove a sales order that was never invoiced.
     */
    public function destroy(SalesOrder $salesOrder): RedirectResponse
    {
        $this->authorize('delete', $salesOrder);

        if ($salesOrder->status === SalesOrderStatus::Invoiced) {
            return back()->with('error', "Sales order '{$salesOrder->order_no}' has an invoice and cannot be deleted.");
        }

        DB::transaction(function () use ($salesOrder) {
            $salesOrder->items()->delete();
            $salesOrder->delete();
        });

        AuditService::deleted($salesOrder, "Sales order '{$salesOrder->order_no}' deleted.");

        return redirect()->route('sales-orders.index')
            ->with('success', "Sales order '{$salesOrder->order_no}' deleted successfully.");
    }

    /**
     * Confirm the payment and generate the invoice — the order's "Confirm
     * Payment & Generate Invoice" step. The payment must cover the order
     * total in full ({@see ConfirmSalesOrderPaymentRequest}); only then is
     * the invoice generated, settled as PAID (due = 0) and posted, which is
     * the sale's single stock effect. Until this step the order holds no
     * invoice and never touches stock.
     */
    public function confirm(ConfirmSalesOrderPaymentRequest $request, SalesOrder $salesOrder): RedirectResponse
    {
        $this->authorize('update', $salesOrder);

        if (! in_array($salesOrder->status, [SalesOrderStatus::Draft, SalesOrderStatus::Confirmed], true)) {
            return back()->with('error', "Sales order '{$salesOrder->order_no}' is already invoiced or cancelled.");
        }

        $validated = $request->validated();
        $original = $salesOrder->getOriginal();

        try {
            [$order, $invoice, $settledCollection] = DB::transaction(function () use ($salesOrder, $validated, $request) {
                $previousDuePaid = max(0.0, round((float) ($validated['previous_due_paid'] ?? 0), 2));
                $totalReceived = max(0.0, round((float) ($validated['amount_received'] ?? 0), 2));
                $settledCollection = null;

                if ($previousDuePaid > 0 && $salesOrder->customer !== null && $salesOrder->location_id !== null) {
                    $settledCollection = self::settlePreviousCustomerDue(
                        $salesOrder->customer,
                        (int) $salesOrder->location_id,
                        $salesOrder->branch_id !== null ? (int) $salesOrder->branch_id : null,
                        min($previousDuePaid, $totalReceived),
                        $validated['payment_method'],
                        $salesOrder->order_no,
                        $request->user()?->id
                    );
                }

                $settledAmount = $settledCollection !== null ? (float) $settledCollection->amount : 0.0;
                $newOrderPaid = max(0.0, round($totalReceived - $settledAmount, 2));

                $invoice = SalesInvoiceService::generateFromOrder(
                    $salesOrder,
                    $request->user()?->id,
                    $validated['payment_method'],
                    $newOrderPaid
                );

                $salesOrder->update([
                    'payment_method' => $validated['payment_method'],
                    'paid_at' => (float) $invoice->due_amount <= 0.0 ? now() : null,
                ]);

                return [$salesOrder, $invoice, $settledCollection];
            });
        } catch (InsufficientStockException|DayClosedException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        if ($settledCollection !== null) {
            AuditService::created($settledCollection, "Collection '{$settledCollection->collection_no}' settled previous due with order '{$order->order_no}'.");
        }
        AuditService::updated($order, $original, "Payment confirmed for sales order '{$order->order_no}'.");
        AuditService::created($invoice, "Sales invoice '{$invoice->invoice_no}' generated from sales order '{$order->order_no}'.");
        AuditService::posted($invoice, "Sales invoice '{$invoice->invoice_no}' posted. Stock issued.");

        $msg = (float) $invoice->due_amount > 0
            ? "Order confirmed on Due. Invoice '{$invoice->invoice_no}' generated (Due: ".Money::format((float) $invoice->due_amount).').'
            : "Payment confirmed. Invoice '{$invoice->invoice_no}' generated — paid in full.";
        if ($settledCollection !== null) {
            $msg .= ' Previous due settled: '.Money::format((float) $settledCollection->amount).'.';
        }

        return redirect()->route('sales-orders.show', $order)
            ->with('success', $msg);
    }

    /**
     * Cancel an order: its generated invoice is voided and the stock comes
     * back. A cancelled sale leaves nothing behind — no open invoice, no
     * issued stock.
     */
    public function cancel(SalesOrder $salesOrder): RedirectResponse
    {
        $this->authorize('update', $salesOrder);

        if ($salesOrder->status === SalesOrderStatus::Cancelled) {
            return back()->with('error', "Sales order '{$salesOrder->order_no}' is already cancelled.");
        }

        $original = $salesOrder->getOriginal();

        DB::transaction(function () use ($salesOrder) {
            $salesOrder->update(['status' => SalesOrderStatus::Cancelled]);

            // Posted invoices bring the stock back on void; draft ones never
            // touched it and are simply settled.
            foreach ($salesOrder->invoices as $invoice) {
                if ($invoice->status !== SalesInvoiceStatus::Voided) {
                    SalesInvoiceService::void($invoice, "Sales order {$salesOrder->order_no} cancelled.");
                }
            }
        });

        AuditService::updated($salesOrder, $original, "Sales order '{$salesOrder->order_no}' cancelled.");

        $message = $salesOrder->invoices()->exists()
            ? "Sales order '{$salesOrder->order_no}' cancelled. Its invoice was voided and stock restored."
            : "Sales order '{$salesOrder->order_no}' cancelled.";

        return redirect()->route('sales-orders.show', $salesOrder)
            ->with('success', $message);
    }

    /**
     * Product search for the order item picker: matches product name,
     * product code, model and barcode (same search as the purchase form),
     * scoped to the stock available at the logged-in branch.
     */
    public function searchUnits(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SalesOrder::class);

        $location = $this->branchLocation($request);
        if ($location === null) {
            return response()->json([
                'success' => true,
                'units' => [],
            ]);
        }

        $term = $request->string('search')->toString();
        $unitIds = array_values(array_filter(array_map('intval', (array) $request->input('unit_ids', []))));
        $limit = max(count($unitIds), $term === '' ? self::PICKER_LIMIT : 25);

        return response()->json([
            'success' => true,
            'units' => self::resolveUnitsPayloadForLocation($location, $term, $unitIds, $limit),
        ]);
    }

    /**
     * Resolve an exact scanned/typed IMEI to a single in-stock device and its
     * sellable unit at the active branch so scanning auto-adds and counts it.
     */
    public function lookupImei(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SalesOrder::class);

        $validated = $request->validate([
            'imei' => ['required', 'string', 'max:30'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
        ]);

        $location = $this->branchLocation($request);
        if ($location === null) {
            return response()->json([
                'success' => false,
                'message' => 'Select a selling branch first.',
            ], 422);
        }

        $imei = ProductUnit::normalizeImei($validated['imei']);
        if ($imei === null) {
            return response()->json([
                'success' => false,
                'message' => 'Enter or scan a valid IMEI.',
            ], 422);
        }

        $productUnit = ProductUnit::query()
            ->with([
                'product.brand',
                'product.category',
                'product.stockRow',
                'location:id,name',
            ])
            ->whereImei($imei)
            ->first();

        if ($productUnit === null) {
            return response()->json([
                'success' => false,
                'message' => "No device found for IMEI {$imei}.",
            ], 404);
        }

        $product = $productUnit->product;
        $stockRow = $product?->stockRow;

        if ($product === null || ! $product->isActive() || $stockRow === null) {
            return response()->json([
                'success' => false,
                'message' => "The product for IMEI {$imei} is inactive or unavailable for sale.",
            ], 422);
        }

        if ($productUnit->status === ProductUnitStatus::Sold) {
            return response()->json([
                'success' => false,
                'message' => "IMEI {$imei} has already been sold.",
            ], 422);
        }

        if ($productUnit->status === ProductUnitStatus::InTransit) {
            return response()->json([
                'success' => false,
                'message' => "IMEI {$imei} is currently in transit.",
            ], 422);
        }

        if (! StockTransferService::isInStockAt($productUnit, $location->id)) {
            $currentLoc = $productUnit->location?->name;
            $hint = $currentLoc ? " (currently at {$currentLoc})" : '';

            return response()->json([
                'success' => false,
                'message' => "IMEI {$imei} is not in stock at {$location->name}{$hint}.",
            ], 422);
        }

        $inOpenTransfer = $productUnit->transferItems()
            ->whereHas('transfer', static fn (Builder $q) => $q->whereIn('status', [
                StockTransferStatus::Draft->value,
                StockTransferStatus::InTransit->value,
            ]))
            ->exists();

        if ($inOpenTransfer) {
            return response()->json([
                'success' => false,
                'message' => "IMEI {$imei} is reserved in an open stock transfer.",
            ], 422);
        }

        $stockQty = self::resolveLocationStock($stockRow, $location->id);
        if ($stockQty <= 0) {
            return response()->json([
                'success' => false,
                'message' => "No saleable stock remaining for {$stockRow->displayName()} at {$location->name}.",
            ], 422);
        }

        $stockRow->setRelation('product', $product);
        $imeisByProduct = self::availableImeisByProduct(collect([$stockRow]), $location->id);

        return response()->json([
            'success' => true,
            'product_unit' => [
                'id' => (int) $productUnit->id,
                'imei_1' => $productUnit->imei_1,
                'imei_2' => $productUnit->imei_2,
                'label' => self::formatImeiLabel($productUnit->imei_1, $productUnit->imei_2),
            ],
            'unit' => self::unitPayload(collect([$stockRow]), [$stockRow->id => $stockQty], $imeisByProduct)[0],
        ]);
    }

    /**
     * The products this branch can sell, listed under the form's search bar.
     * The same list is filtered client-side while the user types, and a
     * barcode scan narrows it down by `search` — so the catalogue stays
     * visible instead of disappearing into a dropdown.
     */
    public function availableProducts(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SalesOrder::class);

        $location = $this->branchLocation($request);
        if ($location === null) {
            return response()->json([
                'success' => true,
                'location' => null,
                'units' => [],
            ]);
        }

        return response()->json([
            'success' => true,
            'location' => [
                'id' => (int) $location->id,
                'name' => $location->name,
            ],
            'units' => self::resolveUnitsPayloadForLocation($location, $request->string('search')->toString(), [], self::PICKER_LIMIT),
        ]);
    }

    /**
     * Resolve available units with branch stock, product specs, and available IMEIs.
     *
     * @param  array<int, int>  $unitIds
     * @return array<int, array<string, mixed>>
     */
    private static function resolveUnitsPayloadForLocation(Location $location, string $term, array $unitIds, int $limit): array
    {
        $units = self::unitsForLocation($location, $term, $unitIds)
            ->limit($limit)
            ->get();

        $quantities = self::resolveLocationStocksBatch($units, $location->id);
        $imeisByProduct = self::availableImeisByProduct($units, $location->id);

        return self::unitPayload($units, $quantities, $imeisByProduct);
    }

    /**
     * Units a branch can sell, ordered by product name and filtered by term
     * (matches product name, SKU, model, barcode, or available IMEI 1/2).
     *
     * @param  array<int, int>  $unitIds
     * @return Builder<Unit>
     */
    private static function unitsForLocation(Location $location, string $term, array $unitIds): Builder
    {
        $trimmed = trim($term);
        $normalizedImei = ProductUnit::normalizeImei($trimmed);

        return Unit::query()
            ->with(['product.brand', 'product.category'])
            ->when($trimmed !== '', function (Builder $query) use ($trimmed, $normalizedImei, $location): void {
                $query->where(function (Builder $outer) use ($trimmed, $normalizedImei, $location): void {
                    $outer->search($trimmed);

                    if ($normalizedImei !== null) {
                        $outer->orWhereHas('product.productUnits', function (Builder $pu) use ($normalizedImei, $location): void {
                            $pu->where('status', ProductUnitStatus::InStock->value)
                                ->where('location_id', $location->id)
                                ->where(function (Builder $im) use ($normalizedImei): void {
                                    $im->where('imei_1', 'like', "%{$normalizedImei}%")
                                        ->orWhere('imei_2', 'like', "%{$normalizedImei}%");
                                });
                        });
                    }
                });
            })
            ->when($unitIds !== [], fn (Builder $query) => $query->whereIn('units.id', $unitIds))
            ->whereIn('units.id', self::offeredUnitIdsQuery($location))
            ->orderBy(Product::query()->select('name')->whereColumn('products.id', 'units.product_id'))
            ->orderBy('units.id');
    }

    /**
     * Ids of the units offered at the branch: it holds a positive balance there.
     * Every branch sees strictly the stock stamped with its own location;
     * legacy unassigned rows are attributed to the Main Warehouse only.
     *
     * @return Builder<Unit>
     */
    private static function offeredUnitIdsQuery(Location $location): Builder
    {
        return Unit::query()
            ->select('units.id')
            ->where('units.quantity', '>', 0)
            ->whereIn('units.id', self::stockedUnitIdsQuery($location));
    }

    /**
     * Format a single or dual IMEI label for display.
     */
    private static function formatImeiLabel(?string $imei1, ?string $imei2): string
    {
        if (filled($imei1) && filled($imei2)) {
            return $imei1.' / '.$imei2;
        }

        return (string) ($imei1 ?: $imei2);
    }

    /**
     * Batch-load available (InStock, not reserved in open transfers) IMEI units
     * per product at the given location.
     *
     * @param  Collection<int, Unit>  $units
     * @return array<int, list<array{id: int, imei_1: ?string, imei_2: ?string, label: string}>>
     */
    private static function availableImeisByProduct($units, int $locationId): array
    {
        $productIds = $units->pluck('product_id')->filter()->unique()->values()->all();
        if ($productIds === []) {
            return [];
        }

        $productUnits = ProductUnit::query()
            ->whereIn('product_id', $productIds)
            ->where('location_id', $locationId)
            ->where('status', ProductUnitStatus::InStock->value)
            ->where(static function (Builder $q): void {
                $q->whereNotNull('imei_1')->orWhereNotNull('imei_2');
            })
            ->whereDoesntHave('transferItems.transfer', static fn (Builder $q) => $q->whereIn('status', [
                StockTransferStatus::Draft->value,
                StockTransferStatus::InTransit->value,
            ]))
            ->orderBy('id')
            ->get(['id', 'product_id', 'imei_1', 'imei_2']);

        $grouped = [];
        foreach ($productUnits as $pu) {
            $label = self::formatImeiLabel($pu->imei_1, $pu->imei_2);
            if ($label !== '') {
                $grouped[(int) $pu->product_id][] = [
                    'id' => (int) $pu->id,
                    'imei_1' => $pu->imei_1,
                    'imei_2' => $pu->imei_2,
                    'label' => $label,
                ];
            }
        }

        return $grouped;
    }

    /**
     * Shape the units for the picker payload with full product specs and IMEIs.
     *
     * @param  Collection<int, Unit>  $units
     * @param  array<int, int|float>  $quantities
     * @param  array<int, list<array{id: int, imei_1: ?string, imei_2: ?string, label: string}>>  $imeisByProduct
     * @return array<int, array<string, mixed>>
     */
    private static function unitPayload($units, array $quantities, array $imeisByProduct = []): array
    {
        return $units->map(function (Unit $unit) use ($quantities, $imeisByProduct): array {
            $product = $unit->product;
            $productId = (int) ($product?->id ?? 0);
            $productUnits = $imeisByProduct[$productId] ?? [];

            return [
                'id' => (int) $unit->id,
                'display_name' => $unit->displayName(),
                'brand_name' => $product?->brand?->name,
                'category_name' => $product?->category?->name,
                'model' => $product?->model,
                'storage' => $product?->storage,
                'color' => $product?->color,
                'sku' => $product?->product_id,
                'unit' => $unit->unit,
                'quantity' => (float) ($quantities[$unit->id] ?? 0),
                'sale_price' => (float) ($product?->sale_price ?? 0),
                'purchase_price' => (float) ($product?->purchase_price ?? 0),
                'barcode' => $product?->barcode,
                'imeis' => array_column($productUnits, 'label'),
                'product_units' => $productUnits,
            ];
        })->values()->all();
    }

    /**
     * The business location the logged-in user works in: their assigned
     * branch. Unrestricted users (Super Admin) default to the Main Warehouse
     * (or an explicitly requested active location) when unassigned.
     */
    private function branchLocation(Request $request): ?Location
    {
        $user = $request->user();
        if ($user === null) {
            return null;
        }

        if (! BranchScope::isRestricted($user)) {
            if ($request->filled('location_id')) {
                $selected = Location::query()->active()->find($request->integer('location_id'));
                if ($selected !== null) {
                    return $selected;
                }
            }

            if ($user->branch instanceof Location) {
                return $user->branch;
            }

            return Location::mainWarehouse() ?? Location::query()->active()->orderBy('name')->first();
        }

        $branchLocation = $user->branch;
        if ($branchLocation instanceof Location) {
            return $branchLocation;
        }

        $locationId = BranchScope::locationId($user);

        return $locationId !== null ? Location::query()->find($locationId) : null;
    }

    /**
     * Human readable branch name for the form header.
     */
    private static function branchName(?Location $location): string
    {
        return $location?->name ?? 'No branch assigned';
    }

    /**
     * Batched equivalent of {@see resolveLocationStock()} to avoid per-unit N+1 queries.
     *
     * @param  Collection<int, Unit>  $units
     * @return array<int, int>
     */
    private static function resolveLocationStocksBatch($units, int $locationId): array
    {
        $ids = $units->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return [];
        }

        $holdsCentralPool = StockService::holdsCentralPool($locationId);

        $locationTotals = StockMovement::query()
            ->selectRaw('unit_id, SUM(quantity) as qty')
            ->whereIn('unit_id', $ids)
            ->when($holdsCentralPool, function (Builder $query) use ($locationId) {
                $query->where(function (Builder $q) use ($locationId) {
                    $q->where('location_id', $locationId)
                        ->orWhereNull('location_id');
                });
            }, function (Builder $query) use ($locationId) {
                $query->where('location_id', $locationId);
            })
            ->groupBy('unit_id')
            ->pluck('qty', 'unit_id')
            ->all();

        $resolved = [];
        foreach ($units as $unit) {
            $uid = (int) $unit->id;
            $atLocation = max(0, (int) ($locationTotals[$uid] ?? 0));
            $resolved[$uid] = min(max(0, (int) $unit->quantity), $atLocation);
        }

        return $resolved;
    }

    /**
     * Unit ids holding a positive balance at the location, read the same way
     * resolveLocationStock() reads them (Main Warehouse also absorbs any legacy
     * rows with null location).
     *
     * @return Builder<StockMovement>
     */
    private static function stockedUnitIdsQuery(Location $location): Builder
    {
        return StockMovement::query()
            ->select('unit_id')
            ->where(function (Builder $query) use ($location): void {
                $query->where('location_id', $location->id)
                    ->when(
                        StockService::holdsCentralPool($location->id),
                        fn (Builder $inner) => $inner->orWhereNull('location_id')
                    );
            })
            ->groupBy('unit_id')
            ->havingRaw('SUM(quantity) > 0');
    }

    /**
     * Resolve the available quantity of a unit at a given business location.
     */
    public static function resolveLocationStock(Unit $unit, ?int $locationId): int
    {
        if ($locationId === null) {
            return max(0, (int) $unit->quantity);
        }

        return min(
            max(0, (int) $unit->quantity),
            StockService::availableForLocation($unit, $locationId)
        );
    }

    /**
     * Customer lookup for the order form's customer picker: matches name,
     * phone or customer code and returns each phone number and email so the
     * form can autofill them. Typed names that match nothing become new
     * customers on submit (see {@see CustomerResolver}).
     */
    public function searchCustomers(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SalesOrder::class);

        $term = $request->string('q')->toString();

        $customers = Customer::query()
            ->active()
            ->when($term !== '', fn (Builder $query) => $query->search($term))
            ->orderBy('name')
            ->limit(10)
            ->get(['id', 'name', 'mobile', 'tel_no', 'email']);

        return response()->json([
            'success' => true,
            'customers' => $customers->map(fn (Customer $customer) => [
                'id' => (int) $customer->id,
                'name' => $customer->name,
                'mobile' => $customer->mobile,
                'tel_no' => $customer->tel_no,
                'email' => $customer->email,
            ])->values()->all(),
        ]);
    }

    /**
     * Base query for the register with all filters applied.
     * Outlet Managers only see orders of their branch/location.
     */
    private function filteredQuery(Request $request): Builder
    {
        $search = trim($request->string('search')->toString());
        $customerFilter = trim($request->string('customer_id')->toString());
        $status = trim($request->string('status')->toString());
        $dateFrom = trim($request->string('date_from')->toString());
        $dateTo = trim($request->string('date_to')->toString());
        $locationFilter = trim($request->string('location_id')->toString());

        $query = SalesOrder::query()
            ->with(['customer', 'location', 'branch'])
            ->when($search !== '', fn (Builder $q) => $q->search($search))
            ->when($customerFilter === 'walkin', fn (Builder $q) => $q->whereNull('customer_id'))
            ->when($customerFilter !== '' && $customerFilter !== 'walkin' && (int) $customerFilter > 0, fn (Builder $q) => $q->where('customer_id', (int) $customerFilter))
            ->when($status !== '', fn (Builder $q) => $q->where('status', $status))
            ->when($dateFrom !== '', fn (Builder $q) => $q->where('order_date', '>=', $dateFrom.' 00:00:00'))
            ->when($dateTo !== '', fn (Builder $q) => $q->where('order_date', '<=', $dateTo.' 23:59:59'));

        $query = SalesScope::scopeQuery($query, $request->user());

        return $query->when(
            $locationFilter !== '' && (int) $locationFilter > 0 && ! SalesScope::isRestricted($request->user()),
            fn (Builder $q) => $q->where('location_id', (int) $locationFilter)
        );
    }

    /**
     * Summary numbers for the register cards.
     *
     * @return array{total: int, draft: int, confirmed: int, invoiced: int, cancelled: int, grand_total: float}
     */
    private function totals(Request $request): array
    {
        $base = $this->filteredQuery($request);

        $counts = (clone $base)->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $cancelled = SalesOrderStatus::Cancelled->value;

        $grandTotal = (float) (clone $base)->toBase()
            ->selectRaw('coalesce(sum(case when status != ? then grand_total else 0 end), 0) as grand_total', [$cancelled])
            ->value('grand_total');

        return [
            'total' => (int) $counts->sum(),
            'draft' => (int) ($counts['draft'] ?? 0),
            'confirmed' => (int) ($counts['confirmed'] ?? 0),
            'invoiced' => (int) ($counts['invoiced'] ?? 0),
            'cancelled' => (int) ($counts['cancelled'] ?? 0),
            'grand_total' => round($grandTotal, 2),
        ];
    }

    /**
     * Selected customer id of the form payload, or null when the customer is
     * being typed in as a new name.
     *
     * @param  array<string, mixed>  $validated
     */
    private static function customerId(array $validated): ?int
    {
        return (int) ($validated['customer_id'] ?? 0) ?: null;
    }

    /**
     * Persist the order line items.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function saveItems(SalesOrder $order, array $items): void
    {
        foreach ($items as $item) {
            $quantity = (int) $item['quantity'];
            $unitPrice = round((float) $item['unit_price'], 2);
            $discount = round((float) ($item['discount'] ?? 0), 2);

            $productUnitIds = array_values(array_unique(array_filter(array_map('intval', (array) ($item['product_unit_ids'] ?? [])))));

            $order->items()->create([
                'unit_id' => (int) $item['unit_id'],
                'product_unit_ids' => $productUnitIds !== [] ? $productUnitIds : null,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'discount' => $discount,
                'subtotal' => round(max(0, $quantity * $unitPrice - $discount), 2),
            ]);
        }
    }

    /**
     * Recompute the order totals from its stored line items.
     */
    private function recalculate(SalesOrder $order, float $taxRate, ?float $cartDiscount = null): void
    {
        $order->load('items');

        $itemDiscount = round((float) $order->items->sum('discount'), 2);
        $subtotal = round((float) $order->items->sum('subtotal'), 2);
        $cart = min($subtotal, max(0.0, round($cartDiscount ?? (float) ($order->cart_discount ?? 0), 2)));
        $taxableBase = max(0.0, round($subtotal - $cart, 2));
        $taxAmount = round($taxableBase * $taxRate / 100, 2);

        $order->update([
            'subtotal' => $subtotal,
            'discount_amount' => round($itemDiscount + $cart, 2),
            'cart_discount' => $cart,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'grand_total' => round($taxableBase + $taxAmount, 2),
        ]);
    }

    /**
     * Items submitted before a validation redirect, or the stored items of an
     * order being edited, shaped for the form grid.
     *
     * @return array<int, array<string, mixed>>
     */
    private function oldItems(?SalesOrder $order = null, ?int $locationId = null): array
    {
        $items = old('items');

        if (is_array($items) && $items !== []) {
            return array_values(array_map(function (array $row) use ($locationId) {
                $unit = Unit::query()->find((int) ($row['unit_id'] ?? 0));
                $productUnitIds = array_values(array_unique(array_filter(array_map('intval', (array) ($row['product_unit_ids'] ?? [])))));

                return [
                    'unit_id' => (int) ($row['unit_id'] ?? 0),
                    'product_name' => $unit?->displayName() ?? 'Unknown product',
                    'unit' => $unit?->unit ?? 'Pcs',
                    'stock' => $unit ? self::resolveLocationStock($unit, $locationId) : 0,
                    'quantity' => (int) ($row['quantity'] ?? 1),
                    'unit_price' => (float) ($row['unit_price'] ?? 0),
                    'discount' => (float) ($row['discount'] ?? 0),
                    'selected_units' => self::resolveSelectedUnitsPayload($productUnitIds),
                ];
            }, $items));
        }

        if ($order !== null) {
            return $order->items->map(fn ($item) => [
                'unit_id' => (int) $item->unit_id,
                'product_name' => $item->unit?->displayName() ?? 'Unknown product',
                'unit' => $item->unit?->unit ?? 'Pcs',
                'stock' => $item->unit ? self::resolveLocationStock($item->unit, (int) $order->location_id) : 0,
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
                'discount' => (float) $item->discount,
                'selected_units' => self::resolveSelectedUnitsPayload((array) ($item->product_unit_ids ?? [])),
            ])->values()->all();
        }

        return [];
    }

    /**
     * Hydrate selected ProductUnit chips for form re-population (old input / edit).
     *
     * @param  array<int, int>  $productUnitIds
     * @return list<array{id: int, imei_1: ?string, imei_2: ?string, label: string}>
     */
    private static function resolveSelectedUnitsPayload(array $productUnitIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productUnitIds))));
        if ($ids === []) {
            return [];
        }

        return ProductUnit::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get(['id', 'imei_1', 'imei_2'])
            ->map(static fn (ProductUnit $pu): array => [
                'id' => (int) $pu->id,
                'imei_1' => $pu->imei_1,
                'imei_2' => $pu->imei_2,
                'label' => self::formatImeiLabel($pu->imei_1, $pu->imei_2),
            ])
            ->values()
            ->all();
    }

    /**
     * Active customers with their current posted open-invoice due balance.
     *
     * @return Collection<int, Customer>
     */
    private static function customersWithDueSummary(): Collection
    {
        return Customer::query()
            ->active()
            ->withSum([
                'salesInvoices as outstanding_due' => static fn (Builder $q) => $q
                    ->where('status', SalesInvoiceStatus::Posted->value)
                    ->where('due_amount', '>', 0),
            ], 'due_amount')
            ->withCount([
                'salesInvoices as open_invoices_count' => static fn (Builder $q) => $q
                    ->where('status', SalesInvoiceStatus::Posted->value)
                    ->where('due_amount', '>', 0),
            ])
            ->orderBy('name')
            ->get();
    }

    /**
     * Allocate a customer's previous-due payment FIFO across their open posted
     * invoices and record it as a CustomerCollection.
     */
    private static function settlePreviousCustomerDue(
        Customer $customer,
        int $locationId,
        ?int $branchId,
        float $amountToPay,
        string $paymentMethod,
        string $orderNo,
        ?int $userId
    ): ?CustomerCollection {
        if ($amountToPay <= 0) {
            return null;
        }

        $openInvoices = SalesInvoice::query()
            ->where('customer_id', $customer->id)
            ->where('status', SalesInvoiceStatus::Posted->value)
            ->where('due_amount', '>', 0)
            ->orderBy('invoice_date')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $remaining = round($amountToPay, 2);
        $allocations = [];

        foreach ($openInvoices as $openInvoice) {
            if ($remaining <= 0) {
                break;
            }
            $due = round((float) $openInvoice->due_amount, 2);
            if ($due <= 0) {
                continue;
            }
            $apply = min($due, $remaining);
            $allocations[] = [
                'sales_invoice_id' => $openInvoice->id,
                'amount' => $apply,
            ];
            $remaining = round($remaining - $apply, 2);
        }

        if ($allocations === []) {
            return null;
        }

        $appliedTotal = round(array_sum(array_column($allocations, 'amount')), 2);
        $collectionMethod = $paymentMethod === PaymentMethod::Due->value ? PaymentMethod::Cash->value : $paymentMethod;

        $collection = CustomerCollection::create([
            'customer_id' => $customer->id,
            'collection_source' => 'office',
            'collection_date' => now(),
            'amount' => $appliedTotal,
            'method' => $collectionMethod,
            'note' => "Settled together with Sales Order {$orderNo}",
            'location_id' => $locationId,
            'branch_id' => $branchId,
            'created_by' => $userId,
        ]);

        foreach ($allocations as $row) {
            $collection->allocations()->create($row);
        }

        CustomerCollectionService::applyAllocations($collection);

        return $collection;
    }
}
