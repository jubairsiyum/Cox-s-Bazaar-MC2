<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\StockTransferStatus;
use App\Http\Requests\StockTransfer\StoreBranchStockRequestRequest;
use App\Models\Location;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockTransfer;
use App\Models\Unit;
use App\Services\AuditService;
use App\Services\BranchScope;
use App\Services\LowStockSuggestionService;
use App\Services\StockRequestNotifier;
use App\Services\StockTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * A branch asks another location (the warehouse or a brand shop) for stock.
 * The request is a stock transfer in the "requested" state: it moves no stock
 * until the source approves it through the regular transfer approval flow.
 */
class BranchStockRequestController extends Controller
{
    /**
     * Show the request form, optionally starting with the product the user
     * came from (?product=ID) and optional pre-selected source (?from=ID).
     */
    public function create(Request $request): View
    {
        $this->authorize('createRequest', StockTransfer::class);

        $branchId = BranchScope::locationId($request->user());
        abort_if($branchId === null, 403);

        $sources = Location::query()
            ->active()
            ->where('id', '!=', $branchId)
            ->orderBy('name')
            ->get();

        $items = old('items') !== null
            ? $this->hydrateItems(old('items'), $branchId)
            : $this->initialItems($request->integer('product'), $branchId);

        $requestedFrom = $request->integer('from');
        $selectedFromLocationId = match (true) {
            old('from_location_id') !== null => (string) old('from_location_id'),
            $requestedFrom > 0 && $sources->contains('id', $requestedFrom) => (string) $requestedFrom,
            default => (string) (LowStockSuggestionService::bestSourceIdForItems($items, $sources) ?? ''),
        };

        $pendingRequestsBySource = StockTransfer::query()
            ->where('is_request', true)
            ->whereNull('parent_transfer_id')
            ->where('status', StockTransferStatus::Requested)
            ->where('to_location_id', $branchId)
            ->withCount('items')
            ->latest('id')
            ->get()
            ->unique('from_location_id')
            ->mapWithKeys(fn (StockTransfer $transfer): array => [
                (int) $transfer->from_location_id => [
                    'id' => (int) $transfer->id,
                    'reference_no' => (string) $transfer->reference_no,
                    'items_count' => (int) $transfer->items_count,
                ],
            ])
            ->all();

        return view('stock-transfers.request', [
            'branchName' => $request->user()->branch?->name ?? 'Your branch',
            'sources' => $sources,
            'selectedFromLocationId' => $selectedFromLocationId,
            'items' => $items,
            'lowStockThreshold' => (int) Setting::get('low_stock_threshold', 5),
            'lowStockSuggestions' => LowStockSuggestionService::forUser($request->user(), 6),
            'pendingRequestsBySource' => $pendingRequestsBySource,
        ]);
    }

    /**
     * Search active catalog units for the stock request form, returning the
     * requesting branch's current stock and per-source availability.
     */
    public function searchUnits(Request $request): JsonResponse
    {
        $this->authorize('createRequest', StockTransfer::class);

        $branchId = BranchScope::locationId($request->user());
        abort_if($branchId === null, 403);

        $units = Unit::query()
            ->with(['product.brand', 'product.category'])
            ->whereHas('product', fn ($query) => $query->where('status', 'active'))
            ->search($request->string('q')->toString())
            ->orderBy(Product::query()->select('name')->whereColumn('products.id', 'units.product_id'))
            ->limit(10)
            ->get();

        return response()->json([
            'success' => true,
            'items' => LowStockSuggestionService::presentUnitsForRequest($units, $branchId)->values(),
        ]);
    }

