<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ProductUnitStatus;
use App\Http\Requests\Product\StoreProductImeisRequest;
use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductPhoto;
use App\Models\ProductUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\AuditService;
use App\Services\BranchScope;
use App\Services\ProductService;
use App\Services\ProductUnitService;
use App\Services\StockService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class ProductController extends Controller
{
    /**
     * Display a listing of products.
     *
     * Strict branch isolation — the Products section is availability-based:
     *  - Super Admin sees the full shared catalog;
     *  - branch users see only the products currently in stock at their own
     *    branch. When they search for a product that is NOT available there,
     *    its details are still shown together with the branch(es) that do
     *    have it in stock (name + available quantity) — "out of stock here,
     *    available at X";
     *  - restricted users without a branch assignment see nothing.
     */
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Product::class);

        $user = $request->user();

        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $catalogQuery = Product::query()
            ->with(['brand', 'category', 'location'])
            ->when($request->filled('search'), fn ($q) => $q->search($request->string('search')->toString()))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->string('status')->toString()))
            ->when($request->filled('brand_id'), fn ($q) => $q->where('brand_id', $request->integer('brand_id')))
            ->when($request->filled('category_id'), fn ($q) => $q->where('category_id', $request->integer('category_id')));

        // Super Admin: the catalog, defaulting to the Main Warehouse branch,
        // with a branch filter to switch between branches. Includes both
        // products assigned to the selected branch AND products that hold
        // available stock there (e.g. received via Purchase Order or Transfer).
        if (BranchScope::isUnrestricted($user)) {
            $selectedLocationId = $request->filled('location_id')
                ? $request->integer('location_id')
                : Location::mainWarehouse()?->id;

            $quantitiesByUnit = $selectedLocationId !== null
                ? StockService::availableQuantitiesByUnitAt($selectedLocationId)
                : [];

            $unitProductIds = $quantitiesByUnit === []
                ? collect()
                : Unit::query()->whereIn('id', array_keys($quantitiesByUnit))->pluck('product_id', 'id');

            $stockedProductIds = $unitProductIds
                ->filter(fn ($productId, $unitId): bool => ($quantitiesByUnit[$unitId] ?? 0) > 0)
                ->values()
                ->map(fn ($productId): int => (int) $productId)
                ->all();

            $branchQtyByProduct = $unitProductIds
                ->mapWithKeys(fn ($productId, $unitId): array => [
                    (int) $productId => $quantitiesByUnit[(int) $unitId] ?? 0,
                ])
                ->all();

            return view('products.index', [
                'products' => (clone $catalogQuery)
                    ->when($selectedLocationId !== null, function (Builder $q) use ($selectedLocationId, $stockedProductIds): void {
                        $q->where(function (Builder $scope) use ($selectedLocationId, $stockedProductIds): void {
                            $scope->where('location_id', $selectedLocationId);
                            if ($stockedProductIds !== []) {
                                $scope->orWhereIn('id', $stockedProductIds);
                            }
                        });
                    })
                    ->latest('id')
                    ->paginate($perPage)
                    ->withQueryString(),
                'perPage' => $perPage,
                'brands' => Brand::orderBy('name')->get(),
                'categories' => Category::orderBy('name')->get(),
                'locations' => Location::active()->orderBy('name')->get(),
                'selectedLocationId' => $selectedLocationId,
                'catalogScopeIds' => null,
                'branchQtyByProduct' => $branchQtyByProduct,
                'crossBranchResults' => collect(),
                'printProducts' => $this->printableProducts($user),
            ]);
        }

        $branchId = BranchScope::locationId($user);
        $quantitiesByUnit = $branchId === null ? [] : StockService::availableQuantitiesByUnitAt($branchId);

        // Unassigned users see no operational data at all.
        $unitProductIds = $quantitiesByUnit === []
            ? collect()
            : Unit::query()->whereIn('id', array_keys($quantitiesByUnit))->pluck('product_id', 'id');

        $availableProductIds = $unitProductIds
            ->filter(fn ($productId, $unitId): bool => ($quantitiesByUnit[$unitId] ?? 0) > 0)
            ->values()
            ->map(fn ($productId): int => (int) $productId)
            ->all();

        $branchQtyByProduct = $unitProductIds
            ->mapWithKeys(fn ($productId, $unitId): array => [
                (int) $productId => $quantitiesByUnit[(int) $unitId] ?? 0,
            ])
            ->all();

        $products = (clone $catalogQuery)
            ->whereIn('id', $availableProductIds)
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        // Cross-branch search: products matching the search that are not
        // available at the user's own branch, with the branch(es) that do
        // have them in stock (name + available quantity). Only assigned
        // users get this — unassigned users see nothing operational.
        $crossBranchResults = collect();

        if ($request->filled('search') && $branchId !== null) {
            $availableLookup = array_flip($availableProductIds);

            $missing = (clone $catalogQuery)
                ->latest('id')
                ->limit(50)
                ->get()
                ->reject(fn (Product $product): bool => isset($availableLookup[$product->id]));

            $availability = StockService::availabilityAcross(
                $missing->map(fn (Product $product): ?int => $product->stockRow?->id)->filter()->all()
            )->groupBy('unit_id');

            $crossBranchResults = $missing->values()->map(fn (Product $product): array => [
                'product' => $product,
                'branches' => $availability->get($product->stockRow?->id, collect()),
            ]);
        }

        return view('products.index', [
            'products' => $products,
            'perPage' => $perPage,
            'brands' => Brand::orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(),
            'locations' => collect(),
            'selectedLocationId' => null,
            'catalogScopeIds' => $availableProductIds,
            'branchQtyByProduct' => $branchQtyByProduct,
            'crossBranchResults' => $crossBranchResults,
            'printProducts' => $this->printableProducts($user),
        ]);
    }

    /**
     * Stock invoice: the IMEI units added to stock within a date and time
     * range, optionally narrowed to one product or branch. Branch users only
     * ever see their own branch's units.
     */
    public function stockInvoice(Request $request): View
    {
        $this->authorize('viewAny', Product::class);

        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d\TH:i'],
            'to' => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:from'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
        ]);

        $user = $request->user();
        $timezone = config('app.timezone');
        $from = Carbon::createFromFormat('Y-m-d\TH:i', $validated['from'], $timezone)->startOfMinute();
        $to = Carbon::createFromFormat('Y-m-d\TH:i', $validated['to'], $timezone)->endOfMinute();

        $locationId = BranchScope::isUnrestricted($user)
            ? ($validated['location_id'] ?? null)
            : BranchScope::locationId($user);

        abort_if($locationId === null && BranchScope::isRestricted($user), 403, 'Assign your account to a branch to print stock invoices.');

        $units = ProductUnit::query()
            ->with(['product.brand'])
            ->whereBetween('created_at', [$from, $to])
            ->when(filled($validated['product_id'] ?? null), fn (Builder $query) => $query->where('product_id', $validated['product_id']))
            ->when($locationId !== null, fn (Builder $query) => $query->where('location_id', $locationId))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return view('products.stock-invoice', [
            'units' => $units,
            'from' => $from,
            'to' => $to,
            'product' => filled($validated['product_id'] ?? null) ? Product::query()->find($validated['product_id']) : null,
            'location' => $locationId !== null ? Location::query()->find($locationId) : null,
        ]);
    }

    /**
     * Register IMEI units for an existing product. The Super Admin picks the
     * branch (default: Main Warehouse); branch users always add to their own branch.
     */
    public function addImeis(StoreProductImeisRequest $request, Product $product): RedirectResponse
    {
        $user = $request->user();

        $locationId = BranchScope::isUnrestricted($user)
            ? ($request->integer('location_id') ?: Location::mainWarehouse()?->id)
            : BranchScope::locationId($user);

        abort_if($locationId === null && BranchScope::isRestricted($user), 403, 'Assign your account to a branch before adding IMEIs.');

        $result = ProductUnitService::registerImeis($product, $locationId, $request->validated('imeis'), $user->id);

        return redirect()->route('products.edit', $product)
            ->with('success', "{$result['added']} new unit(s) added to stock, {$result['filled']} pending unit(s) given an IMEI. Stock is now {$result['stock']}.");
    }

    /**
     * Show the form for creating a new product.
     */
    public function create(): View
    {
        $this->authorize('create', Product::class);

        return view('products.create', [
            'product' => new Product,
            'brands' => Brand::orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(),
            'locations' => Location::active()->orderBy('name')->get(),
            'mainWarehouseId' => Location::mainWarehouse()?->id,
        ]);
    }

    /**
     * Store the product details with one or more variant cards. Cards sharing
     * the same brand, model, storage and colour become one product; an existing
     * product with that identity is reused. Every card's IMEIs become units.
     */
    public function store(StoreProductRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $photoPaths = array_values(array_filter([$this->storePhoto($request), ...$this->storeUploadedPhotos($request)]));
        $photoUrls = $validated['photo_urls'] ?? [];

        try {
            $summary = DB::transaction(fn (): array => $this->registerVariants($validated, $request->user()->id, $photoPaths, $photoUrls));
        } catch (ValidationException $exception) {
            $this->deletePhotoFiles($photoPaths);

            return back()->withInput()->withErrors($exception->errors());
        } catch (Throwable $exception) {
            $this->deletePhotoFiles($photoPaths);

            throw $exception;
        }

        return redirect()->route('products.index')
            ->with('success', "{$summary['units']} units added to stock across {$summary['products']} products.");
    }

    /**
     * Read-only view of one product: its details, stock and every IMEI unit.
     *
     * Branch users only see products in stock at their own branch, the same
     * availability rule as the products list. Their stock figure is the
     * quantity at that branch; the Super Admin sees the shared stock row.
     */
    public function show(Product $product): View
    {
        $this->authorize('view', $product);

        $product->load([
            'brand',
            'category',
            'location',
            'stockRow',
            'photos',
            'productUnits' => fn ($units) => $units->with(['location', 'purchaseOrderItem.purchaseOrder'])->orderBy('id'),
        ]);

        $user = Auth::user();
        $stockRow = $product->stockRow;
        $branchId = BranchScope::locationId($user);
        $isBranchScoped = BranchScope::isRestricted($user);

        $stockQuantity = match (true) {
            ! $isBranchScoped => (int) ($stockRow?->quantity ?? 0),
            $branchId === null || $stockRow === null => 0,
            default => StockService::availableForLocation($stockRow, $branchId),
        };

        abort_if($isBranchScoped && $stockQuantity < 1, 403, 'This product is not in stock at your branch.');

        $statusCounts = collect(ProductUnitStatus::cases())
            ->mapWithKeys(fn (ProductUnitStatus $status): array => [
                $status->value => $product->productUnits->filter(fn (ProductUnit $unit): bool => $unit->status === $status)->count(),
            ])
            ->all();

        return view('products.show', [
            'product' => $product,
            'brand' => $product->brand,
            'category' => $product->category,
            'location' => $product->location,
            'stockQuantity' => $stockQuantity,
            'stockUnit' => $stockRow?->unit ?? 'Pcs',
            'isBranchScoped' => $isBranchScoped,
            'productUnits' => $product->productUnits,
            'statusCounts' => $statusCounts,
        ]);
    }

    /**
     * Show the form for editing the specified product.
     */
    public function edit(Product $product): View
    {
        $this->authorize('update', $product);

        $user = Auth::user();
        $imeiLocation = BranchScope::isUnrestricted($user)
            ? Location::mainWarehouse() ?? $product->location
            : Location::query()->find(BranchScope::locationId($user));

        $product->loadMissing('photos');

        return view('products.edit', [
            'product' => $product,
            'existingPhotos' => $product->photos,
            'brands' => Brand::orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(),
            'locations' => Location::active()->orderBy('name')->get(),
            'imeiUnits' => $product->productUnits()->with('location')->latest('id')->get(),
            'imeiLocation' => $imeiLocation,
            'canChooseImeiLocation' => BranchScope::isUnrestricted($user),
        ]);
    }

    /**
     * Update the specified product in storage. Stock is never edited here:
     * it moves only through IMEI units (see addImeis).
     */
    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $original = $product->getOriginal();
        $validated = $request->validated();
        $unitOfMeasure = $validated['unit'] ?? null;
        $photoUrls = $validated['photo_urls'] ?? [];
        unset($validated['unit'], $validated['photos'], $validated['photo_urls']);

        if (blank($validated['name'] ?? null)) {
            $validated['name'] = $this->generatedProductName((int) $validated['brand_id'], $validated['model']);
        }

        $legacyPhotoPath = $this->storePhoto($request);

        if ($legacyPhotoPath === null) {
            $this->backfillLegacyPhoto($product);
        }

        $this->attachPhotos($product, array_values(array_filter([$legacyPhotoPath, ...$this->storeUploadedPhotos($request)])), $photoUrls);

        $validated['photo'] = $legacyPhotoPath ?? $product->photo;

        $product->update($validated);

        $this->deleteReplacedPhoto($request, $original);

        $this->syncStockUnit($product, $unitOfMeasure, $request->user()->id);

        AuditService::updated($product, $original, "Product '{$product->name}' ({$product->product_id}) updated.");

        return redirect()->route('products.index')
            ->with('success', "Product '{$product->name}' updated successfully.");
    }

    /**
     * Remove the specified product from storage.
     */
    public function destroy(Product $product): RedirectResponse
    {
        $this->authorize('delete', $product);

        // A product variant and its stock row live and die together.
        $product->stockRow?->delete();
        $product->delete();

        AuditService::deleted($product, "Product '{$product->name}' ({$product->product_id}) deleted.");

        return redirect()->route('products.index')
            ->with('success', "Product '{$product->name}' deleted successfully.");
    }

    /**
     * Toggle active/inactive status of the specified product.
     */
    public function toggleStatus(Product $product): RedirectResponse
    {
        $this->authorize('toggleStatus', $product);

        $oldStatus = $product->status;
        $newStatus = $product->status === 'active' ? 'inactive' : 'active';

        $product->update(['status' => $newStatus]);

        AuditService::log(
            'updated',
            $product,
            ['status' => $oldStatus],
            ['status' => $newStatus],
            "Product '{$product->name}' ({$product->product_id}) status changed to {$newStatus}."
        );

        return back()->with('success', "Product '{$product->name}' status updated to ".ucfirst($newStatus).'.');
    }

    /**
     * Keep the product's single stock row in place and in the chosen unit.
     * Quantity is never set here: it follows the IMEI units.
     */
    private function syncStockUnit(Product $product, ?string $unitOfMeasure, int $userId): void
    {
        $stockRow = $product->stockRow;

        if (! $stockRow) {
            $product->stockRow()->create([
                'quantity' => 0,
                'unit' => $unitOfMeasure ?? 'Pcs',
                'created_by' => $userId,
            ]);

            return;
        }

        if ($unitOfMeasure !== null && $unitOfMeasure !== $stockRow->unit) {
            $stockRow->update(['unit' => $unitOfMeasure]);
        }
    }

    /**
     * Product name generated from the brand and model when none is typed.
     */
    private function generatedProductName(int $brandId, string $model): string
    {
        $brandName = Brand::query()->whereKey($brandId)->value('name') ?? '';

        return trim($brandName.' '.$model);
    }

    /**
     * Products that have IMEI units, for the stock invoice filter. Branch
     * users only see products that have units at their own branch.
     *
     * @return Collection<int, Product>
     */
    private function printableProducts(User $user): Collection
    {
        $branchId = BranchScope::locationId($user);

        if (BranchScope::isRestricted($user) && $branchId === null) {
            return collect();
        }

        return Product::query()
            ->whereHas('productUnits', fn (Builder $units) => $units
                ->when(BranchScope::isRestricted($user), fn (Builder $query) => $query->where('location_id', $branchId)))
            ->orderBy('name')
            ->get(['id', 'name', 'storage', 'color']);
    }

    /**
     * Store the uploaded photo and return its public path.
     */
    private function storePhoto(Request $request): ?string
    {
        return $request->hasFile('photo')
            ? $request->file('photo')->store('product-photos', 'public')
            : null;
    }

    /**
     * Store the uploaded photos in the gallery folder and return their paths.
     *
     * @return array<int, string>
     */
    private function storeUploadedPhotos(Request $request): array
    {
        return collect(Arr::wrap($request->file('photos', [])))
            ->filter(fn (mixed $file): bool => $file instanceof UploadedFile)
            ->map(fn (UploadedFile $file): string => Storage::disk('public')->putFile('product-photos', $file))
            ->values()
            ->all();
    }

    /**
     * Remove the previous photo when a replacement was uploaded and no gallery
     * photo still points at the same file.
     *
     * @param  array<string, mixed>  $original
     */
    private function deleteReplacedPhoto(Request $request, array $original): void
    {
        $previous = $original['photo'] ?? null;

        if ($previous && $request->hasFile('photo') && ! ProductPhoto::query()->where('path', $previous)->exists()) {
            Storage::disk('public')->delete($previous);
        }
    }

    /**
     * @param  array<int, string>  $photoPaths
     */
    private function deletePhotoFiles(array $photoPaths): void
    {
        foreach ($photoPaths as $photoPath) {
            Storage::disk('public')->delete($photoPath);
        }
    }

    /**
     * Keep a product's legacy single photo in its gallery before new photos are appended.
     */
    private function backfillLegacyPhoto(Product $product): void
    {
        if ($product->photo && ! $product->photos()->exists()) {
            $product->photos()->create(['path' => $product->photo, 'sort_order' => 0]);
        }
    }

    /**
     * Append stored photo files and photo URLs to the end of a product's gallery.
     *
     * @param  array<int, string>  $photoPaths
     * @param  array<int, string>  $photoUrls
     */
    private function attachPhotos(Product $product, array $photoPaths, array $photoUrls): void
    {
        $sortOrder = $product->photos()->count();

        foreach ($photoPaths as $photoPath) {
            $product->photos()->create(['path' => $photoPath, 'sort_order' => $sortOrder++]);
        }

        foreach ($photoUrls as $photoUrl) {
            $product->photos()->create(['url' => $photoUrl, 'sort_order' => $sortOrder++]);
        }
    }

    /**
     * Create or reuse one product per distinct brand, model, storage and colour,
     * then record the IMEIs of every variant card under its product. Every
     * product gets the same gallery photos.
     *
     * @param  array<string, mixed>  $validated
     * @param  array<int, string>  $photoPaths
     * @param  array<int, string>  $photoUrls
     * @return array{units: int, products: int}
     *
     * @throws ValidationException when an IMEI is already registered to a unit.
     */
    private function registerVariants(array $validated, int $userId, array $photoPaths, array $photoUrls): array
    {
        $units = 0;
        $groups = $this->groupVariantsByIdentity($validated['variants']);

        foreach ($groups as $group) {
            $product = Product::query()
                ->matchingIdentity((int) $validated['brand_id'], $validated['model'], $group['storage'], $group['color'])
                ->first();

            if ($product === null) {
                $product = ProductService::create([
                    'name' => $validated['name'] ?? null,
                    'brand_id' => (int) $validated['brand_id'],
                    'model' => $validated['model'],
                    'storage' => $group['storage'],
                    'color' => $group['color'],
                    'category_id' => $validated['category_id'] ?? null,
                    'location_id' => $validated['location_id'] ?? null,
                    'purchase_price' => $validated['purchase_price'] ?? null,
                    'sale_price' => $validated['sale_price'] ?? null,
                    'status' => $validated['status'],
                    'note' => $validated['note'] ?? null,
                    'barcode' => $validated['barcode'] ?? null,
                    'photo' => $photoPaths[0] ?? null,
                    'created_by' => $userId,
                ], 0, $validated['unit'] ?? 'Pcs');
            } else {
                $this->backfillLegacyPhoto($product);

                if ($product->photo === null && $photoPaths !== []) {
                    $product->update(['photo' => $photoPaths[0]]);
                }
            }

            $this->attachPhotos($product, $photoPaths, $photoUrls);

            try {
                $result = ProductUnitService::registerImeis($product, $product->location_id, $group['rows'], $userId);
            } catch (ValidationException $exception) {
                throw ValidationException::withMessages($this->remapImeiErrors($exception, $group['indexes']));
            }

            $units += $result['added'] + $result['filled'];
        }

        return ['units' => $units, 'products' => count($groups)];
    }

    /**
     * Variant cards grouped by their storage and colour pair. Each group is one product.
     *
     * @param  array<int, array<string, mixed>>  $variants
     * @return array<int, array{storage: ?string, color: ?string, rows: array<int, array{imei_1: ?string, imei_2: ?string}>, indexes: array<int, int>}>
     */
    private function groupVariantsByIdentity(array $variants): array
    {
        $variants = array_values($variants);
        $normalizedRows = ProductUnitService::normalizeRows($variants);
        $groups = [];

        foreach ($variants as $index => $variant) {
            $storage = $this->trimmedOrNull($variant['storage'] ?? null);
            $color = $this->trimmedOrNull($variant['color'] ?? null);
            $key = json_encode([mb_strtolower($storage ?? ''), mb_strtolower($color ?? '')]);

            $groups[$key] ??= ['storage' => $storage, 'color' => $color, 'rows' => [], 'indexes' => []];
            $groups[$key]['rows'][] = $normalizedRows[$index];
            $groups[$key]['indexes'][] = $index;
        }

        return array_values($groups);
    }

    /**
     * Point IMEI errors raised for a product's rows back at the variant card they came from.
     *
     * @param  array<int, int>  $variantIndexes  Original variant card index for each IMEI row of the product.
     * @return array<string, array<int, string>>
     */
    private function remapImeiErrors(ValidationException $exception, array $variantIndexes): array
    {
        $errors = [];

        foreach ($exception->errors() as $key => $messages) {
            if (preg_match('/^imeis\.(\d+)\.(imei_[12])$/', (string) $key, $matches) === 1) {
                $key = "variants.{$variantIndexes[(int) $matches[1]]}.{$matches[2]}";
            }

            $errors[$key] = $messages;
        }

        return $errors;
    }

    private function trimmedOrNull(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
