<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\SalesInvoiceStatus;
use App\Enums\SalesOrderStatus;
use App\Exceptions\DayClosedException;
use App\Exceptions\InsufficientStockException;
use App\Http\Requests\SalesOrder\ConfirmSalesOrderPaymentRequest;
use App\Http\Requests\SalesOrder\StoreSalesOrderRequest;
use App\Http\Requests\SalesOrder\UpdateSalesOrderRequest;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Services\AuditService;
use App\Services\BranchScope;
use App\Services\CustomerResolver;
use App\Services\SalesInvoiceService;
use App\Services\SalesScope;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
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
     */
    public function create(Request $request): View
    {
        $this->authorize('create', SalesOrder::class);

        return view('sales-orders.create', [
            'customers' => Customer::query()->active()->orderBy('name')->get(),
            'locations' => Location::query()->active()->orderBy('name')->get(['id', 'name']),
            'rows' => $this->oldItems(),
            'defaultLocationId' => old('location_id') ?: Auth::user()?->branch_id,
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

        if (! SalesScope::canAccess($request->user(), $validated['location_id'])) {
            return back()->withInput()->with('error', 'You can only create orders for your own branch/location.');
        }

        $order = DB::transaction(function () use ($request, $validated) {
            $customer = CustomerResolver::resolveOrCreate(
                self::customerId($validated),
                $validated['customer_name'] ?? null,
                $validated['mobile_no'] ?? null,
                $validated['customer_email'] ?? null,
                $request->user()?->id
            );

            $order = SalesOrder::create([
                'order_date' => $validated['order_date'],
                'expected_date' => $validated['expected_date'] ?? null,
                'customer_id' => $customer->id,
                'location_id' => $validated['location_id'],
                // The creator's branch: the branch of their assigned outlet.
                'branch_id' => $request->user()?->branch?->branch_id,
                'status' => SalesOrderStatus::Draft,
                'tax_rate' => (float) ($validated['tax_rate'] ?? 0),
                'note' => $validated['note'] ?? null,
                'created_by' => $request->user()?->id,
            ]);

            $this->saveItems($order, $validated['items']);
            $this->recalculate($order, (float) ($validated['tax_rate'] ?? 0));

            return $order;
        });

        AuditService::created($order, "Sales order '{$order->order_no}' created.");

        return redirect()->route('sales-orders.show', $order)
            ->with('success', "Sales order '{$order->order_no}' created. Confirm the payment to generate the invoice.");
    }

    /**
     * Display the specified sales order.
     */
    public function show(SalesOrder $salesOrder): View
    {
        $this->authorize('view', $salesOrder);

        $salesOrder->load(['items.unit', 'customer', 'location', 'branch', 'creator', 'invoices']);

        return view('sales-orders.show', [
            'order' => $salesOrder,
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
            'customers' => Customer::query()->active()->orderBy('name')->get(),
            'locations' => Location::query()->active()->orderBy('name')->get(['id', 'name']),
            'rows' => $this->oldItems($salesOrder),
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

        if (! SalesScope::canAccess($request->user(), $validated['location_id'])) {
            return back()->withInput()->with('error', 'You can only keep orders on your own branch/location.');
        }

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
                'expected_date' => $validated['expected_date'] ?? null,
                'customer_id' => $customer->id,
                'location_id' => $validated['location_id'],
                'tax_rate' => (float) ($validated['tax_rate'] ?? 0),
                'note' => $validated['note'] ?? null,
            ]);

            $this->recalculate($salesOrder, (float) ($validated['tax_rate'] ?? 0));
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
            [$order, $invoice] = DB::transaction(function () use ($salesOrder, $validated, $request) {
                $invoice = SalesInvoiceService::generateFromOrder($salesOrder, $request->user()?->id);

                $salesOrder->update([
                    'payment_method' => $validated['payment_method'],
                    'paid_at' => now(),
                ]);

                return [$salesOrder, $invoice];
            });
        } catch (InsufficientStockException|DayClosedException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        AuditService::updated($order, $original, "Payment confirmed for sales order '{$order->order_no}'.");
        AuditService::created($invoice, "Sales invoice '{$invoice->invoice_no}' generated from sales order '{$order->order_no}'.");
        AuditService::posted($invoice, "Sales invoice '{$invoice->invoice_no}' posted. Stock issued.");

        return redirect()->route('sales-orders.show', $order)
            ->with('success', "Payment confirmed. Invoice '{$invoice->invoice_no}' generated — paid in full.");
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
     * scoped to the stock available at the selected business location.
     */
    public function searchUnits(Request $request): JsonResponse
    {
        $this->authorize('viewAny', SalesOrder::class);

        $user = $request->user();
        $requestedLocationId = $request->filled('location_id') ? (int) $request->input('location_id') : null;

        if (SalesScope::isRestricted($user)) {
            if ($requestedLocationId !== null && ! SalesScope::canAccess($user, $requestedLocationId)) {
                abort(403, 'You do not have access to the selected location.');
            }

            $locationId = BranchScope::locationId($user);
            if ($locationId === null) {
                return response()->json([
                    'success' => true,
                    'units' => [],
                ]);
            }
        } else {
            $locationId = $requestedLocationId;
        }

        $term = $request->string('search')->toString();
        $unitIds = array_values(array_filter(array_map('intval', (array) $request->input('unit_ids', []))));

        // The picker offers only products stocked at the selected business
        // location. Until any location-specific movement is posted, stock is
        // still the global opening stock, so nothing is split by location yet.
        $location = $locationId !== null ? Location::query()->find($locationId) : null;

        $units = Unit::query()
            ->with('product')
            ->search($term)
            ->when($unitIds !== [], fn (Builder $query) => $query->whereIn('units.id', $unitIds))
            ->when(
                $location !== null && self::hasAnyLocationMovements(),
                fn (Builder $query) => $query->whereIn('units.id', self::stockedUnitIdsQuery($location))
            )
            ->orderBy(Product::query()->select('name')->whereColumn('products.id', 'units.product_id'))
            ->limit(max(count($unitIds), $term === '' ? 30 : 20))
            ->get();

        $quantities = $locationId !== null
            ? self::resolveLocationStocksBatch($units, $locationId)
            : StockService::scopedQuantitiesFor($units, $user);

        return response()->json([
            'success' => true,
            'units' => $units->map(fn (Unit $unit) => [
                'id' => (int) $unit->id,
                'display_name' => $unit->displayName(),
                'unit' => $unit->unit,
                'quantity' => (float) ($quantities[$unit->id] ?? 0),
                'sale_price' => (float) ($unit->product?->sale_price ?? 0),
                'barcode' => $unit->product?->barcode,
            ])->values()->all(),
        ]);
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

        $unitsWithLocationMovements = StockMovement::query()
            ->whereIn('unit_id', $ids)
            ->whereNotNull('location_id')
            ->distinct()
            ->pluck('unit_id')
            ->map(fn ($id) => (int) $id)
            ->flip()
            ->all();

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

            if (! isset($unitsWithLocationMovements[$uid])) {
                $resolved[$uid] = (int) $unit->quantity;
            } elseif (! array_key_exists($uid, $locationTotals)) {
                $resolved[$uid] = $holdsCentralPool ? (int) $unit->quantity : 0;
            } else {
                $resolved[$uid] = max(0, (int) $locationTotals[$uid]);
            }
        }

        return $resolved;
    }

    /**
     * Whether the system tracks stock per location at all. Until the first
     * location-specific movement is posted, quantities are read from the
     * unit's global opening stock (see {@see resolveLocationStock()}), so the
     * picker must not hide products that have no per-location ledger yet.
     */
    private static function hasAnyLocationMovements(): bool
    {
        return StockMovement::query()->whereNotNull('location_id')->exists();
    }

    /**
     * Unit ids holding stock rows at the location, read the same way
     * resolveLocationStock() reads them: only the Main Warehouse also holds
     * the unassigned opening movements.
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
            });
    }

    /**
     * Resolve the available quantity of a unit at a given business location.
     */
    public static function resolveLocationStock(Unit $unit, ?int $locationId): int
    {
        if ($locationId === null) {
            return (int) $unit->quantity;
        }

        $holdsCentralPool = StockService::holdsCentralPool($locationId);

        // Check whether any location-specific movements exist for this unit across the system
        $hasAnyLocationMovements = StockMovement::query()
            ->where('unit_id', $unit->id)
            ->whereNotNull('location_id')
            ->exists();

        // If no location-specific transfers/movements have been posted yet across the system,
        // fallback to the global opening stock on the unit.
        if (! $hasAnyLocationMovements) {
            return (int) $unit->quantity;
        }

        // Location-specific movements exist:
        // For the Main Warehouse, sum warehouse movements plus unassigned opening movements.
        // For other branches/locations, sum movements for this specific location only.
        $hasLocationMovements = StockMovement::query()
            ->where('unit_id', $unit->id)
            ->when($holdsCentralPool, function ($query) use ($locationId) {
                $query->where(function ($q) use ($locationId) {
                    $q->where('location_id', $locationId)
                        ->orWhereNull('location_id');
                });
            }, function ($query) use ($locationId) {
                $query->where('location_id', $locationId);
            })
            ->exists();

        if (! $hasLocationMovements) {
            return $holdsCentralPool ? (int) $unit->quantity : 0;
        }

        $stock = (int) StockMovement::query()
            ->where('unit_id', $unit->id)
            ->when($holdsCentralPool, function ($query) use ($locationId) {
                $query->where(function ($q) use ($locationId) {
                    $q->where('location_id', $locationId)
                        ->orWhereNull('location_id');
                });
            }, function ($query) use ($locationId) {
                $query->where('location_id', $locationId);
            })
            ->sum('quantity');

        return max(0, $stock);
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

            $order->items()->create([
                'unit_id' => (int) $item['unit_id'],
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
    private function recalculate(SalesOrder $order, float $taxRate): void
    {
        $order->load('items');

        $discount = round((float) $order->items->sum('discount'), 2);
        $subtotal = round((float) $order->items->sum('subtotal'), 2);
        $taxAmount = round($subtotal * $taxRate / 100, 2);

        $order->update([
            'subtotal' => $subtotal,
            'discount_amount' => $discount,
            'tax_rate' => $taxRate,
            'tax_amount' => $taxAmount,
            'grand_total' => round($subtotal + $taxAmount, 2),
        ]);
    }

    /**
     * Items submitted before a validation redirect, or the stored items of an
     * order being edited, shaped for the form grid.
     *
     * @return array<int, array<string, mixed>>
     */
    private function oldItems(?SalesOrder $order = null): array
    {
        $items = old('items');

        if (is_array($items) && $items !== []) {
            $locationId = old('location_id') ? (int) old('location_id') : null;

            return array_values(array_map(function (array $row) use ($locationId) {
                $unit = Unit::query()->find((int) ($row['unit_id'] ?? 0));

                return [
                    'unit_id' => (int) ($row['unit_id'] ?? 0),
                    'product_name' => $unit?->displayName() ?? 'Unknown product',
                    'unit' => $unit?->unit ?? 'Pcs',
                    'stock' => $unit ? self::resolveLocationStock($unit, $locationId) : 0,
                    'quantity' => (int) ($row['quantity'] ?? 1),
                    'unit_price' => (float) ($row['unit_price'] ?? 0),
                    'discount' => (float) ($row['discount'] ?? 0),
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
            ])->values()->all();
        }

        return [];
    }
}
