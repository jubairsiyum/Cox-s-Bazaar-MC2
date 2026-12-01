<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Location;
use App\Services\BranchScope;
use App\Services\InventoryRequestService;
use App\Services\LowStockSuggestionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Unified Inventory Requests hub aggregating branch stock requests, new
 * and catalog product requests.
 */
class InventoryRequestController extends Controller
{
    public function __construct(protected InventoryRequestService $service) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        abort_if($user === null, 403);

        abort_unless(
            InventoryRequestService::canViewStockRequests($user)
            || InventoryRequestService::canViewProductRequests($user),
            403
        );

        $allowedTypes = [InventoryRequestService::TYPE_ALL];
        if (InventoryRequestService::canViewStockRequests($user)) {
            $allowedTypes[] = InventoryRequestService::TYPE_STOCK;
        }
        if (InventoryRequestService::canViewProductRequests($user)) {
            $allowedTypes[] = InventoryRequestService::TYPE_PRODUCT;
        }

        $type = $request->string('type')->toString();
        if (! in_array($type, $allowedTypes, true)) {
            $type = InventoryRequestService::TYPE_ALL;
        }

        $allowedStatuses = [
            InventoryRequestService::STATUS_ALL,
            InventoryRequestService::STATUS_OPEN,
            InventoryRequestService::STATUS_IN_TRANSIT,
            InventoryRequestService::STATUS_COMPLETED,
            InventoryRequestService::STATUS_REJECTED,
        ];
        $status = $request->string('status')->toString();
        if (! in_array($status, $allowedStatuses, true)) {
            $status = InventoryRequestService::STATUS_ALL;
        }

        $search = trim($request->string('search')->toString());
        $branchFilterId = BranchScope::isUnrestricted($user) && $request->filled('branch')
            ? $request->integer('branch')
            : null;
        if ($branchFilterId !== null && $branchFilterId <= 0) {
            $branchFilterId = null;
        }

        $perPage = (int) $request->input('per_page', 15);
        if (! in_array($perPage, [15, 25, 50], true)) {
            $perPage = 15;
        }
        $page = max(1, (int) $request->input('page', 1));

        $summary = $this->service->summaryCounts($user, $branchFilterId, $type);
        $requests = $this->service->paginate(
            $user,
            $type,
            $status,
            $search !== '' ? $search : null,
            $branchFilterId,
            $perPage,
            $page,
            $request->url(),
            $request->query()
        );

        $isHqOrWarehouse = InventoryRequestService::isHqOrWarehouse($user);

        return view('requests.index', [
            'requests' => $requests,
            'summary' => $summary,
            'currentType' => $type,
            'currentStatus' => $status,
            'search' => $search,
            'branchFilterId' => $branchFilterId,
            'branches' => BranchScope::isUnrestricted($user)
                ? Location::query()->active()->orderBy('name')->get()
                : collect(),
            'canViewStock' => InventoryRequestService::canViewStockRequests($user),
            'canViewProduct' => InventoryRequestService::canViewProductRequests($user),
            'isHqOrWarehouse' => $isHqOrWarehouse,
            'lowStockSuggestions' => LowStockSuggestionService::forUser($user, 4),
        ]);
    }
}
