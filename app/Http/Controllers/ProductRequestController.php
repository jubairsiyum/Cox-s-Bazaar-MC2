<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ProductRequestDeliveryStatus;
use App\Enums\ProductRequestStatus;
use App\Exceptions\InsufficientStockException;
use App\Http\Requests\Product\SubmitProductRequestRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductRequest;
use App\Models\Setting;
use App\Models\StockTransfer;
use App\Services\AuditService;
use App\Services\BranchScope;
use App\Services\LowStockSuggestionService;
use App\Services\ProductRequestNotifier;
use App\Services\ProductService;
use App\Services\StockService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * Branches ask for new catalog products; only the Super Admin decides. A
 * request creates nothing until approved, and approval creates the product
 * through the same ProductService the Add Product form uses.
 */
class ProductRequestController extends Controller
{
    /**
     * The requests the viewer may see, optionally filtered by status.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', ProductRequest::class);

        $status = $request->string('status')->toString();
        $isValidStatus = ProductRequestStatus::tryFrom($status) !== null || $status === 'in_transit';
        $status = $isValidStatus ? $status : '';
        $search = trim($request->string('search')->toString());
        $branchId = BranchScope::isUnrestricted($request->user()) && $request->filled('branch')
            ? $request->integer('branch')
            : null;
        if ($branchId !== null && $branchId <= 0) {
            $branchId = null;
        }

        $visible = ProductRequest::query()
            ->visibleTo($request->user())
            ->when($branchId !== null, fn ($query) => $query->where('location_id', $branchId))
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($inner) use ($search): void {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('model', 'like', "%{$search}%")
                        ->orWhere('note', 'like', "%{$search}%")
                        ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('category', fn ($c) => $c->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('location', fn ($l) => $l->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('requester', fn ($u) => $u->where('name', 'like', "%{$search}%"));
                });
            });

        $statusCounts = (clone $visible)->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $inTransitCount = (clone $visible)
            ->where('status', ProductRequestStatus::Approved->value)
            ->where('delivery_status', ProductRequestDeliveryStatus::InTransit->value)
            ->count();

        return view('products.requests.index', [
            'requests' => (clone $visible)
                ->with(['location', 'brand', 'category', 'requester', 'reviewer', 'createdProduct'])
                ->when($status === 'in_transit', function ($query): void {
                    $query->where('status', ProductRequestStatus::Approved->value)
                        ->where('delivery_status', ProductRequestDeliveryStatus::InTransit->value);
                }, function ($query) use ($status): void {
                    $query->when($status !== '', fn ($inner) => $inner->where('status', $status));
                })
                ->latest('id')
                ->paginate(15)
                ->withQueryString(),
            'currentStatus' => $status,
            'search' => $search,
            'branchId' => $branchId,
            'branches' => BranchScope::isUnrestricted($request->user())
                ? Location::query()->active()->orderBy('name')->get()
                : collect(),
            'statusCounts' => [
                'all' => (int) $statusCounts->sum(),
                'pending' => (int) ($statusCounts[ProductRequestStatus::Pending->value] ?? 0),
                'in_transit' => $inTransitCount,
                'approved' => (int) ($statusCounts[ProductRequestStatus::Approved->value] ?? 0),
                'rejected' => (int) ($statusCounts[ProductRequestStatus::Rejected->value] ?? 0),
            ],
        ]);
    }

    /**
     * Show the streamlined new product request form alongside low-stock
     * product suggestions so managers can quickly restock existing items.
     */
    public function create(Request $request): View
    {
        $this->authorize('create', ProductRequest::class);

        $user = $request->user();
        $branchId = BranchScope::locationId($user);

        return view('products.requests.create', [
            'brands' => Brand::orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(),
            'branchName' => $user->branch?->name ?? 'All Branches',
            'lowStockThreshold' => (int) Setting::get('low_stock_threshold', 5),
            'lowStockSuggestions' => LowStockSuggestionService::forUser($user, 6),
            'canRequestStock' => $branchId !== null && $user->can('createRequest', StockTransfer::class),
        ]);
    }

