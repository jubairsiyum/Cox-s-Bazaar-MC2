<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\LocationType;
use App\Enums\StockTransferStatus;
use App\Exceptions\InsufficientStockException;
use App\Exports\StockTransferExport;
use App\Helpers\Money;
use App\Http\Requests\StockTransfer\StoreStockTransferRequest;
use App\Http\Requests\StockTransfer\UpdateStockTransferRequest;
use App\Models\DsrProfile;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Setting;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\Unit;
use App\Services\AuditService;
use App\Services\DsrOperationsService;
use App\Services\InvoicePdfService;
use App\Services\LocationScope;
use App\Services\NotificationService;
use App\Services\PurchaseApprovalNotifier;
use App\Services\StockRequestNotifier;
use App\Services\StockService;
use App\Services\StockTransferService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class StockTransferController extends Controller
{
    /**
     * Columns that the list can be sorted by.
     *
     * @var array<string>
     */
    protected const SORTABLE = ['reference_no', 'transfer_date', 'status', 'shipping_charges', 'total_amount', 'additional_notes'];

    /**
     * Display a listing of stock transfers.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', StockTransfer::class);

        $perPage = (int) $request->input('per_page', 25);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 25;
        }

        $sort = in_array($request->string('sort')->toString(), self::SORTABLE, true)
            ? $request->string('sort')->toString()
            : 'transfer_date';
        $direction = $request->string('direction')->toString() === 'asc' ? 'asc' : 'desc';

        $query = StockTransfer::query()
            ->with(['fromLocation', 'toLocation', 'toDsrProfile.user', 'parentRequest'])
            ->withCount(['items', 'dispatches'])
            ->when($request->filled('search'), fn ($q) => $q->search($request->string('search')->toString()));

        // Outlet Managers see the transfers leaving or arriving at their location.
        $ids = LocationScope::accessibleLocationIds($request->user());
        if ($ids !== null) {
            $query->where(fn ($q) => $q->whereIn('from_location_id', $ids)->orWhereIn('to_location_id', $ids));
        }

        // Locations are merged into branches: the selected value is an outlet
        // location, matched on either side of the transfer.
        $query->when($request->filled('branch'), function ($q) use ($request) {
            $locationId = $request->integer('branch');

            $q->where(fn ($inner) => $inner->where('from_location_id', $locationId)->orWhere('to_location_id', $locationId));
        });

        $transfers = $query
            ->orderBy($sort, $direction)
            ->paginate($perPage)
            ->withQueryString();

        return view('stock-transfers.index', [
            'transfers' => $transfers,
            'perPage' => $perPage,
            'sort' => $sort,
            'direction' => $direction,
            'locations' => LocationScope::scopeQuery(Location::query()->active(), $request->user(), 'id')->orderBy('name')->get(),
        ]);
    }

    /**
     * Show the form for creating a new stock transfer.
     */
    public function create(Request $request): View
    {
        $this->authorize('create', StockTransfer::class);

        $stockTransfer = new StockTransfer;

        // Branch-card shortcut: pre-fill the destination branch and default
        // the source to the Main Warehouse, dispatching immediately.
        if ($request->filled('to_location_id')) {
            $stockTransfer->to_location_id = (int) $request->integer('to_location_id');
            $stockTransfer->from_location_id = $this->mainWarehouseId();
            $stockTransfer->status = StockTransferStatus::InTransit;
        }

        $statuses = collect(StockTransferStatus::options())
            ->only(collect(StockTransferStatus::creatable())->map(fn (StockTransferStatus $status) => $status->value)->all());

        if ($request->filled('to_location_id')) {
            $statuses[StockTransferStatus::InTransit->value] = 'In Transit (auto-dispatch shortcut)';
        }

        return view('stock-transfers.create', [
            'stockTransfer' => $stockTransfer,
            'locations' => $this->scopedLocations(),
            'destinationLocations' => Location::query()->active()->orderBy('name')->get(),
            'representatives' => DsrProfile::query()->with('user')->where('status', 'active')->whereHas('user', fn ($query) => $query->where('status', 'active'))->orderBy('representative_type')->orderBy('dsr_no')->get(),
            'statuses' => $statuses->all(),
            'items' => $this->hydrateItems(collect(old('items', []))->all()),
        ]);
    }

    /**
     * Store a newly created stock transfer in storage.
     */
    public function store(StoreStockTransferRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $items = StockTransferService::normalizeItems($validated['items']);
        $shipping = round((float) ($validated['shipping_charges'] ?? 0), 2);

        try {
            $transfer = DB::transaction(function () use ($request, $validated, $items, $shipping) {
                $transfer = StockTransfer::create([
                    'reference_no' => $validated['reference_no'] ?? null,
                    'transfer_date' => $validated['transfer_date'],
                    'status' => $validated['status'],
                    'from_location_id' => $validated['from_location_id'],
                    'to_location_id' => $validated['to_location_id'],
                    'to_dsr_profile_id' => $validated['to_dsr_profile_id'] ?? null,
                    'shipping_charges' => $shipping,
                    'total_amount' => $this->itemsTotal($items) + $shipping,
                    'additional_notes' => $validated['additional_notes'] ?? null,
                    'created_by' => $request->user()->id,
                ]);

                StockTransferService::assertAvailableAtSource((int) $validated['from_location_id'], $items, $transfer->id);

                $this->saveItems($transfer, $items);

                if ($transfer->status->hasLeftSource()) {
                    $this->syncDispatchedQuantities($transfer);
                }

                StockTransferService::applyStatusChange($transfer, null, $transfer->status);

                return $transfer;
            });
        } catch (InsufficientStockException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        AuditService::created($transfer, "Stock transfer '{$transfer->reference_no}' created.");

        $this->notifyReceivers(
            $transfer,
            "Stock transfer '{$transfer->reference_no}' awaits your approval.",
            sprintf(
                '%s → %s · %d line(s) · %s, submitted by %s.',
                $transfer->fromLocation?->name ?? 'Unknown location',
                $transfer->recipientName(),
                $transfer->items()->count(),
                Money::format($transfer->total_amount),
                $request->user()?->name ?? 'Unknown user'
            ),
            'warning'
        );

        return redirect()->route('stock-transfers.index')
            ->with('success', "Stock transfer '{$transfer->reference_no}' created successfully.");
    }

    /**
     * Show the form for editing the specified stock transfer.
     */
    public function edit(StockTransfer $stockTransfer): View
    {
        $this->authorize('update', $stockTransfer);
        abort_if($stockTransfer->is_request, 403, 'Stock requests are decided by their source and cannot be edited.');

        $itemsEditable = $stockTransfer->status === StockTransferStatus::Draft;

        $items = $itemsEditable && $this->oldItems() !== []
            ? $this->hydrateItems($this->oldItems())
            : $this->presentItems($stockTransfer);

        // "Received" is only reachable through the receiving manager's approval.
        $statuses = collect(StockTransferStatus::transitionsFrom($stockTransfer->status))
            ->reject(fn (StockTransferStatus $status) => $status === StockTransferStatus::Received
                && $stockTransfer->status !== StockTransferStatus::Received)
            ->mapWithKeys(fn (StockTransferStatus $status) => [$status->value => $status->label()])
            ->all();

        return view('stock-transfers.edit', [
            'stockTransfer' => $stockTransfer,
            'locations' => $this->scopedLocations(),
            'destinationLocations' => Location::query()->active()->orderBy('name')->get(),
            'representatives' => DsrProfile::query()->with('user')->where('status', 'active')->whereHas('user', fn ($query) => $query->where('status', 'active'))->orderBy('representative_type')->orderBy('dsr_no')->get(),
            'statuses' => $statuses,
            'itemsEditable' => $itemsEditable,
            'items' => $items,
        ]);
    }

    /**
     * Update the specified stock transfer in storage.
     */
    public function update(UpdateStockTransferRequest $request, StockTransfer $stockTransfer): RedirectResponse
    {
        abort_if($stockTransfer->is_request, 403, 'Stock requests are decided by their source and cannot be edited.');

        $original = $stockTransfer->getOriginal();
        $validated = $request->validated();
        $shipping = round((float) ($validated['shipping_charges'] ?? 0), 2);
        $fromStatus = StockTransferStatus::from((string) $stockTransfer->getRawOriginal('status'));

        try {
            $fromStatus = DB::transaction(function () use ($stockTransfer, $validated, $shipping) {
                $locked = StockTransfer::query()->whereKey($stockTransfer->id)->lockForUpdate()->firstOrFail();
                $lockedFromStatus = StockTransferStatus::from((string) $locked->getRawOriginal('status'));
                $itemsEditable = $locked->status === StockTransferStatus::Draft;
                $items = $itemsEditable ? StockTransferService::normalizeItems($validated['items']) : [];

                if ($itemsEditable) {
                    StockTransferService::assertAvailableAtSource((int) $validated['from_location_id'], $items, $locked->id);

                    $locked->items()->delete();
                    $this->saveItems($locked, $items);
                }

                $itemsTotal = $itemsEditable
                    ? $this->itemsTotal($items)
                    : (float) $locked->items()->sum('subtotal');

                $locked->update([
                    'reference_no' => $validated['reference_no'] ?: $locked->reference_no,
                    'transfer_date' => $validated['transfer_date'],
                    'status' => $validated['status'],
                    'from_location_id' => $validated['from_location_id'],
                    'to_location_id' => $validated['to_location_id'],
                    'to_dsr_profile_id' => $validated['to_dsr_profile_id'] ?? null,
                    'shipping_charges' => $shipping,
                    'total_amount' => $itemsTotal + $shipping,
                    'additional_notes' => $validated['additional_notes'] ?? null,
                ]);

                if (! $lockedFromStatus->hasLeftSource() && $locked->status->hasLeftSource()) {
                    $this->syncDispatchedQuantities($locked);
                }

                StockTransferService::applyStatusChange($locked, $lockedFromStatus, $locked->status);

                return $lockedFromStatus;
            });
        } catch (InsufficientStockException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        $stockTransfer->refresh();

        AuditService::updated($stockTransfer, $original, "Stock transfer '{$stockTransfer->reference_no}' updated.");

        if ($fromStatus !== $stockTransfer->status) {
            $this->notifyStatusChange($stockTransfer, $fromStatus);
        }

        return redirect()->route('stock-transfers.index')
            ->with('success', "Stock transfer '{$stockTransfer->reference_no}' updated successfully.");
    }

    /**
     * Remove the specified stock transfer from storage.
     */
    public function destroy(StockTransfer $stockTransfer): RedirectResponse
    {
        $this->authorize('delete', $stockTransfer);

        $blockedReason = DB::transaction(function () use ($stockTransfer): ?string {
            $locked = StockTransfer::query()->whereKey($stockTransfer->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === StockTransferStatus::Requested) {
                abort(403, 'A pending stock request must be approved or rejected before it can be deleted.');
            }

            if ($locked->status === StockTransferStatus::InTransit) {
                return "Stock transfer '{$locked->reference_no}' is in transit. Cancel it before deleting.";
            }

            if ($locked->status === StockTransferStatus::Received) {
                return "Received stock transfer '{$locked->reference_no}' cannot be deleted because stock has already been posted to the destination.";
            }

            $locked->delete();

            return null;
        });

        if ($blockedReason !== null) {
            return back()->with('error', $blockedReason);
        }

        AuditService::deleted($stockTransfer, "Stock transfer '{$stockTransfer->reference_no}' deleted.");

        return redirect()->route('stock-transfers.index')
            ->with('success', "Stock transfer '{$stockTransfer->reference_no}' deleted successfully.");
    }

    /**
     * Dispatch a stock transfer or stock request: the source location packs
     * and ships the items. Status moves to InTransit and stock is deducted
     * from the source location, but has not arrived at the destination yet.
     */
    public function dispatch(StockTransfer $stockTransfer): RedirectResponse
    {
        $this->authorize('dispatch', $stockTransfer);

        $original = $stockTransfer->getOriginal();

        try {
            $processed = DB::transaction(function () use ($stockTransfer): bool {
                $locked = StockTransfer::query()->whereKey($stockTransfer->id)->lockForUpdate()->firstOrFail();

                if (! in_array($locked->status, [StockTransferStatus::Draft, StockTransferStatus::Requested], true)) {
                    return false;
                }

                $fromStatus = StockTransferStatus::from((string) $locked->getRawOriginal('status'));

                StockTransferService::assertAvailableAtSource(
                    (int) $locked->from_location_id,
                    $locked->items()->orderBy('id')->with('productUnits')->get()
                        ->map(fn (StockTransferItem $item) => $this->sourceCheckRow($item, (int) $item->quantity))
                        ->values()
                        ->all(),
                    $locked->id
                );

                $locked->update([
                    'status' => StockTransferStatus::InTransit,
                ]);

                foreach ($locked->items as $item) {
                    $item->update(['dispatched_quantity' => $locked->is_request ? $item->requestedQty() : (int) $item->quantity]);
                }

                StockTransferService::applyStatusChange($locked, $fromStatus, StockTransferStatus::InTransit);

                return true;
            });
        } catch (InsufficientStockException|ValidationException $e) {
            return back()->with('error', $e instanceof ValidationException
                ? collect($e->errors())->flatten()->first()
                : $e->getMessage());
        }

        if (! $processed) {
            return back()->with('error', "Stock transfer '{$stockTransfer->reference_no}' cannot be dispatched.");
        }

        $stockTransfer->refresh();

        AuditService::updated($stockTransfer, $original, "Stock transfer '{$stockTransfer->reference_no}' dispatched (In Transit).");

        if ($stockTransfer->is_request) {
            StockRequestNotifier::dispatched($stockTransfer, Auth::user());

            return redirect()->route('stock-transfers.show', $stockTransfer)
                ->with('success', "Stock request '{$stockTransfer->reference_no}' dispatched (In Transit). Stock will be added once {$stockTransfer->toLocation?->name} confirms receipt.");
        }

        $this->notifyCreator(
            $stockTransfer,
            "Stock transfer '{$stockTransfer->reference_no}' dispatched.",
            sprintf(
                'Items from %s are now in transit to %s.',
                $stockTransfer->fromLocation?->name ?? 'Source location',
                $stockTransfer->recipientName()
            ),
            'info'
        );

        $this->notifyReceivers(
            $stockTransfer,
            "Stock transfer '{$stockTransfer->reference_no}' dispatched (In Transit).",
            sprintf(
                'Items from %s are on the way to %s. Please confirm receipt once items arrive.',
                $stockTransfer->fromLocation?->name ?? 'Source location',
                $stockTransfer->recipientName()
            ),
            'warning'
        );

        return redirect()->route('stock-transfers.index')
            ->with('success', "Stock transfer '{$stockTransfer->reference_no}' has been dispatched and is now In Transit.");
    }

    /**
     * Approve / advance a transfer or request:
     * - For a pending Stock Request (Requested): the source / SA dispatches all
     *   remaining requested stock -> moves to InTransit (deducts from source,
     *   awaiting branch manager receipt).
     * - For an InTransit transfer or request: the receiving branch manager
     *   confirms receipt -> moves to Received (adds stock to destination and
     *   syncs parent request received quantities if it is a partial shipment).
     * - For a Draft transfer: receives directly as before.
     */
    public function approve(Request $request, StockTransfer $stockTransfer, DsrOperationsService $dsrOperations): RedirectResponse
    {
        $this->authorize('approve', $stockTransfer);

        $original = $stockTransfer->getOriginal();

        try {
            $result = DB::transaction(function () use ($stockTransfer, $request, $dsrOperations): array {
                $locked = StockTransfer::query()->whereKey($stockTransfer->id)->lockForUpdate()->firstOrFail();

                if (! in_array($locked->status, [StockTransferStatus::Draft, StockTransferStatus::InTransit, StockTransferStatus::Requested], true)) {
                    return ['from' => null, 'shipment' => null];
                }

                $lockedFromStatus = StockTransferStatus::from((string) $locked->getRawOriginal('status'));

                if ($locked->isRepresentativeTransfer() && in_array($lockedFromStatus, [StockTransferStatus::Draft, StockTransferStatus::InTransit], true)) {
                    if ($lockedFromStatus === StockTransferStatus::Draft) {
                        $items = $locked->items()->orderBy('id')->with('productUnits')->get();
                        StockTransferService::assertAvailableAtSource(
                            (int) $locked->from_location_id,
                            $items->map(fn (StockTransferItem $item) => $this->sourceCheckRow($item, (int) $item->quantity))->values()->all(),
                            $locked->id
                        );
                        $locked->update(['status' => StockTransferStatus::InTransit]);
                        foreach ($items as $item) {
                            $item->update(['dispatched_quantity' => (int) $item->quantity]);
                        }
                        StockTransferService::applyStatusChange($locked, StockTransferStatus::Draft, StockTransferStatus::InTransit);
                    }

                    $dsrOperations->receiveTransfer($locked, $request->input('received_quantities', []), (int) Auth::id());
                    $locked->update([
                        'status' => StockTransferStatus::Received,
                        'approved_by' => Auth::id(),
                        'approved_at' => now(),
                    ]);

                    return ['from' => $lockedFromStatus, 'to' => StockTransferStatus::Received, 'shipment' => $locked];
                }

                // Stock request approved by source/SA: dispatch (In Transit), never skip to Received!
                if ($lockedFromStatus === StockTransferStatus::Requested) {
                    if ($locked->dispatches()->exists()) {
                        return $this->dispatchRemainingAsChild($locked);
                    }

                    $items = $locked->items()->orderBy('id')->with('productUnits')->get();
                    StockTransferService::assertAvailableAtSource(
                        (int) $locked->from_location_id,
                        $items->map(fn (StockTransferItem $item) => $this->sourceCheckRow($item, $item->remainingToSendQty()))
                            ->filter(fn (array $row): bool => $row['quantity'] > 0)
                            ->values()
                            ->all(),
                        $locked->id
                    );

                    $locked->update([
                        'status' => StockTransferStatus::InTransit,
                        'approved_by' => Auth::id(),
                        'approved_at' => now(),
                    ]);

                    foreach ($items as $item) {
                        $item->update(['dispatched_quantity' => $item->requestedQty()]);
                    }

                    StockTransferService::applyStatusChange($locked, StockTransferStatus::Requested, StockTransferStatus::InTransit);

                    return ['from' => $lockedFromStatus, 'to' => StockTransferStatus::InTransit, 'shipment' => $locked];
                }

                // Draft transfer (non-request) still validates source stock before receiving.
                if ($lockedFromStatus === StockTransferStatus::Draft) {
                    StockTransferService::assertAvailableAtSource(
                        (int) $locked->from_location_id,
                        $locked->items()->orderBy('id')->with('productUnits')->get()
                            ->map(fn (StockTransferItem $item) => $this->sourceCheckRow($item, (int) $item->quantity))
                            ->values()
                            ->all(),
                        $locked->id
                    );
                }

                // Receive all child InTransit shipments if this parent request was fulfilled via child dispatches.
                if ($locked->dispatches()->exists()) {
                    $pendingDispatches = $locked->dispatches()
                        ->where('status', StockTransferStatus::InTransit)
                        ->with('items')
                        ->lockForUpdate()
                        ->get();

                    if ($pendingDispatches->isEmpty()) {
                        return ['from' => null, 'shipment' => null];
                    }

                    foreach ($pendingDispatches as $child) {
                        $child->update([
                            'status' => StockTransferStatus::Received,
                            'approved_by' => Auth::id(),
                            'approved_at' => now(),
                        ]);

                        foreach ($child->items as $childItem) {
                            $childItem->update([
                                'dispatched_quantity' => max($childItem->dispatchedQty(), (int) $childItem->quantity),
                                'received_quantity' => (int) $childItem->quantity,
                            ]);
                        }

                        StockTransferService::applyStatusChange($child, StockTransferStatus::InTransit, StockTransferStatus::Received);
                        $this->syncParentRequestOnReceipt($child);
                    }

                    return ['from' => $lockedFromStatus, 'to' => StockTransferStatus::Received, 'shipment' => $locked];
                }

                $locked->update([
                    'status' => StockTransferStatus::Received,
                    'approved_by' => Auth::id(),
                    'approved_at' => now(),
                ]);

                foreach ($locked->items as $item) {
                    $item->update([
                        'dispatched_quantity' => max($item->dispatchedQty(), (int) $item->quantity),
                        'received_quantity' => (int) $item->quantity,
                    ]);
                }

                StockTransferService::applyStatusChange($locked, $lockedFromStatus, StockTransferStatus::Received);

                if ($locked->parent_transfer_id !== null) {
                    $this->syncParentRequestOnReceipt($locked);
                }

                return ['from' => $lockedFromStatus, 'to' => StockTransferStatus::Received, 'shipment' => $locked];
            });
        } catch (InsufficientStockException|ValidationException $e) {
            return back()->with('error', $e instanceof ValidationException
                ? collect($e->errors())->flatten()->first()
                : $e->getMessage());
        }

        $fromStatus = $result['from'];

        if ($fromStatus === null) {
            return back()->with('error', "Stock transfer '{$stockTransfer->reference_no}' can no longer be approved.");
        }

        $stockTransfer->refresh();

        if (($result['to'] ?? null) === StockTransferStatus::InTransit) {
            /** @var StockTransfer $shipment */
            $shipment = $result['shipment'];

            AuditService::updated($stockTransfer, $original, "Stock request '{$stockTransfer->reference_no}' dispatched (In Transit).");
            StockRequestNotifier::dispatched($shipment, Auth::user(), $stockTransfer);

            return redirect()->route('stock-transfers.show', $stockTransfer)
                ->with('success', "Stock request '{$stockTransfer->reference_no}' dispatched (In Transit). Stock will be added once {$stockTransfer->toLocation?->name} confirms receipt.");
        }

        AuditService::updated($stockTransfer, $original, "Stock transfer '{$stockTransfer->reference_no}' approved and received.");

        if ($stockTransfer->is_request) {
            StockRequestNotifier::approved($stockTransfer, Auth::user());

            if ($stockTransfer->parent_transfer_id !== null) {
                return redirect()->route('stock-transfers.show', $stockTransfer->parent_transfer_id)
                    ->with('success', "Incoming shipment '{$stockTransfer->reference_no}' received at {$stockTransfer->toLocation?->name}.");
            }

            return redirect()->route('stock-transfers.index')
                ->with('success', "Stock request '{$stockTransfer->reference_no}' received at {$stockTransfer->toLocation?->name}.");
        }

        $this->notifyCreator(
            $stockTransfer,
            "Stock transfer '{$stockTransfer->reference_no}' received.",
            sprintf(
                'Your transfer %s → %s was accepted and received by %s.',
                $stockTransfer->fromLocation?->name ?? 'Unknown location',
                $stockTransfer->recipientName(),
                Auth::user()?->name ?? 'the receiving manager'
            ),
            'success'
        );

        $recipientProfile = $stockTransfer->isRepresentativeTransfer()
            ? DsrProfile::query()
                ->whereKey($stockTransfer->to_dsr_profile_id)
                ->where('user_id', Auth::id())
                ->first()
            : null;

        if ($recipientProfile !== null && $recipientProfile->user !== null) {
            NotificationService::notify(
                $recipientProfile->user,
                "Incoming stock '{$stockTransfer->reference_no}' received.",
                sprintf(
                    'Received from %s into your hand-stock ledger.',
                    $stockTransfer->fromLocation?->name ?? 'Main Warehouse'
                ),
                route('dsrs.stock', $recipientProfile),
                'success'
            );
        }

        if ($recipientProfile !== null) {
            return redirect()->route('dsrs.stock-transfers', $recipientProfile)
                ->with('success', "Stock transfer '{$stockTransfer->reference_no}' accepted. Your assigned stock has been updated.");
        }

        return redirect()->route('stock-transfers.index')
            ->with('success', "Stock transfer '{$stockTransfer->reference_no}' approved. It now shows as Received for you and Delivered for the sender.");
    }

    /**
     * Adjust and dispatch whichever requested products (and quantities) are
     * available at the source location as an In-Transit shipment. The original
     * request keeps the permanent record of Requested vs Sent vs Received vs
     * Remaining, and stock is only added to the branch when the branch manager
     * confirms receipt.
     */
    public function approveAvailable(Request $request, StockTransfer $stockTransfer): RedirectResponse
    {
        $this->authorize('approve', $stockTransfer);

        if (! $stockTransfer->is_request || $stockTransfer->status !== StockTransferStatus::Requested) {
            return back()->with('error', 'Adjust & send is only supported for pending stock requests.');
        }

        $requestedQuantities = $request->validate([
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['nullable', 'integer', 'min:0'],
        ])['quantities'] ?? null;

        $original = $stockTransfer->getOriginal();

        try {
            $outcome = DB::transaction(function () use ($stockTransfer, $requestedQuantities): array {
                $locked = StockTransfer::query()->whereKey($stockTransfer->id)->lockForUpdate()->firstOrFail();

                if (! $locked->is_request || $locked->status !== StockTransferStatus::Requested) {
                    return ['status' => 'not_pending'];
                }

                $items = $locked->items()->orderBy('id')->get();
                $unitIds = $items->pluck('unit_id')->unique()->sort()->values()->all();
                Unit::query()->whereIn('id', $unitIds)->orderBy('id')->lockForUpdate()->get();

                $fromLocationId = (int) $locked->from_location_id;
                $dispatchedLines = [];
                $remainingAfterTotal = 0;

                foreach ($items as $item) {
                    $remainingBefore = $item->remainingToSendQty();
                    if ($remainingBefore <= 0) {
                        continue;
                    }

                    $available = max(0, StockService::availableForLocation((int) $item->unit_id, $fromLocationId));
                    $desired = is_array($requestedQuantities) && array_key_exists((string) $item->unit_id, $requestedQuantities)
                        ? min($remainingBefore, max(0, (int) $requestedQuantities[(string) $item->unit_id]))
                        : $remainingBefore;

                    $take = min($desired, $available);
                    $remainingAfter = $remainingBefore - $take;
                    $remainingAfterTotal += $remainingAfter;

                    if ($take > 0) {
                        $dispatchedLines[] = [
                            'item' => $item,
                            'unit_id' => (int) $item->unit_id,
                            'quantity' => $take,
                            'requested_quantity' => $item->requestedQty(),
                            'unit_price' => (float) $item->unit_price,
                        ];
                    }
                }

                if ($dispatchedLines === []) {
                    return ['status' => 'none_available'];
                }

                $hasPriorDispatches = $locked->dispatches()->exists();

                // Single full dispatch with no prior child shipments: advance the request itself to InTransit.
                if ($remainingAfterTotal === 0 && ! $hasPriorDispatches) {
                    foreach ($dispatchedLines as $line) {
                        $line['item']->update(['dispatched_quantity' => $line['requested_quantity']]);
                    }

                    $locked->update([
                        'status' => StockTransferStatus::InTransit,
                        'approved_by' => Auth::id(),
                        'approved_at' => now(),
                    ]);

                    StockTransferService::applyStatusChange($locked, StockTransferStatus::Requested, StockTransferStatus::InTransit);

                    return ['status' => 'fully_dispatched', 'shipment' => $locked];
                }

                // Partial / adjusted dispatch (or subsequent dispatch): create an InTransit child shipment
                // while keeping all original requested lines intact on the parent request.
                $shipment = StockTransfer::create([
                    'transfer_date' => now(),
                    'status' => StockTransferStatus::InTransit,
                    'is_request' => true,
                    'parent_transfer_id' => $locked->id,
                    'from_location_id' => $locked->from_location_id,
                    'to_location_id' => $locked->to_location_id,
                    'shipping_charges' => 0,
                    'total_amount' => $this->itemsTotal($dispatchedLines),
                    'additional_notes' => "Dispatched from {$locked->reference_no}",
                    'created_by' => $locked->created_by,
                    'approved_by' => Auth::id(),
                    'approved_at' => now(),
                ]);

                foreach ($dispatchedLines as $line) {
                    $qty = (int) $line['quantity'];
                    $price = round((float) $line['unit_price'], 2);

                    $childItem = $shipment->items()->create([
                        'unit_id' => $line['unit_id'],
                        'quantity' => $qty,
                        'requested_quantity' => $line['requested_quantity'],
                        'dispatched_quantity' => $qty,
                        'received_quantity' => 0,
                        'unit_price' => $price,
                        'subtotal' => round($qty * $price, 2),
                    ]);

                    StockTransferService::handOverProductUnits($line['item'], $childItem, $qty);

                    $line['item']->update([
                        'dispatched_quantity' => $line['item']->dispatchedQty() + $qty,
                    ]);
                }

                StockTransferService::applyStatusChange($shipment, null, StockTransferStatus::InTransit);

                if ($remainingAfterTotal === 0) {
                    $locked->update(['status' => StockTransferStatus::InTransit]);
                }

                return ['status' => 'partially_dispatched', 'shipment' => $shipment];
            });
        } catch (InsufficientStockException|ValidationException $e) {
            return back()->with('error', $e instanceof ValidationException
                ? collect($e->errors())->flatten()->first()
                : $e->getMessage());
        }

        if ($outcome['status'] === 'not_pending') {
            return back()->with('error', "Stock request '{$stockTransfer->reference_no}' is no longer pending.");
        }

        if ($outcome['status'] === 'none_available') {
            $fromName = $stockTransfer->fromLocation?->name ?? 'the source location';

            return back()->with('error', "No stock is currently available at {$fromName} for any remaining item.");
        }

        /** @var StockTransfer $shipment */
        $shipment = $outcome['shipment'];
        $dispatchedUnits = (int) $shipment->items()->sum('quantity');

        $stockTransfer->refresh();

        if ($outcome['status'] === 'fully_dispatched') {
            AuditService::updated($stockTransfer, $original, "Stock request '{$stockTransfer->reference_no}' dispatched (In Transit).");
            StockRequestNotifier::dispatched($shipment, Auth::user(), $stockTransfer);

            return redirect()->route('stock-transfers.show', $stockTransfer)
                ->with('success', "Dispatched {$dispatchedUnits} unit(s) for '{$stockTransfer->reference_no}' (In Transit). Stock will be added once {$stockTransfer->toLocation?->name} confirms receipt.");
        }

        AuditService::created($shipment, "Dispatched {$dispatchedUnits} unit(s) for '{$stockTransfer->reference_no}' via '{$shipment->reference_no}' (In Transit).");
        AuditService::updated($stockTransfer, $original, "Stock request '{$stockTransfer->reference_no}' partially dispatched via '{$shipment->reference_no}'.");
        StockRequestNotifier::dispatched($shipment, Auth::user(), $stockTransfer);

        return redirect()->route('stock-transfers.show', $stockTransfer)
            ->with('success', "Dispatched {$dispatchedUnits} unit(s) via '{$shipment->reference_no}' (In Transit). {$stockTransfer->toLocation?->name} can now view and receive the incoming items on this request.");
    }

    /**
     * Reject an incoming transfer: the receiving manager turns the request
     * down. Any dispatched stock returns to the sending location. A stock
     * request is turned down by its source with a reason; nothing has moved
     * for it, so nothing returns.
     */
    public function reject(Request $request, StockTransfer $stockTransfer): RedirectResponse
    {
        $this->authorize('reject', $stockTransfer);

        $reason = $stockTransfer->is_request
            ? $request->validate(['reason' => ['required', 'string', 'max:500']])['reason']
            : null;

        $original = $stockTransfer->getOriginal();

        $processed = DB::transaction(function () use ($stockTransfer, $reason): bool {
            $locked = StockTransfer::query()->whereKey($stockTransfer->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [StockTransferStatus::Draft, StockTransferStatus::InTransit, StockTransferStatus::Requested], true)) {
                return false;
            }

            $fromStatus = StockTransferStatus::from((string) $locked->getRawOriginal('status'));

            $locked->update([
                'status' => StockTransferStatus::Rejected,
                'rejection_reason' => $reason,
            ]);

            StockTransferService::applyStatusChange($locked, $fromStatus, StockTransferStatus::Rejected);

            return true;
        });

        if (! $processed) {
            return back()->with('error', "Stock transfer '{$stockTransfer->reference_no}' can no longer be rejected.");
        }

        $stockTransfer->refresh();

        AuditService::updated($stockTransfer, $original, "Stock transfer '{$stockTransfer->reference_no}' rejected.");

        if ($stockTransfer->is_request) {
            StockRequestNotifier::rejected($stockTransfer, Auth::user(), $reason);

            return redirect()->route('stock-transfers.index')
                ->with('success', "Stock request '{$stockTransfer->reference_no}' rejected.");
        }

        $this->notifyCreator(
            $stockTransfer,
            "Stock transfer '{$stockTransfer->reference_no}' rejected.",
            sprintf(
                'Your transfer %s → %s was rejected by %s. Any dispatched stock has been returned.',
                $stockTransfer->fromLocation?->name ?? 'Unknown location',
                $stockTransfer->recipientName(),
                Auth::user()?->name ?? 'the receiving manager'
            ),
            'error'
        );

        return redirect()->route('stock-transfers.index')
            ->with('success', "Stock transfer '{$stockTransfer->reference_no}' rejected.");
    }

    /**
     * Withdraw a pending stock request: the requesting branch calls it back
     * before the source decides. No stock has moved, so nothing is reversed.
     */
    public function withdraw(Request $request, StockTransfer $stockTransfer): RedirectResponse
    {
        $this->authorize('withdraw', $stockTransfer);
        abort_unless((int) $stockTransfer->created_by === (int) $request->user()?->id, 403);

        $original = $stockTransfer->getOriginal();

        $stockTransfer->update(['status' => StockTransferStatus::Cancelled]);

        AuditService::updated($stockTransfer, $original, "Stock request '{$stockTransfer->reference_no}' withdrawn by the requesting branch.");

        StockRequestNotifier::withdrawn($stockTransfer, $request->user());

        return redirect()->route('stock-transfers.index')
            ->with('success', "Stock request '{$stockTransfer->reference_no}' withdrawn.");
    }

    /**
     * Cancel a transfer: the sending manager calls off a pending transfer
     * before it is received. Any dispatched stock returns to the source.
     */
    public function cancel(StockTransfer $stockTransfer): RedirectResponse
    {
        $this->authorize('cancel', $stockTransfer);

        $original = $stockTransfer->getOriginal();

        $processed = DB::transaction(function () use ($stockTransfer): bool {
            $locked = StockTransfer::query()->whereKey($stockTransfer->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, [StockTransferStatus::Draft, StockTransferStatus::InTransit], true)) {
                return false;
            }

            $fromStatus = StockTransferStatus::from((string) $locked->getRawOriginal('status'));

            $locked->update(['status' => StockTransferStatus::Cancelled]);

            StockTransferService::applyStatusChange($locked, $fromStatus, StockTransferStatus::Cancelled);

            if ($locked->parent_transfer_id !== null && $fromStatus === StockTransferStatus::InTransit) {
                $this->rollbackParentDispatchOnCancel($locked);
            }

            return true;
        });

        if (! $processed) {
            return back()->with('error', "Stock transfer '{$stockTransfer->reference_no}' can no longer be cancelled.");
        }

        $stockTransfer->refresh();

        AuditService::updated($stockTransfer, $original, "Stock transfer '{$stockTransfer->reference_no}' cancelled by the sending side.");

        $this->notifyReceivers(
            $stockTransfer,
            "Stock transfer '{$stockTransfer->reference_no}' cancelled.",
            sprintf(
                'The transfer %s → %s was cancelled by %s.',
                $stockTransfer->fromLocation?->name ?? 'Unknown location',
                $stockTransfer->recipientName(),
                Auth::user()?->name ?? 'the sending manager'
            ),
            'info'
        );

        return redirect()->route('stock-transfers.index')
            ->with('success', "Stock transfer '{$stockTransfer->reference_no}' cancelled.");
    }

    /**
     * Dispatch the remaining unfulfilled lines of a partially-fulfilled request
     * as a child In-Transit shipment.
     *
     * @return array{from: StockTransferStatus, to: StockTransferStatus, shipment: StockTransfer}
     */
    private function dispatchRemainingAsChild(StockTransfer $parent): array
    {
        $items = $parent->items()->orderBy('id')->with('productUnits')->get();
        $remaining = $items
            ->map(fn ($item) => ['item' => $item, 'unit_id' => $item->unit_id, 'quantity' => $item->remainingToSendQty()])
            ->filter(fn (array $row): bool => $row['quantity'] > 0)
            ->values();

        StockTransferService::assertAvailableAtSource(
            (int) $parent->from_location_id,
            $remaining->map(fn (array $row): array => $this->sourceCheckRow($row['item'], $row['quantity']))->all(),
            $parent->id
        );

        $shipment = StockTransfer::create([
            'transfer_date' => now(),
            'status' => StockTransferStatus::InTransit,
            'is_request' => true,
            'parent_transfer_id' => $parent->id,
            'from_location_id' => $parent->from_location_id,
            'to_location_id' => $parent->to_location_id,
            'shipping_charges' => 0,
            'total_amount' => 0,
            'additional_notes' => "Remaining items dispatched from {$parent->reference_no}",
            'created_by' => $parent->created_by,
            'approved_by' => Auth::id(),
            'approved_at' => now(),
        ]);

        $total = 0.0;

        foreach ($remaining as $row) {
            $parentItem = $row['item'];
            $qty = (int) $row['quantity'];
            $price = round((float) $parentItem->unit_price, 2);
            $subtotal = round($qty * $price, 2);

            $childItem = $shipment->items()->create([
                'unit_id' => $parentItem->unit_id,
                'quantity' => $qty,
                'requested_quantity' => $parentItem->requestedQty(),
                'dispatched_quantity' => $qty,
                'received_quantity' => 0,
                'unit_price' => $price,
                'subtotal' => $subtotal,
            ]);

            StockTransferService::handOverProductUnits($parentItem, $childItem, $qty);

            $parentItem->update(['dispatched_quantity' => $parentItem->requestedQty()]);
            $total += $subtotal;
        }

        $shipment->update(['total_amount' => round($total, 2)]);
        $parent->update(['status' => StockTransferStatus::InTransit]);

        StockTransferService::applyStatusChange($shipment, null, StockTransferStatus::InTransit);

        return ['from' => StockTransferStatus::Requested, 'to' => StockTransferStatus::InTransit, 'shipment' => $shipment];
    }

    /**
     * When a child shipment is received by the branch manager, add its received
     * quantities to the parent request and mark the parent Received once every
     * requested unit has been received.
     */
    private function syncParentRequestOnReceipt(StockTransfer $shipment): void
    {
        $parent = StockTransfer::query()
            ->whereKey($shipment->parent_transfer_id)
            ->with('items')
            ->lockForUpdate()
            ->first();

        if ($parent === null) {
            return;
        }

        $parentItems = $parent->items->keyBy('unit_id');

        foreach ($shipment->items as $childItem) {
            $parentLine = $parentItems->get($childItem->unit_id);

            if ($parentLine !== null) {
                $parentLine->update([
                    'received_quantity' => min(
                        $parentLine->requestedQty(),
                        $parentLine->receivedQty() + (int) $childItem->quantity
                    ),
                ]);
            }
        }

        $parent->load('items');
        $allReceived = $parent->items->every(fn ($item): bool => $item->receivedQty() >= $item->requestedQty());
        $openTransitExists = $parent->dispatches()->where('status', StockTransferStatus::InTransit)->exists();

        if ($allReceived && ! $openTransitExists) {
            $parent->update([
                'status' => StockTransferStatus::Received,
                'approved_by' => Auth::id(),
                'approved_at' => now(),
            ]);
        }
    }

    /**
     * When an In-Transit child shipment is cancelled before receipt, roll back
     * the parent request's dispatched quantity so those units can be sent again.
     */
    private function rollbackParentDispatchOnCancel(StockTransfer $shipment): void
    {
        $parent = StockTransfer::query()
            ->whereKey($shipment->parent_transfer_id)
            ->with('items')
            ->lockForUpdate()
            ->first();

        if ($parent === null) {
            return;
        }

        $parentItems = $parent->items->keyBy('unit_id');

        foreach ($shipment->items as $childItem) {
            $parentLine = $parentItems->get($childItem->unit_id);

            if ($parentLine !== null) {
                $parentLine->update([
                    'dispatched_quantity' => max(0, $parentLine->dispatchedQty() - (int) $childItem->quantity),
                ]);

                StockTransferService::returnProductUnits($childItem, $parentLine);
            }
        }

        if ($parent->status === StockTransferStatus::InTransit) {
            $parent->update(['status' => StockTransferStatus::Requested]);
        }
    }

    /**
     * Delivery challan PDF for a warehouse -> shop transfer.
     */
    public function challan(StockTransfer $stockTransfer, InvoicePdfService $pdf): Response
    {
        $this->authorize('view', $stockTransfer);

        return response($pdf->renderChallan($stockTransfer), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="challan-'.$stockTransfer->reference_no.'.pdf"',
        ]);
    }

    /**
     * Printable stock transfer invoice (latest classic layout) with a browser toolbar.
     */
    public function printTransfer(Request $request, StockTransfer $stockTransfer, InvoicePdfService $pdf): Response
    {
        $this->authorize('view', $stockTransfer);

        return response($pdf->printTransferHtml($stockTransfer, $request->user()));
    }

    /**
     * Stock transfer invoice PDF rendered from the same latest layout.
     */
    public function pdfTransfer(Request $request, StockTransfer $stockTransfer, InvoicePdfService $pdf): Response
    {
        $this->authorize('view', $stockTransfer);

        return response($pdf->renderTransfer($stockTransfer, $request->user()), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="stock-transfer-'.$stockTransfer->reference_no.'.pdf"',
        ]);
    }

    /**
     * Display the transfer as an individual printable invoice, with live
     * branch and source stock verification for the Super Admin.
     */
    public function show(Request $request, StockTransfer $stockTransfer): View
    {
        $this->authorize('view', $stockTransfer);

        $stockTransfer->load([
            'items.unit.product.brand',
            'items.productUnits',
            'fromLocation',
            'toLocation',
            'toDsrProfile.user',
            'creator',
            'approver',
            'parentRequest',
            'dispatches.items.unit.product',
            'dispatches.items.productUnits',
            'dispatches.approver',
        ]);

        $stockVerification = null;

        if ($request->user()?->isSuperAdmin()) {
            $threshold = (int) Setting::get('low_stock_threshold', 5);
            $fromStocks = $stockTransfer->from_location_id !== null
                ? StockService::availableQuantitiesByUnitAt((int) $stockTransfer->from_location_id)
                : [];
            $toStocks = $stockTransfer->to_location_id !== null
                ? StockService::availableQuantitiesByUnitAt((int) $stockTransfer->to_location_id)
                : [];

            $itemStocks = [];
            $shortfallLines = 0;
            $hasAnyAvailable = false;
            $totalAvailableToTransfer = 0;
            $restockItems = [];

            foreach ($stockTransfer->items as $item) {
                $sourceStock = (int) ($fromStocks[$item->unit_id] ?? 0);
                $destinationStock = (int) ($toStocks[$item->unit_id] ?? 0);
                $remainingQty = $stockTransfer->is_request ? $item->remainingToSendQty() : (int) $item->quantity;
                $shortfall = max(0, $remainingQty - $sourceStock);
                $transferable = min($remainingQty, max(0, $sourceStock));

                if ($shortfall > 0) {
                    $shortfallLines++;
                }

                if ($transferable > 0) {
                    $hasAnyAvailable = true;
                    $totalAvailableToTransfer += $transferable;
                }

                if ($shortfall > 0 || ($remainingQty > 0 && $sourceStock <= $threshold)) {
                    $restockItems[] = [
                        'unit_id' => (int) $item->unit_id,
                        'quantity' => max(1, $shortfall > 0 ? $shortfall : ($threshold - $sourceStock + 5)),
                    ];
                }

                $itemStocks[$item->unit_id] = [
                    'source_stock' => $sourceStock,
                    'destination_stock' => $destinationStock,
                    'global_stock' => (int) ($item->unit?->quantity ?? 0),
                    'shortfall' => $shortfall,
                    'transferable' => $transferable,
                    'needs_restock' => $shortfall > 0 || ($remainingQty > 0 && $sourceStock <= $threshold),
                ];
            }

            $stockVerification = [
                'threshold' => $threshold,
                'items' => $itemStocks,
                'shortfall_lines' => $shortfallLines,
                'all_covered' => $shortfallLines === 0,
                'has_any_available' => $hasAnyAvailable,
                'total_available_to_transfer' => $totalAvailableToTransfer,
                'restock_items' => $restockItems,
            ];
        }

        return view('stock-transfers.show', [
            'transfer' => $stockTransfer,
            'stockVerification' => $stockVerification,
        ]);
    }

    /**
     * Search stock lines (products) for the transfer form. Quantities shown
     * are scoped to the acting user's own branch (strict branch isolation).
     */
    public function searchUnits(Request $request): JsonResponse
    {
        $this->authorize('viewAny', StockTransfer::class);

        $units = Unit::query()
            ->with('product')
            ->search($request->string('q')->toString())
            ->orderBy(Product::query()->select('name')->whereColumn('products.id', 'units.product_id'))
            ->limit(10)
            ->get();

        $quantities = StockService::scopedQuantitiesFor($units, $request->user());

        $units = $units
            ->map(fn (Unit $unit) => [
                'id' => $unit->id,
                'product_name' => $unit->displayName(),
                'unit' => $unit->unit,
                'quantity' => $quantities[$unit->id] ?? 0,
                'purchase_price' => (float) ($unit->product?->purchase_price ?? 0),
            ]);

        return response()->json(['success' => true, 'items' => $units]);
    }

    /**
     * Search the in-stock IMEI units at a source location, grouped by product,
     * so the exact units of a model can be picked for a transfer.
     */
    public function searchProductUnits(Request $request): JsonResponse
    {
        $this->authorize('create', StockTransfer::class);

        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'from_location_id' => ['required', 'integer', 'exists:locations,id'],
            'stock_transfer_id' => ['nullable', 'integer', 'exists:stock_transfers,id'],
        ]);

        $fromLocationId = (int) $validated['from_location_id'];
        $this->abortUnlessAccessibleLocation($request, $fromLocationId);

        $term = trim((string) ($validated['q'] ?? ''));
        $availableQuantities = StockService::availableQuantitiesByUnitAt($fromLocationId);

        $transferableUnits = $this->transferableUnitsAt($fromLocationId, $validated['stock_transfer_id'] ?? null);
        $matchingProductIds = (clone $transferableUnits)
            ->when($term !== '', fn (Builder $query) => $this->matchingProductUnits($query, $term))
            ->select('product_id')
            ->distinct()
            ->limit(300)
            ->pluck('product_id');

        $availableProductIds = $term === ''
            ? (clone $transferableUnits)->select('product_id')->distinct()->limit(300)->pluck('product_id')
            : $matchingProductIds;

        $words = $term === '' ? [] : array_values(array_filter(preg_split('/\s+/', $term) ?: []));

        $stockUnits = Unit::query()
            ->with(['product.brand'])
            ->where(function (Builder $query) use ($availableQuantities, $availableProductIds): void {
                $query->whereIn('id', array_keys($availableQuantities))
                    ->orWhereIn('product_id', $availableProductIds);
            })
            ->when($term !== '', function (Builder $query) use ($term, $words, $matchingProductIds): void {
                $query->where(function (Builder $products) use ($term, $words, $matchingProductIds): void {
                    $products
                        ->whereHas('product', fn (Builder $product) => $product->where(function (Builder $inner) use ($term, $words): void {
                            $inner->search($term);

                            if (count($words) > 1) {
                                $inner->orWhere(function (Builder $multiWord) use ($words): void {
                                    foreach ($words as $word) {
                                        $multiWord->where(fn (Builder $fields) => $fields
                                            ->where('name', 'like', "%{$word}%")
                                            ->orWhere('model', 'like', "%{$word}%")
                                            ->orWhere('storage', 'like', "%{$word}%")
                                            ->orWhere('color', 'like', "%{$word}%")
                                            ->orWhere('barcode', 'like', "%{$word}%")
                                            ->orWhere('product_id', 'like', "%{$word}%")
                                            ->orWhereHas('brand', fn (Builder $brand) => $brand->where('name', 'like', "%{$word}%")));
                                    }
                                });
                            }
                        }))
                        ->orWhereIn('product_id', $matchingProductIds);
                });
            })
            ->orderBy(Product::query()->select('name')->whereColumn('products.id', 'units.product_id'))
            ->orderBy('units.id')
            ->limit(100)
            ->get()
            ->filter(fn (Unit $unit): bool => ($availableQuantities[$unit->id] ?? 0) > 0 || $availableProductIds->contains($unit->product_id))
            ->values();

        $productIds = $stockUnits->pluck('product_id')->unique()->values();
        $productUnits = $this->transferableUnitsAt($fromLocationId, $validated['stock_transfer_id'] ?? null)
            ->whereIn('product_id', $productIds)
            ->when($term !== '', fn (Builder $query) => $this->matchingProductUnits($query, $term))
            ->with(['product.brand', 'product.stockRow', 'location:id,name'])
            ->orderBy('product_units.id')
            ->limit(500)
            ->get()
            ->groupBy('product_id');

        return response()->json([
            'success' => true,
            'groups' => $stockUnits
                ->map(fn (Unit $unit): array => $this->presentTransferProductGroup(
                    $unit,
                    (int) ($availableQuantities[$unit->id] ?? 0),
                    $productUnits->get($unit->product_id, collect()),
                ))
                ->values()
                ->all(),
        ]);
    }

    /**
     * Find one exact unit by IMEI at the source location, for typed or scanned entry.
     */
    public function lookupProductUnit(Request $request): JsonResponse
    {
        $this->authorize('create', StockTransfer::class);

        $validated = $request->validate([
            'imei' => ['required', 'string', 'max:30'],
            'from_location_id' => ['required', 'integer', 'exists:locations,id'],
            'stock_transfer_id' => ['nullable', 'integer', 'exists:stock_transfers,id'],
        ]);

        $fromLocationId = (int) $validated['from_location_id'];
        $this->abortUnlessAccessibleLocation($request, $fromLocationId);

        $imei = ProductUnit::normalizeImei($validated['imei']);

        if ($imei === null) {
            return response()->json(['success' => false, 'message' => 'Enter an IMEI to look up.'], 422);
        }

        $unit = ProductUnit::query()
            ->with(['product.brand', 'product.stockRow', 'location:id,name'])
            ->whereImei($imei)
            ->first();

        if ($unit === null) {
            return response()->json(['success' => false, 'message' => "No unit with IMEI {$imei} was found."], 404);
        }

        $locationName = Location::query()->whereKey($fromLocationId)->value('name') ?? 'the source location';

        if (! StockTransferService::isInStockAt($unit, $fromLocationId)) {
            return response()->json(['success' => false, 'message' => "No in-stock unit with IMEI {$imei} at {$locationName}."], 422);
        }

        $isAvailable = $this->transferableUnitsAt($fromLocationId, $validated['stock_transfer_id'] ?? null)
            ->whereKey($unit->id)
            ->exists();

        if (! $isAvailable) {
            return response()->json(['success' => false, 'message' => "IMEI {$imei} is already in another open transfer."], 422);
        }

        return response()->json(['success' => true, 'unit' => $this->presentProductUnit($unit)]);
    }

    /**
     * Show clean PDF preview matching the reference layout.
     */
    public function pdfView(Request $request): View
    {
        $this->authorize('viewAny', StockTransfer::class);

        [$columns, $transfers] = $this->exportData($request);

        return view('stock-transfers.pdf', [
            'transfers' => $transfers,
            'columns' => $columns,
        ]);
    }

    /**
     * Show clean print layout matching the reference layout.
     */
    public function printView(Request $request): View
    {
        $this->authorize('viewAny', StockTransfer::class);

        [$columns, $transfers] = $this->exportData($request);

        return view('stock-transfers.print', [
            'transfers' => $transfers,
            'columns' => $columns,
        ]);
    }

    /**
     * Export stock transfers to Excel or CSV.
     */
    public function export(Request $request, string $format = 'xlsx'): BinaryFileResponse
    {
        $this->authorize('viewAny', StockTransfer::class);

        $search = $request->string('search')->toString();
        $columns = $request->string('columns')->toString();

        $filename = 'stock_transfers_'.now()->format('Y-m-d_His').'.'.($format === 'csv' ? 'csv' : 'xlsx');

        return Excel::download(
            new StockTransferExport($search ?: null, $columns ?: null, $request->user()),
            $filename
        );
    }

    /**
     * Resolve the visible columns and matching transfers for PDF / print views.
     *
     * @return array{0: array<string, string>, 1: Collection<int, StockTransfer>}
     */
    private function exportData(Request $request): array
    {
        $search = $request->string('search')->toString();
        $columnsParam = $request->string('columns')->toString();

        $availableColumns = [
            'transfer_date' => 'Date',
            'reference_no' => 'Reference No',
            'from_location' => 'Location (From)',
            'to_location' => 'Location (To)',
            'status' => 'Status',
            'shipping_charges' => 'Shipping Charges',
            'total_amount' => 'Total Amount',
            'additional_notes' => 'Additional Notes',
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

        $query = StockTransfer::query()
            ->with(['fromLocation', 'toLocation', 'toDsrProfile.user'])
            ->when($search !== '', fn ($q) => $q->search($search));

        $ids = LocationScope::accessibleLocationIds($request->user());
        if ($ids !== null) {
            if ($ids === []) {
                $query->whereRaw('1 = 0');
            } else {
                $query->where(fn ($q) => $q->whereIn('from_location_id', $ids)->orWhereIn('to_location_id', $ids));
            }
        }

        $transfers = $query
            ->orderBy('transfer_date', 'desc')
            ->get();

        return [$columns, $transfers];
    }

    /**
     * Old line items submitted before a validation redirect.
     *
     * @return array<int, array<string, mixed>>
     */
    private function oldItems(): array
    {
        return collect(old('items', []))->all();
    }

    /**
     * Resolve the Main Warehouse used as the default dispatch source.
     *
     * Prefers the shared {@see Location::mainWarehouse()} helper once it is
     * available and otherwise falls back to the first warehouse (giving the
     * "Main Warehouse" name precedence).
     */
    private function mainWarehouseId(): ?int
    {
        if (method_exists(Location::class, 'mainWarehouse')) {
            return Location::mainWarehouse()?->id;
        }

        $id = Location::query()
            ->where('type', LocationType::Warehouse)
            ->orderByRaw("CASE WHEN name = 'Main Warehouse' THEN 0 ELSE 1 END")
            ->orderBy('id')
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    /**
     * Locations the current user may transfer stock from.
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
     * Resolve product names for line item rows.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function hydrateItems(array $rows): array
    {
        $units = Unit::query()
            ->whereIn('id', collect($rows)->pluck('unit_id')->filter()->unique()->all())
            ->get()
            ->keyBy('id');

        $stocks = StockService::scopedQuantitiesFor($units, Auth::user());
        $productUnits = ProductUnit::query()
            ->with('product')
            ->whereKey(collect($rows)->flatMap(fn (array $row): array => array_map('intval', $row['product_unit_ids'] ?? []))->unique()->all())
            ->get()
            ->keyBy('id');

        return collect($rows)->values()->map(function (array $row, int $index) use ($units, $stocks, $productUnits) {
            $unit = $units->get((int) ($row['unit_id'] ?? 0));
            $lineUnits = collect($row['product_unit_ids'] ?? [])
                ->map(fn ($id) => $productUnits->get((int) $id))
                ->filter()
                ->values();

            return [
                'unit_id' => (int) ($row['unit_id'] ?? 0),
                'product_name' => $unit?->displayName() ?? 'Unknown product',
                'unit' => $unit?->unit ?? '',
                'stock' => $unit ? ($stocks[$unit->id] ?? 0) : null,
                'quantity' => $lineUnits->isNotEmpty() ? $lineUnits->count() : (int) ($row['quantity'] ?? 1),
                'unit_price' => (float) ($row['unit_price'] ?? 0),
                'product_units' => $lineUnits->map(fn (ProductUnit $productUnit) => $this->presentLineUnit($productUnit))->all(),
                'error' => $this->lineError($index),
            ];
        })->all();
    }

    /**
     * Line items of an existing transfer shaped for the form.
     *
     * @return array<int, array<string, mixed>>
     */
    private function presentItems(StockTransfer $stockTransfer): array
    {
        $stockTransfer->loadMissing('items.productUnits');

        $stocks = StockService::scopedQuantitiesFor($stockTransfer->items->pluck('unit')->filter(), Auth::user());

        return $stockTransfer->items->map(fn (StockTransferItem $item) => [
            'unit_id' => (int) $item->unit_id,
            'product_name' => $item->unit?->displayName() ?? 'Unknown product',
            'unit' => $item->unit?->unit ?? '',
            'stock' => $stocks[(int) $item->unit_id] ?? null,
            'quantity' => $item->productUnits->isNotEmpty() ? $item->productUnits->count() : (int) $item->quantity,
            'unit_price' => (float) $item->unit_price,
            'product_units' => $item->productUnits->map(fn (ProductUnit $productUnit) => $this->presentLineUnit($productUnit))->values()->all(),
        ])->values()->all();
    }

    /**
     * Persist the line items of a transfer with computed subtotals, and the
     * exact IMEI units each line carries.
     *
     * @param  array<int|string, array<string, mixed>>  $items
     */
    private function saveItems(StockTransfer $transfer, array $items): void
    {
        foreach ($items as $item) {
            $quantity = (int) $item['quantity'];
            $unitPrice = round((float) $item['unit_price'], 2);

            $line = $transfer->items()->create([
                'unit_id' => (int) $item['unit_id'],
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'subtotal' => round($quantity * $unitPrice, 2),
            ]);

            if (! empty($item['product_unit_ids'])) {
                $line->productUnits()->attach(array_map('intval', $item['product_unit_ids']));
            }
        }
    }

    /**
     * Keep receipt quantities aligned when a transfer leaves the source
     * immediately at creation or through a direct status update.
     */
    private function syncDispatchedQuantities(StockTransfer $transfer): void
    {
        $transfer->items()->update(['dispatched_quantity' => DB::raw('quantity')]);
    }

    /**
     * The source-stock check row for a stored line: the quantity it needs and
     * the exact units it carries.
     *
     * @return array{unit_id: int, quantity: int, product_unit_ids: array<int, int>}
     */
    private function sourceCheckRow(StockTransferItem $item, int $quantity): array
    {
        return [
            'unit_id' => (int) $item->unit_id,
            'quantity' => $quantity,
            'product_unit_ids' => $item->productUnits->pluck('id')->map(fn ($id): int => (int) $id)->values()->all(),
        ];
    }

    /**
     * The IMEI unit as the transfer form and the lookup show it.
     *
     * @return array{id: int, imei_1: ?string, imei_2: ?string}
     */
    private function presentLineUnit(ProductUnit $productUnit): array
    {
        return [
            'id' => (int) $productUnit->id,
            'imei_1' => $productUnit->imei_1,
            'imei_2' => $productUnit->imei_2,
        ];
    }

    /**
     * One exact unit as the search and lookup JSON describe it.
     *
     * @return array<string, mixed>
     */
    private function presentProductUnit(ProductUnit $unit): array
    {
        $product = $unit->product;
        $fallbackBranch = Location::mainWarehouse()?->name ?? Location::MAIN_WAREHOUSE_NAME;

        return [
            'id' => (int) $unit->id,
            'unit_id' => $product?->stockRow?->id,
            'product_id' => (int) $unit->product_id,
            'product_name' => $product?->name ?? 'Unknown product',
            'brand' => $product?->brand?->name,
            'model' => $product?->model,
            'variant' => $this->variantLabel($product),
            'unit' => $product?->stockRow?->unit ?? 'Pcs',
            'purchase_price' => (float) ($product?->purchase_price ?? 0),
            'imei_1' => $unit->imei_1,
            'imei_2' => $unit->imei_2,
            'status' => $unit->status->value,
            'location_name' => $unit->location?->name ?? $fallbackBranch,
        ];
    }

    /**
     * The units of one product found by a search, with the product once.
     *
     * @param  array<int, ProductUnit>  $units
     * @return array<string, mixed>
     */
    private function presentProductUnitGroup(array $units): array
    {
        $product = $this->presentProductUnit($units[0]);
        $fallbackBranch = Location::mainWarehouse()?->name ?? Location::MAIN_WAREHOUSE_NAME;

        return [
            'product_id' => $product['product_id'],
            'unit_id' => $product['unit_id'],
            'product_name' => $product['product_name'],
            'brand' => $product['brand'],
            'model' => $product['model'],
            'variant' => $product['variant'],
            'unit' => $product['unit'],
            'purchase_price' => $product['purchase_price'],
            'available_count' => count($units),
            'units' => array_map(fn (ProductUnit $unit): array => [
                'id' => (int) $unit->id,
                'imei_1' => $unit->imei_1,
                'imei_2' => $unit->imei_2,
                'status' => $unit->status->value,
                'location_name' => $unit->location?->name ?? $fallbackBranch,
            ], $units),
        ];
    }

    /**
     * Present one product stock row with optional exact IMEI units.
     *
     * @param  SupportCollection<int, ProductUnit>  $productUnits
     * @return array<string, mixed>
     */
    private function presentTransferProductGroup(Unit $unit, int $availableQuantity, SupportCollection $productUnits): array
    {
        $product = $unit->product;
        $fallbackBranch = Location::mainWarehouse()?->name ?? Location::MAIN_WAREHOUSE_NAME;

        return [
            'product_id' => (int) $product?->id,
            'unit_id' => (int) $unit->id,
            'product_name' => $product?->name ?? 'Unknown product',
            'brand' => $product?->brand?->name,
            'model' => $product?->model,
            'variant' => $this->variantLabel($product),
            'unit' => $unit->unit,
            'purchase_price' => (float) ($product?->purchase_price ?? 0),
            'available_count' => $productUnits->isNotEmpty() ? $productUnits->count() : $availableQuantity,
            'stock_quantity' => $availableQuantity,
            'has_imei' => $productUnits->isNotEmpty(),
            'units' => $productUnits->map(fn (ProductUnit $productUnit): array => [
                'id' => (int) $productUnit->id,
                'imei_1' => $productUnit->imei_1,
                'imei_2' => $productUnit->imei_2,
                'status' => $productUnit->status->value,
                'location_name' => $productUnit->location?->name ?? $fallbackBranch,
            ])->values()->all(),
        ];
    }

    /**
     * Human-readable storage / colour of a product, or an empty string.
     */
    private function variantLabel(?Product $product): string
    {
        return collect([$product?->storage, $product?->color])->filter()->implode(' / ');
    }

    /**
     * Units that can be picked for a transfer from a location: in stock there
     * and not held by another open transfer (the given transfer excepted). Any
     * legacy unassigned unit belongs to the Main Warehouse.
     */
    private function transferableUnitsAt(int $fromLocationId, ?int $stockTransferId): Builder
    {
        return StockTransferService::whereNotInOpenTransfer(
            ProductUnit::query()
                ->inStock()
                ->where(fn (Builder $query) => $query
                    ->where('product_units.location_id', $fromLocationId)
                    ->when(
                        StockService::holdsCentralPool($fromLocationId),
                        fn (Builder $central) => $central->orWhereNull('product_units.location_id')
                    )),
            $stockTransferId
        );
    }

    /**
     * Free text over IMEIs and product identity. An IMEI fragment matches any
     * IMEI; otherwise every word must match the name, model, storage, colour or brand.
     */
    private function matchingProductUnits(Builder $query, string $term): Builder
    {
        $imei = ProductUnit::normalizeImei($term);
        $words = array_values(array_filter(preg_split('/\s+/', trim($term)) ?: []));

        return $query->where(function (Builder $outer) use ($imei, $words): void {
            if ($imei !== null && ctype_digit($imei)) {
                $outer->orWhere(fn (Builder $imeis) => $imeis
                    ->where('product_units.imei_1', 'like', "%{$imei}%")
                    ->orWhere('product_units.imei_2', 'like', "%{$imei}%"));
            }

            $outer->orWhere(function (Builder $products) use ($words): void {
                foreach ($words as $word) {
                    $products->whereHas('product', fn (Builder $product) => $product->where(fn (Builder $fields) => $fields
                        ->where('name', 'like', "%{$word}%")
                        ->orWhere('model', 'like', "%{$word}%")
                        ->orWhere('storage', 'like', "%{$word}%")
                        ->orWhere('color', 'like', "%{$word}%")
                        ->orWhereHas('brand', fn (Builder $brand) => $brand->where('name', 'like', "%{$word}%"))));
                }
            });
        });
    }

    /**
     * Only accounts with access to a location may pick its stock.
     */
    private function abortUnlessAccessibleLocation(Request $request, int $locationId): void
    {
        abort_unless(LocationScope::canAccess($request->user(), $locationId), 403, 'You may only transfer stock from your own location.');
    }

    /**
     * The first validation message for a submitted line, if any.
     */
    private function lineError(int $index): ?string
    {
        $errors = session('errors');

        return $errors?->first("items.{$index}.quantity")
            ?: $errors?->first("items.{$index}.product_unit_ids")
            ?: null;
    }

    /**
     * Sum of quantity × unit price across line items.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    private function itemsTotal(array $items): float
    {
        return round(array_sum(array_map(
            fn (array $item) => (int) $item['quantity'] * (float) $item['unit_price'],
            $items
        )), 2);
    }

    /**
     * Notify the managers of the receiving location/branch about a transfer event.
     */
    private function notifyReceivers(StockTransfer $transfer, string $title, string $body, string $type): void
    {
        if ($transfer->isRepresentativeTransfer()) {
            $transfer->loadMissing('toDsrProfile.user');
            $repUser = $transfer->toDsrProfile?->user;

            if ($repUser !== null && $repUser->isActive()) {
                NotificationService::notify(
                    $repUser,
                    $title,
                    $body,
                    route('stock-transfers.show', $transfer),
                    $type
                );
            }

            return;
        }

        NotificationService::notifyMany(
            PurchaseApprovalNotifier::managersFor($transfer->to_location_id),
            $title,
            $body,
            route('stock-transfers.show', $transfer),
            $type,
            $transfer->to_location_id
        );
    }

    /**
     * Notify the creator of a transfer about a decision taken on it.
     */
    private function notifyCreator(StockTransfer $transfer, string $title, string $body, string $type): void
    {
        if ($transfer->creator === null) {
            return;
        }

        NotificationService::notify($transfer->creator, $title, $body, route('stock-transfers.show', $transfer), $type);
    }

    /**
     * Tell the receiving side when a transfer they were awaiting changes state.
     */
    private function notifyStatusChange(StockTransfer $transfer, StockTransferStatus $from): void
    {
        if ($transfer->status === StockTransferStatus::InTransit && $from === StockTransferStatus::Draft) {
            $this->notifyReceivers(
                $transfer,
                "Stock transfer '{$transfer->reference_no}' dispatched.",
                sprintf(
                    'The transfer %s → %s is on the way and awaits your receipt sign-off.',
                    $transfer->fromLocation?->name ?? 'Unknown location',
                    $transfer->recipientName()
                ),
                'warning'
            );
        }

        if ($transfer->status === StockTransferStatus::Cancelled) {
            $this->notifyReceivers(
                $transfer,
                "Stock transfer '{$transfer->reference_no}' cancelled.",
                sprintf(
                    'The transfer %s → %s was cancelled by %s.',
                    $transfer->fromLocation?->name ?? 'Unknown location',
                    $transfer->recipientName(),
                    Auth::user()?->name ?? 'the sending manager'
                ),
                'info'
            );
        }
    }
}
