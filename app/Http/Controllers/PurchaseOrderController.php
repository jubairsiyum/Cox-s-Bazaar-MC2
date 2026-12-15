<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ApprovalStatus;
use App\Enums\PurchaseStatus;
use App\Exports\PurchaseOrderExport;
use App\Http\Requests\PurchaseOrder\StorePurchaseOrderRequest;
use App\Http\Requests\PurchaseOrder\UpdatePurchaseOrderRequest;
use App\Models\Brand;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Unit;
use App\Services\AuditService;
use App\Services\InvoicePdfService;
use App\Services\LocationScope;
use App\Services\PurchaseReceiptService;
use App\Services\StockService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Purchases are the products received from suppliers.
 *
 * The "Add" form lives in the Purchase Orders section and records a receipt:
 * the lines are added to the catalog and stock as pending IMEI units right
 * away. The register of receipts lives in the Purchase Invoices section.
 * Payment is not recorded here. Products are grouped into supplier invoices in
 * the Supplier Due section, and payments clear those invoices.
 *
 * A receipt can be edited (header only) or deleted until one of its lines has
 * been put on a supplier invoice. Receipts from before this workflow keep their
 * recorded status as read-only history.
 */
class PurchaseOrderController extends Controller
{
    /**
     * Columns that the list can be sorted by.
     *
     * @var array<string>
     */
    protected const SORTABLE = ['order_date', 'reference_no', 'purchase_status', 'grand_total'];