    /**
     * Live catalog matches for the product name input so managers can see if
     * the item already exists and request stock instead.
     */
    public function suggestions(Request $request): JsonResponse
    {
        $this->authorize('create', ProductRequest::class);

        $term = trim($request->string('q')->toString());

        if (mb_strlen($term) < 2) {
            return response()->json(['items' => []]);
        }

        $user = $request->user();
        $branchId = BranchScope::locationId($user);
        $canRequestStock = $branchId !== null && $user->can('createRequest', StockTransfer::class);

        $products = Product::query()
            ->with(['brand', 'category', 'stockRow'])
            ->active()
            ->search($term)
            ->orderBy('name')
            ->limit(5)
            ->get();

        $presented = LowStockSuggestionService::presentUnitsForRequest(
            $products->map(fn (Product $product) => $product->stockRow)->filter(),
            $branchId
        )->keyBy('product_id');

        $items = $products->map(function (Product $product) use ($presented, $canRequestStock): array {
            $meta = $presented->get($product->id);
            $bestSource = $meta['best_source'] ?? null;

            return [
                'product_id' => $product->id,
                'product_code' => $product->product_id,
                'display_name' => $product->displayName(),
                'brand_name' => $product->brand?->name,
                'category_name' => $product->category?->name,
                'unit' => $meta['unit'] ?? 'Pcs',
                'branch_stock' => $meta['branch_stock'] ?? 0,
                'best_source' => $bestSource,
                'request_stock_url' => $canRequestStock && $product->stockRow !== null
                    ? route('stock-transfers.requests.create', array_filter([
                        'product' => $product->id,
                        'from' => $bestSource['location_id'] ?? null,
                    ]))
                    : null,
            ];
        })->values();

        return response()->json(['items' => $items]);
    }

    /**
     * Record the request for the Super Admin. The requesting branch is always
     * the acting user's own branch.
     */
    public function store(SubmitProductRequestRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $productRequest = ProductRequest::create([
            'location_id' => BranchScope::locationId($request->user()),
            'status' => ProductRequestStatus::Pending,
            'name' => $validated['name'],
            'photo' => $this->storePhoto($request),
            'brand_id' => $validated['brand_id'] ?? null,
            'category_id' => $validated['category_id'] ?? null,
            'model' => $validated['model'] ?? null,
            'barcode' => $validated['barcode'] ?? null,
            'storage' => $validated['storage'] ?? null,
            'color' => $validated['color'] ?? null,
            'purchase_price' => $validated['purchase_price'] ?? null,
            'sale_price' => $validated['sale_price'] ?? null,
            'quantity' => (int) ($validated['quantity'] ?? 0),
            'unit' => $validated['unit'] ?? 'Pcs',
            'product_status' => $validated['status'] ?? 'active',
            'note' => $validated['note'] ?? null,
            'requested_by' => $request->user()->id,
        ]);

        AuditService::created($productRequest, "Product request '{$productRequest->displayName()}' submitted.");

        ProductRequestNotifier::submitted($productRequest);

        return redirect()->route('products.requests.show', $productRequest)
            ->with('success', "Product request '{$productRequest->displayName()}' submitted. It is added to the catalog once the Super Admin approves it.");
    }

    /**
     * Show the details of a request and, for the Super Admin, its decision
     * alongside the requesting branch's stock for verification.
     */
    public function show(Request $request, ProductRequest $productRequest): View
    {
        $this->authorize('view', $productRequest);

        $productRequest->load(['location', 'brand', 'category', 'requester', 'reviewer', 'createdProduct.stockRow', 'receivedBy']);

        $branchStockVerification = $request->user()?->isSuperAdmin()
            ? LowStockSuggestionService::branchVerificationFor($productRequest)
            : null;

        return view('products.requests.show', [
            'productRequest' => $productRequest,
            'branchStockVerification' => $branchStockVerification,
        ]);
    }

