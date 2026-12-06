<?php

namespace App\Http\Controllers;

use App\Http\Requests\Dsr\StoreDsrStockReturnRequest;
use App\Models\DsrProfile;
use App\Models\DsrStockReturn;
use App\Models\DsrStockReturnItem;
use App\Models\Location;
use App\Models\Unit;
use App\Services\AuditService;
use App\Services\DsrNotifier;
use App\Services\DsrOperationsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DsrStockReturnController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('dsr-stock.manage'), 403);
        $status = $request->string('status')->toString();
        $returns = DsrStockReturn::query()
            ->with(['representative.user', 'requester', 'items.unit.product'])
            ->when(in_array($status, ['pending', 'approved', 'rejected'], true), fn ($query) => $query->where('status', $status))
            ->when($request->filled('search'), fn ($query) => $query->where(
                fn ($filter) => $filter->where('return_no', 'like', '%'.$request->string('search')->toString().'%')
                    ->orWhereHas('representative.user', fn ($user) => $user->where('name', 'like', '%'.$request->string('search')->toString().'%')),
            ))
            ->latest('requested_at')
            ->paginate(25)
            ->withQueryString();

        return view('dsr.stock-returns.index', compact('returns', 'status'));
    }

    public function store(StoreDsrStockReturnRequest $request, DsrProfile $dsr, DsrOperationsService $operations): RedirectResponse
    {
        abort_unless($operations->canOperate($dsr), 422, 'Inactive representatives cannot request stock returns.');
        $data = $request->validated();
        $warehouse = Location::mainWarehouse();
        abort_if($warehouse === null, 422, 'Main Warehouse is not configured.');

        $stockReturn = DB::transaction(function () use ($data, $dsr, $request, $warehouse, $operations): DsrStockReturn {
            DsrProfile::query()->whereKey($dsr->id)->lockForUpdate()->firstOrFail();
            $existing = DsrStockReturn::query()->where('submission_key', $data['submission_key'])->lockForUpdate()->first();
            if ($existing !== null) {
                return $existing;
            }

            foreach ($data['items'] as $line) {
                $unit = Unit::query()->whereKey($line['unit_id'])->lockForUpdate()->firstOrFail();
                $pendingQuantity = (int) DsrStockReturnItem::query()
                    ->where('unit_id', $unit->id)
                    ->whereHas('stockReturn', fn ($query) => $query->where('dsr_profile_id', $dsr->id)->where('status', 'pending'))
                    ->sum('quantity');
                $available = $operations->quantity((int) $dsr->id, (int) $unit->id) - $pendingQuantity;
                abort_if($available < (int) $line['quantity'], 422, "Requested return exceeds the available unreserved hand stock for {$unit->displayName()}.");
            }

            $stockReturn = DsrStockReturn::create([
                'submission_key' => $data['submission_key'],
                'dsr_profile_id' => $dsr->id,
                'location_id' => $warehouse->id,
                'status' => 'pending',
                'requested_by' => $request->user()->id,
                'requested_at' => now(),
                'note' => $data['note'] ?? null,
            ]);

            foreach ($data['items'] as $line) {
                $stockReturn->items()->create(['unit_id' => $line['unit_id'], 'quantity' => $line['quantity']]);
            }

            return $stockReturn;
        });

        if (! $stockReturn->wasRecentlyCreated) {
            return back()->with('success', "Return request {$stockReturn->return_no} was already submitted.");
        }

        AuditService::created($stockReturn, "Stock return {$stockReturn->return_no} submitted for warehouse confirmation.");
        DsrNotifier::stockReturnSubmitted($stockReturn);

        return back()->with('success', "Stock return request {$stockReturn->return_no} submitted. Warehouse confirmation is required before stock is restored.");
    }

    public function approve(Request $request, DsrStockReturn $stockReturn, DsrOperationsService $operations): RedirectResponse
    {
        abort_unless($request->user()->can('dsr-stock.manage'), 403);
        abort_if((int) $stockReturn->representative?->user_id === (int) $request->user()->id, 403, 'Representatives cannot approve their own stock return.');
        abort_if((int) $stockReturn->requested_by === (int) $request->user()->id, 403, 'The requester cannot approve their own stock return request.');
        $operations->approveStockReturn($stockReturn, (int) $request->user()->id);
        AuditService::log('approved', $stockReturn, [], $stockReturn->fresh()->load('items')->toArray(), 'Warehouse confirmed representative stock return and received stock.');
        DsrNotifier::stockReturnApproved($stockReturn, $request->user());

        return back()->with('success', "Return {$stockReturn->return_no} approved and warehouse inventory updated.");
    }

    public function reject(Request $request, DsrStockReturn $stockReturn): RedirectResponse
    {
        abort_unless($request->user()->can('dsr-stock.manage'), 403);
        abort_if((int) $stockReturn->representative?->user_id === (int) $request->user()->id, 403, 'Representatives cannot reject their own stock return.');
        abort_unless($stockReturn->status === 'pending', 422, 'Only pending return requests can be rejected.');
        $data = $request->validate(['rejection_reason' => ['required', 'string', 'max:1000']]);

        DB::transaction(function () use ($stockReturn, $data, $request): void {
            $locked = DsrStockReturn::query()->whereKey($stockReturn->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'pending', 422, 'This return request is no longer pending.');
            $locked->update(['status' => 'rejected', 'rejected_by' => $request->user()->id, 'rejected_at' => now(), 'rejection_reason' => $data['rejection_reason']]);
        });
        AuditService::log('rejected', $stockReturn, [], $stockReturn->fresh()->toArray(), 'Warehouse rejected representative stock return request.');
        DsrNotifier::stockReturnRejected($stockReturn, $request->user(), $data['rejection_reason']);

        return back()->with('success', "Return {$stockReturn->return_no} rejected. No warehouse stock was changed.");
    }
}