    /**
     * Display the register of received purchases (Purchase Invoices section).
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', PurchaseOrder::class);

        $perPage = (int) $request->input('per_page', 25);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 25;
        }

        $sort = in_array($request->string('sort')->toString(), self::SORTABLE, true)
            ? $request->string('sort')->toString()
            : 'order_date';
        $direction = $request->string('direction')->toString() === 'asc' ? 'asc' : 'desc';

        $orders = $this->filteredQuery($request)
            ->withCount('invoiceItems')
            ->orderBy($sort, $direction)
            ->paginate($perPage)
            ->withQueryString();

        return view('purchase-invoices.index', [
            'orders' => $orders,
            'perPage' => $perPage,
            'sort' => $sort,
            'direction' => $direction,
            'totals' => $this->totals($request),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
            'locations' => $this->scopedLocations(),
        ]);
    }

    /**
     * Show the "Add Purchase" form (Purchase Orders section). Supports
     * optional restock prefill (?unit_id=..&qty=..&location_id=.. or ?items=..).
     */
    public function create(Request $request): View
    {
        $this->authorize('create', PurchaseOrder::class);

        $locations = $this->scopedLocations();
        $prefillRows = old('items') !== null
            ? collect(old('items', []))->all()
            : $this->prefillRestockRows($request);

        $order = new PurchaseOrder;

        if ($request->filled('location_id') && $locations->contains('id', $request->integer('location_id'))) {
            $order->location_id = $request->integer('location_id');
        } elseif ($prefillRows !== []) {
            $order->location_id = Location::mainWarehouse()?->id;
        }

        return view('purchase-orders.create', [
            'order' => $order,
            'suppliers' => Supplier::query()->orderBy('name')->get(),
            'locations' => $locations,
            'items' => $this->hydrateItems($prefillRows),
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Store a newly received purchase and post its stock.
     *
     * The lines become catalog products and stock (pending IMEI units) in the
     * same transaction. The supplier is not charged here; the products are
     * invoiced and paid in the Supplier Due section.
     */
    public function store(StorePurchaseOrderRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        if (! LocationScope::canAccess($request->user(), $validated['location_id'])) {
            return back()->withInput()->with('error', 'You cannot record a purchase for a location you cannot access.');
        }

        $items = $validated['items'];

        try {
            $order = DB::transaction(function () use ($request, $validated, $items) {
                $order = PurchaseOrder::create([
                    'reference_no' => $validated['reference_no'] ?? null,
                    'order_date' => $validated['order_date'],
                    'supplier_id' => $validated['supplier_id'],
                    'location_id' => $validated['location_id'],
                    'purchase_status' => PurchaseStatus::Received,
                    'approval_status' => ApprovalStatus::Approved,
                    'approved_by' => $request->user()->id,
                    'approved_at' => now(),
                    'subtotal' => 0,
                    'tax_rate' => $this->taxRate($validated),
                    'tax_amount' => 0,
                    'grand_total' => 0,
                    'paid_amount' => 0,
                    'document' => $this->storeDocument($request),
                    'created_by' => $request->user()->id,
                    'received_at' => now(),
                ]);

                $imeisByItemId = $this->saveItems($order, $items);
                $this->recalculate($order);

                PurchaseReceiptService::receive($order, $imeisByItemId);

                return [$order, $imeisByItemId];
            });
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        [$order, $imeisByItemId] = $order;
        $totalUnits = (int) $order->items()->sum('quantity');
        $scannedCount = array_sum(array_map('count', $imeisByItemId));
        $pendingCount = max(0, $totalUnits - $scannedCount);

        AuditService::created($order, "Purchase '{$order->reference_no}' received and stock added.");

        $message = match (true) {
            $scannedCount > 0 && $pendingCount === 0 => "Purchase '{$order->reference_no}' received. All {$scannedCount} units were added directly to stock with IMEI 1.",
            $scannedCount > 0 => "Purchase '{$order->reference_no}' received. {$scannedCount} units added to stock with IMEI 1 and {$pendingCount} pending IMEI units.",
            default => "Purchase '{$order->reference_no}' received. Stock was added as pending IMEI units. Enter the IMEIs from the Products section, then invoice it from Supplier Due.",
        };

        return redirect()->route('purchase-invoices.index')
            ->with('success', $message);
    }

    /**
     * Display the specified purchase.
     */
    public function show(Request $request, PurchaseOrder $purchaseOrder): View|RedirectResponse
    {
        $this->authorize('view', $purchaseOrder);

        if ($request->boolean('print')) {
            return redirect()->route('purchase-invoices.print', $purchaseOrder);
        }

        $purchaseOrder->load(['items.brand', 'items.product', 'items.unit.product', 'supplier', 'location', 'creator', 'invoiceItems.supplierInvoice']);

        return view('purchase-invoices.show', [
            'order' => $purchaseOrder,
        ]);
    }

    /**
     * Render the printable A4 Purchase Invoice (Main Warehouse e-Invoice design).
     */
    public function print(PurchaseOrder $purchaseOrder, InvoicePdfService $pdf): Response
    {
        $this->authorize('view', $purchaseOrder);

        return response($pdf->purchaseInvoicePrintHtml($purchaseOrder), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }

    /**
     * Render the Purchase Invoice as a downloadable PDF.
     */
    public function pdf(PurchaseOrder $purchaseOrder, InvoicePdfService $pdf): Response
    {
        $this->authorize('view', $purchaseOrder);

        return response($pdf->renderPurchaseInvoice($purchaseOrder), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$purchaseOrder->reference_no.'.pdf"',
        ]);
    }

    /**
     * Show the form for editing the header of a purchase.
     */
    public function edit(PurchaseOrder $purchaseOrder): View|RedirectResponse
    {
        $this->authorize('update', $purchaseOrder);

        if (! $this->isEditable($purchaseOrder)) {
            return redirect()->route('purchase-invoices.show', $purchaseOrder)
                ->with('error', $this->notEditableMessage($purchaseOrder));
        }

        return view('purchase-invoices.edit', [
            'order' => $purchaseOrder,
            'suppliers' => Supplier::query()->orderBy('name')->get(),
            'locations' => $this->scopedLocations(),
            'items' => $this->presentItems($purchaseOrder),
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /**
     * Update the header of a purchase. Its products stay as received.
     */
    public function update(UpdatePurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        if (! $this->isEditable($purchaseOrder)) {
            return back()->with('error', $this->notEditableMessage($purchaseOrder));
        }

        $original = $purchaseOrder->getOriginal();
        $validated = $request->validated();

        if (! LocationScope::canAccess($request->user(), $validated['location_id'])) {
            return back()->withInput()->with('error', 'You cannot move a purchase to a location you cannot access.');
        }

        DB::transaction(function () use ($purchaseOrder, $validated, $request) {
            $purchaseOrder->update([
                'reference_no' => ($validated['reference_no'] ?? null) ?: $purchaseOrder->reference_no,
                'order_date' => $validated['order_date'],
                'supplier_id' => $validated['supplier_id'],
                'location_id' => $validated['location_id'],
                'tax_rate' => $this->taxRate($validated),
                'document' => $this->storeDocument($request) ?? $purchaseOrder->document,
            ]);

            $this->recalculate($purchaseOrder);
        });

        $this->deleteReplacedDocument($request, $original);

        AuditService::updated($purchaseOrder, $original, "Purchase '{$purchaseOrder->reference_no}' updated.");

        return redirect()->route('purchase-invoices.index')
            ->with('success', "Purchase '{$purchaseOrder->reference_no}' updated successfully.");
    }

    /**
     * Delete a receipt and reverse its stock. Refused once any of its lines is
     * on a supplier invoice, or when its units already have IMEIs entered.
     */
    public function destroy(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->authorize('delete', $purchaseOrder);

        if ($purchaseOrder->invoiceItems()->exists()) {
            return back()->with('error', "Purchase '{$purchaseOrder->reference_no}' is already on a supplier invoice and cannot be deleted.");
        }

        try {
            DB::transaction(function () use ($purchaseOrder) {
                if ($purchaseOrder->purchase_status === PurchaseStatus::Received) {
                    PurchaseReceiptService::reverse($purchaseOrder);
                }

                if ($purchaseOrder->document) {
                    Storage::disk('local')->delete($purchaseOrder->document);
                    Storage::disk('public')->delete($purchaseOrder->document);
                }

                $purchaseOrder->delete();
            });
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        AuditService::deleted($purchaseOrder, "Purchase '{$purchaseOrder->reference_no}' deleted.");

        return redirect()->route('purchase-invoices.index')
            ->with('success', "Purchase '{$purchaseOrder->reference_no}' deleted successfully.");
    }

    /**
     * Search stock lines (products) for the purchase form.
     */
    public function searchUnits(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PurchaseOrder::class);

        return response()->json(['success' => true, 'items' => $this->searchUnitsPayload($request)]);
    }

    /**
     * Show clean PDF preview matching the reference layout.
     */
    public function pdfView(Request $request): View
    {
        $this->authorize('viewAny', PurchaseOrder::class);

        [$columns, $orders] = $this->exportData($request);

        return view('purchase-invoices.pdf', [
            'orders' => $orders,
            'columns' => $columns,
        ]);
    }

    /**
     * Show clean print layout matching the reference layout.
     */
    public function printView(Request $request): View
    {
        $this->authorize('viewAny', PurchaseOrder::class);

        [$columns, $orders] = $this->exportData($request);

        return view('purchase-invoices.print', [
            'orders' => $orders,
            'columns' => $columns,
        ]);
    }

    /**
     * Export purchases to Excel or CSV.
     */
    public function export(Request $request, string $format = 'xlsx'): BinaryFileResponse
    {
        $this->authorize('viewAny', PurchaseOrder::class);

        $search = $request->string('search')->toString();
        $columns = $request->string('columns')->toString();

        $filename = 'purchase_orders_'.now()->format('Y-m-d_His').'.'.($format === 'csv' ? 'csv' : 'xlsx');

        return Excel::download(
            new PurchaseOrderExport($search ?: null, $columns ?: null, $request->user()),
            $filename
        );
    }

    /**
     * Whether the receipt's header may still change: it must be received and
     * none of its lines may be on a supplier invoice yet. Legacy records from
     * before this workflow stay read-only.
     */
    private function isEditable(PurchaseOrder $order): bool
    {
        return $order->purchase_status === PurchaseStatus::Received
            && ! $order->invoiceItems()->exists();
    }

    private function notEditableMessage(PurchaseOrder $order): string
    {
        return $order->invoiceItems()->exists()
            ? "Purchase '{$order->reference_no}' is already on a supplier invoice and can no longer be changed."
            : "Purchase '{$order->reference_no}' is a legacy record and is read-only.";
    }

    /**
     * Base query for the listing with all filters applied.
     * Outlet Managers only see the purchases of their assigned location.
     */
    private function filteredQuery(Request $request): Builder
    {
        $query = PurchaseOrder::query()
            ->with(['supplier', 'location', 'creator'])
            ->when($request->filled('search'), fn ($q) => $q->search($request->string('search')->toString()))
            ->when($request->filled('supplier_id'), fn ($q) => $q->where('supplier_id', (int) $request->input('supplier_id')))
            ->when($request->filled('purchase_status'), fn ($q) => $q->where('purchase_status', $request->string('purchase_status')->toString()))
            ->when($request->filled('date_from'), fn ($q) => $q->where('order_date', '>=', Carbon::parse($request->string('date_from')->toString())->toDateString()))
            ->when($request->filled('date_to'), fn ($q) => $q->where('order_date', '<', Carbon::parse($request->string('date_to')->toString())->addDay()->toDateString()));

        $query = LocationScope::scopeQuery($query, $request->user());

        return $query->when($request->filled('location_id') && ! LocationScope::isRestricted($request->user()), fn ($q) => $q->where('location_id', (int) $request->input('location_id')));
    }

    /**
     * Locations the current user may purchase for.
     *
     * @return Collection<int, Location>
     */
    private function scopedLocations(): Collection
    {
        $query = Location::query()->active()->orderBy('name');

        $ids = LocationScope::accessibleLocationIds(Auth::user());

        if ($ids !== null) {
            $query->whereIn('id', $ids);
        }

        return $query->get();
    }

    /**
     * Summary numbers for the table footer.
     *
     * @return array{total: int, not_invoiced: int, grand_total: float}
     */
    private function totals(Request $request): array
    {
        $base = $this->filteredQuery($request);

        $sums = (clone $base)
            ->toBase()
            ->selectRaw('count(*) as total, coalesce(sum(grand_total), 0) as grand_total')
            ->first();

        $notInvoiced = (clone $base)->whereDoesntHave('invoiceItems')->count();

        return [
            'total' => (int) ($sums->total ?? 0),
            'not_invoiced' => $notInvoiced,
            'grand_total' => round((float) ($sums->grand_total ?? 0), 2),
        ];
    }

    /**
     * Resolve the visible columns and matching purchases for PDF / print views.
     *
     * @return array{0: array<string, string>, 1: \Illuminate\Database\Eloquent\Collection<int, PurchaseOrder>}
     */
    private function exportData(Request $request): array
    {
        $columnsParam = $request->string('columns')->toString();

        $availableColumns = [
            'order_date' => 'Date',
            'reference_no' => 'Reference No',
            'location' => 'Location',
            'supplier' => 'Supplier',
            'purchase_status' => 'Status',
            'grand_total' => 'Grand Total',
            'invoicing' => 'Invoicing',
            'added_by' => 'Added By',
        ];

        if ($columnsParam !== '') {
            $requested = array_filter(array_map('trim', explode(',', $columnsParam)));
            $columns = [];
            foreach ($requested as $col) {
                if (isset($availableColumns[$col])) {
                    $columns[$col] = $availableColumns[$col];
                }
            }
            if (empty($columns)) {
                $columns = $availableColumns;
            }
        } else {
            $columns = $availableColumns;
        }

        $orders = $this->filteredQuery($request)->withCount('invoiceItems')->orderBy('order_date', 'desc')->get();

        return [$columns, $orders];
    }

    /**
     * Product search results shared by the purchase forms. Quantities shown
     * are scoped to the acting user's own branch (strict branch isolation).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function searchUnitsPayload(Request $request): Collection
    {
        $units = Unit::query()
            ->with('product')
            ->search($request->string('q')->toString())
            ->orderBy(Product::query()->select('name')->whereColumn('products.id', 'units.product_id'))
            ->limit(10)
            ->get();

        $quantities = StockService::scopedQuantitiesFor($units, $request->user());

        return $units
            ->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'product_name' => $unit->displayName(),
                'unit' => $unit->unit,
                'quantity' => $quantities[$unit->id] ?? 0,
                'purchase_price' => (float) ($unit->product?->purchase_price ?? 0),
            ]);
    }

    /**
     * Build prefill line rows when launched from a restock button.
     *
     * @return array<int, array<string, mixed>>
     */
    private function prefillRestockRows(Request $request): array
    {
        $itemsInput = $request->input('items');

        if (is_array($itemsInput) && $itemsInput !== []) {
            return collect($itemsInput)
                ->filter(fn ($row): bool => is_array($row) && (int) ($row['unit_id'] ?? 0) > 0)
                ->map(fn (array $row): array => [
                    'unit_id' => (int) $row['unit_id'],
                    'quantity' => max(1, (int) ($row['quantity'] ?? 1)),
                ])
                ->values()
                ->all();
        }

        $unitId = $request->integer('unit_id');

        if ($unitId > 0) {
            return [[
                'unit_id' => $unitId,
                'quantity' => max(1, $request->integer('qty', 1)),
            ]];
        }

        return [];
    }

    /**
     * Shape line item rows for the form. Rows carry the typed brand, model and
     * variant; a stock line (restock prefill or legacy row) takes them from its
     * product where the row does not supply them.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function hydrateItems(array $rows): array
    {
        $units = Unit::query()
            ->with('product.brand')
            ->whereIn('id', collect($rows)->pluck('unit_id')->filter()->unique()->all())
            ->get()
            ->keyBy('id');

        return collect($rows)->map(function (array $row) use ($units) {
            $unit = $units->get((int) ($row['unit_id'] ?? 0));
            $product = $unit?->product;
            $unitPrice = array_key_exists('unit_price', $row)
                ? (float) $row['unit_price']
                : (float) ($product?->purchase_price ?? 0);

            $imeis = array_values(array_filter(array_map(
                static fn (mixed $v): ?string => is_string($v) ? ProductUnit::normalizeImei($v) : null,
                (array) ($row['imeis'] ?? [])
            )));

            return [
                'unit_id' => $unit?->id,
                'brand_name' => (string) ($row['brand_name'] ?? $product?->brand?->name ?? ''),
                'model' => (string) ($row['model'] ?? $product?->model ?? $product?->name ?? ''),
                'storage' => (string) ($row['storage'] ?? $product?->storage ?? ''),
                'color' => (string) ($row['color'] ?? $product?->color ?? ''),
                'quantity' => max(1, (int) ($row['quantity'] ?? 1)),
                'unit_price' => $unitPrice,
                'imeis' => $imeis,
            ];
        })->values()->all();
    }

    /**
     * Line items of an existing purchase shaped for the form.
     *
     * @return array<int, array<string, mixed>>
     */
    private function presentItems(PurchaseOrder $purchaseOrder): array
    {
        $purchaseOrder->loadMissing(['items.brand', 'items.unit.product.brand']);

        return $purchaseOrder->items->map(function (PurchaseOrderItem $item): array {
            $product = $item->unit?->product;

            return [
                'unit_id' => $item->product_id === null ? $item->unit_id : null,
                'brand_name' => (string) ($item->brand?->name ?? $item->brand_name ?? $product?->brand?->name ?? ''),
                'model' => (string) ($item->model ?? $product?->model ?? $product?->name ?? ''),
                'storage' => (string) ($item->storage ?? $product?->storage ?? ''),
                'color' => (string) ($item->color ?? $product?->color ?? ''),
                'quantity' => (int) $item->quantity,
                'unit_price' => (float) $item->unit_price,
            ];
        })->values()->all();
    }

    /**
     * Persist the line items of a purchase with computed subtotals, and return
     * normalized IMEI 1 lists keyed by each created PurchaseOrderItem id.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, list<string>>
     */
    private function saveItems(PurchaseOrder $order, array $items): array
    {
        $imeisByItemId = [];

        foreach ($items as $item) {
            $quantity = (int) $item['quantity'];
            $unitPrice = round((float) $item['unit_price'], 2);

            $created = $order->items()->create([
                'product_id' => $this->optionalId($item['product_id'] ?? null),
                'unit_id' => $this->optionalId($item['unit_id'] ?? null),
                'brand_id' => $this->optionalId($item['brand_id'] ?? null),
                'brand_name' => trim((string) $item['brand_name']),
                'model' => trim((string) $item['model']),
                'storage' => $this->optionalText($item['storage'] ?? null),
                'color' => $this->optionalText($item['color'] ?? null),
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => round($quantity * $unitPrice, 2),
            ]);

            $normalizedImeis = array_values(array_filter(array_map(
                static fn (mixed $v): ?string => is_string($v) ? ProductUnit::normalizeImei($v) : null,
                (array) ($item['imeis'] ?? [])
            )));

            if ($normalizedImeis !== []) {
                $imeisByItemId[$created->id] = $normalizedImeis;
            }
        }

        return $imeisByItemId;
    }

    /**
     * A submitted id as an int, or null when the field was left blank.
     */
    private function optionalId(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    /**
     * A submitted text value trimmed, or null when blank.
     */
    private function optionalText(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /**
     * Recompute subtotal, tax and grand total from the stored line items.
     */
    private function recalculate(PurchaseOrder $order): void
    {
        $subtotal = round((float) $order->items()->sum('subtotal'), 2);
        $taxAmount = round($subtotal * (float) $order->tax_rate / 100, 2);

        $order->update([
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'grand_total' => round($subtotal + $taxAmount, 2),
        ]);
    }

    /**
     * Purchase tax percentage submitted with the form.
     *
     * @param  array<string, mixed>  $validated
     */
    private function taxRate(array $validated): float
    {
        return round((float) ($validated['tax_rate'] ?? 0), 2);
    }

    /**
     * Stream the attached purchase document to an authorized user.
     */
    public function document(PurchaseOrder $purchaseOrder): StreamedResponse
    {
        $this->authorize('view', $purchaseOrder);

        $path = $purchaseOrder->document;
        abort_if($path === null || $path === '', 404);

        $disk = match (true) {
            Storage::disk('local')->exists($path) => 'local',
            Storage::disk('public')->exists($path) => 'public',
            default => null,
        };

        abort_if($disk === null, 404);

        return Storage::disk($disk)->download($path, basename($path), [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Store the uploaded document on the private disk and return its path.
     */
    private function storeDocument(Request $request): ?string
    {
        return $request->hasFile('document')
            ? $request->file('document')->store('purchase-documents', 'local')
            : null;
    }

    /**
     * Remove the previous document when a replacement was uploaded.
     *
     * @param  array<string, mixed>  $original
     */
    private function deleteReplacedDocument(Request $request, array $original): void
    {
        $previous = $original['document'] ?? null;

        if ($previous && $request->hasFile('document')) {
            Storage::disk('local')->delete($previous);
            Storage::disk('public')->delete($previous);
        }
    }
}