    /**
     * Approve a request: the product is created through ProductService, exactly
     * like the Add Product form does. Duplicates are re-checked at this point,
     * since the catalog may have changed since the request was submitted.
     */
    public function approve(ProductRequest $productRequest): RedirectResponse
    {
        $this->authorize('approve', $productRequest);

        $result = DB::transaction(function () use ($productRequest): Product|string {
            $locked = ProductRequest::query()->whereKey($productRequest->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                return "Product request '{$locked->displayName()}' is no longer awaiting approval.";
            }

            $duplicate = ProductService::duplicateMessage($locked->brand_id, (string) $locked->model, $locked->storage, $locked->color, $locked->barcode);

            if ($duplicate !== null) {
                return "Product request '{$locked->displayName()}' cannot be approved: {$duplicate}";
            }

            $original = $locked->getOriginal();

            $product = ProductService::create(
                $locked->toProductAttributes() + [
                    'created_by' => Auth::id(),
                    'location_id' => Location::mainWarehouse()?->id,
                ],
                (int) $locked->quantity,
                $locked->unit,
            );

            $locked->update([
                'status' => ProductRequestStatus::Approved,
                'delivery_status' => ProductRequestDeliveryStatus::InTransit,
                'reviewed_by' => Auth::id(),
                'reviewed_at' => now(),
                'created_product_id' => $product->id,
            ]);

            AuditService::updated($locked, $original, "Product request '{$locked->displayName()}' approved. Product '{$product->name}' ({$product->product_id}) created.");

            return $product;
        });

        if (is_string($result)) {
            return back()->with('error', $result);
        }

        $productRequest->refresh();

        ProductRequestNotifier::approved($productRequest, Auth::user(), $result);

        return redirect()->route('products.requests.show', $productRequest)
            ->with('success', "Product '{$result->displayName()}' added to the catalog.");
    }

    /**
     * Reject a request with a reason. Nothing is added to the catalog.
     */
    public function reject(Request $request, ProductRequest $productRequest): RedirectResponse
    {
        $this->authorize('reject', $productRequest);

        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];

        $original = $productRequest->getOriginal();

        $productRequest->update([
            'status' => ProductRequestStatus::Rejected,
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
            'rejection_reason' => $reason,
        ]);

        // A rejected request never becomes a product, so its photo is not kept.
        if ($original['photo'] ?? null) {
            Storage::disk('public')->delete($original['photo']);
        }

        AuditService::updated($productRequest, $original, "Product request '{$productRequest->displayName()}' rejected.");

        $productRequest->refresh();

        ProductRequestNotifier::rejected($productRequest, Auth::user(), $reason);

        return redirect()->route('products.requests.show', $productRequest)
            ->with('success', "Product request '{$productRequest->displayName()}' rejected.");
    }

    /**
     * The requesting branch receives the approved product: the delivery leg
     * flips to "Delivered" and the product's opening stock moves from the
     * Main Warehouse (its assigned branch) to the branch's ledger.
     */
    public function receive(ProductRequest $productRequest): RedirectResponse
    {
        $this->authorize('receive', $productRequest);

        if (! $productRequest->isApproved() || ! $productRequest->isInTransit()) {
            return back()->with('error', "Product request '{$productRequest->displayName()}' is not awaiting delivery.");
        }

        try {
            DB::transaction(function () use ($productRequest): void {
                $locked = ProductRequest::query()->whereKey($productRequest->id)->lockForUpdate()->firstOrFail();

                if (! $locked->isApproved() || ! $locked->isInTransit()) {
                    throw new \RuntimeException('No longer awaiting delivery.');
                }

                $unit = $locked->createdProduct?->stockRow;
                $warehouseId = $locked->createdProduct?->location_id;
                $branchId = $locked->location_id;
                $quantity = (int) $locked->quantity;

                if ($unit !== null && $quantity > 0 && $branchId !== null) {
                    StockService::transferBetweenLocations(
                        $unit,
                        $quantity,
                        $warehouseId,
                        $branchId,
                        $locked,
                        "Product request '{$locked->displayName()}' received at the branch."
                    );
                }

                $locked->update([
                    'delivery_status' => ProductRequestDeliveryStatus::Delivered,
                    'delivered_at' => now(),
                    'received_by' => Auth::id(),
                ]);
            });
        } catch (\RuntimeException) {
            return back()->with('error', "Product request '{$productRequest->displayName()}' is no longer awaiting delivery.");
        } catch (InsufficientStockException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $productRequest->refresh();

        AuditService::updated($productRequest, $productRequest->getOriginal(), "Product request '{$productRequest->displayName()}' received at ".($productRequest->location?->name ?? 'the branch').'.');

        ProductRequestNotifier::delivered($productRequest, Auth::user());

        return redirect()->route('products.requests.show', $productRequest)
            ->with('success', "Product request '{$productRequest->displayName()}' received at ".($productRequest->location?->name ?? 'the branch').'.');
    }

    /**
     * Store the uploaded photo with the request and return its public path.
     */
    private function storePhoto(Request $request): ?string
    {
        return $request->hasFile('photo')
            ? $request->file('photo')->store('product-photos', 'public')
            : null;
    }
}