    /**
     * Record the request: the requesting branch is always the acting user's
     * own location. If the branch already has a pending request to the same
     * source location, new items are normalized (merged) into that request
     * instead of creating duplicate request records.
     */
    public function store(StoreBranchStockRequestRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $items = StockTransferService::normalizeItems($validated['items']);
        $branchId = BranchScope::locationId($request->user());
        $fromLocationId = (int) $validated['from_location_id'];
        $incomingNote = trim((string) ($validated['additional_notes'] ?? ''));

        [$transfer, $mergedIntoExisting, $original] = DB::transaction(function () use ($request, $items, $branchId, $fromLocationId, $incomingNote): array {
            $existing = StockTransfer::query()
                ->where('is_request', true)
                ->whereNull('parent_transfer_id')
                ->where('status', StockTransferStatus::Requested)
                ->where('from_location_id', $fromLocationId)
                ->where('to_location_id', $branchId)
                ->latest('id')
                ->lockForUpdate()
                ->first();

            $merged = $existing !== null;
            $originalAttributes = $merged ? $existing->getOriginal() : [];

            $transfer = $existing ?? StockTransfer::create([
                'transfer_date' => now(),
                'status' => StockTransferStatus::Requested,
                'is_request' => true,
                'from_location_id' => $fromLocationId,
                'to_location_id' => $branchId,
                'shipping_charges' => 0,
                'total_amount' => 0,
                'additional_notes' => $incomingNote !== '' ? $incomingNote : null,
                'created_by' => $request->user()->id,
            ]);

            $existingItems = $transfer->items()->get()->keyBy('unit_id');

            StockTransferService::assertProductUnitsAvailableAtSource($fromLocationId, $items, $existing?->id);

            foreach ($items as $item) {
                $unit = Unit::query()->with('product')->findOrFail((int) $item['unit_id']);
                $productUnitIds = $item['product_unit_ids'] ?? [];
                $existingLine = $existingItems->get($unit->id);
                $newProductUnitIds = $existingLine === null
                    ? $productUnitIds
                    : array_values(array_diff(
                        $productUnitIds,
                        $existingLine->productUnits()->pluck('product_units.id')->map(fn ($id): int => (int) $id)->all()
                    ));
                $quantity = $productUnitIds !== [] ? count($newProductUnitIds) : (int) $item['quantity'];

                if ($quantity < 1) {
                    continue;
                }

                $unitPrice = round((float) ($unit->product?->purchase_price ?? 0), 2);

                if ($existingLine !== null) {
                    $combinedQty = (int) $existingLine->quantity + $quantity;
                    $combinedRequested = $existingLine->requestedQty() + $quantity;
                    $existingLine->update([
                        'quantity' => $combinedQty,
                        'requested_quantity' => $combinedRequested,
                        'unit_price' => $unitPrice,
                        'subtotal' => round($combinedQty * $unitPrice, 2),
                    ]);
                    $line = $existingLine;
                } else {
                    $line = $transfer->items()->create([
                        'unit_id' => $unit->id,
                        'quantity' => $quantity,
                        'requested_quantity' => $quantity,
                        'dispatched_quantity' => 0,
                        'received_quantity' => 0,
                        'unit_price' => $unitPrice,
                        'subtotal' => round($quantity * $unitPrice, 2),
                    ]);
                }

                if ($newProductUnitIds !== []) {
                    $line->productUnits()->attach($newProductUnitIds);
                }
            }

            $updates = [
                'total_amount' => round((float) $transfer->items()->sum('subtotal'), 2),
            ];

            if ($merged) {
                $updates['transfer_date'] = now();

                if ($incomingNote !== '') {
                    $existingNote = trim((string) ($transfer->additional_notes ?? ''));

                    if ($existingNote === '') {
                        $updates['additional_notes'] = $incomingNote;
                    } elseif (! str_contains($existingNote, $incomingNote)) {
                        $updates['additional_notes'] = mb_substr($existingNote."\n".$incomingNote, 0, 1000);
                    }
                }
            }

            $transfer->update($updates);

            return [$transfer, $merged, $originalAttributes];
        });

        if ($mergedIntoExisting) {
            AuditService::updated($transfer, $original, "Stock request '{$transfer->reference_no}' updated with additional requested items.");
        } else {
            AuditService::created($transfer, "Stock request '{$transfer->reference_no}' created.");
        }

        StockRequestNotifier::submitted($transfer);

        $message = $mergedIntoExisting
            ? "Added to your pending stock request '{$transfer->reference_no}'. Stock moves once {$transfer->fromLocation?->name} approves it."
            : "Stock request '{$transfer->reference_no}' sent. Stock moves once {$transfer->fromLocation?->name} approves it.";

        return redirect()->route('stock-transfers.show', $transfer)
            ->with('success', $message);
    }

    /**
     * The starting line for a product chosen on the products page.
     *
     * @return array<int, array<string, mixed>>
     */
    private function initialItems(int $productId, int $branchId): array
    {
        $product = $productId > 0 ? Product::query()->with(['stockRow.product.brand', 'stockRow.product.category'])->find($productId) : null;
        $unit = $product?->stockRow;

        if ($unit === null) {
            return [];
        }

        $presented = LowStockSuggestionService::presentUnitsForRequest([$unit], $branchId)->first();

        if ($presented === null) {
            return [];
        }

        return [
            [
                ...$presented,
                'quantity' => 1,
            ],
        ];
    }

    /**
     * Resolve product details and availability for the request line rows.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function hydrateItems(array $rows, int $branchId): array
    {
        $units = Unit::query()
            ->with(['product.brand', 'product.category'])
            ->whereIn('id', collect($rows)->pluck('unit_id')->filter()->unique()->all())
            ->get()
            ->keyBy('id');

        $presented = LowStockSuggestionService::presentUnitsForRequest($units, $branchId)->keyBy('unit_id');

        return collect($rows)
            ->map(function (array $row) use ($presented): array {
                $unitId = (int) ($row['unit_id'] ?? 0);
                $quantity = max(1, (int) ($row['quantity'] ?? 1));
                $meta = $presented->get($unitId);

                if ($meta === null) {
                    return [
                        'unit_id' => $unitId,
                        'product_id' => 0,
                        'product_code' => '',
                        'product_name' => 'Unknown product',
                        'brand_name' => null,
                        'category_name' => null,
                        'model' => null,
                        'photo_url' => null,
                        'unit' => '',
                        'branch_stock' => 0,
                        'availability' => [],
                        'sources' => [],
                        'best_source' => null,
                        'quantity' => $quantity,
                    ];
                }

                return [
                    ...$meta,
                    'quantity' => $quantity,
                ];
            })
            ->values()
            ->all();
    }
}
