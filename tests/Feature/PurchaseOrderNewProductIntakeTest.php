<?php

declare(strict_types=1);

use App\Enums\ProductUnitStatus;
use App\Models\Brand;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * A purchase payload that names a product by brand, model and variant only.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function intakePayload(Supplier $supplier, Location $location, array $overrides = []): array
{
    return array_merge([
        'order_date' => now()->format('Y-m-d\TH:i'),
        'supplier_id' => $supplier->id,
        'location_id' => $location->id,
        'tax_rate' => 0,
        'items' => [
            ['brand_name' => 'Realme', 'model' => 'C55', 'storage' => '128GB', 'color' => 'Black', 'quantity' => 4, 'unit_price' => 300],
        ],
    ], $overrides);
}

/**
 * @return array{0: Supplier, 1: Location}
 */
function intakeSupplierAndLocation(): array
{
    return [
        Supplier::factory()->create(['opening_balance' => 0, 'purchase_due' => 0, 'purchase_return_due' => 0]),
        Location::factory()->create(),
    ];
}

it('takes a receipt for a product that is not in the catalog yet', function () {
    actingAsSuperAdmin();

    [$supplier, $location] = intakeSupplierAndLocation();

    $this->post(route('purchase-orders.store'), intakePayload($supplier, $location))
        ->assertRedirect(route('purchase-invoices.index'));

    $order = PurchaseOrder::query()->firstOrFail();
    $item = $order->items->sole();

    expect($item->brand_name)->toBe('Realme')
        ->and($item->model)->toBe('C55')
        ->and($item->storage)->toBe('128GB')
        ->and($item->color)->toBe('Black')
        ->and($item->product_id)->toBe(Product::query()->sole()->id)
        ->and($item->displayName())->toBe('Realme C55 (128GB / Black)');
});

it('creates the catalog product with its stock when the order is received', function () {
    actingAsSuperAdmin();

    [$supplier, $location] = intakeSupplierAndLocation();

    $this->post(route('purchase-orders.store'), intakePayload($supplier, $location))
        ->assertRedirect(route('purchase-invoices.index'));

    $order = PurchaseOrder::query()->firstOrFail();
    $product = Product::query()->sole();

    expect($product->brand?->name)->toBe('Realme')
        ->and($product->model)->toBe('C55')
        ->and($product->storage)->toBe('128GB')
        ->and($product->color)->toBe('Black')
        ->and($product->stockRow->quantity)->toBe(4)
        ->and(Brand::query()->where('name', 'Realme')->exists())->toBeTrue()
        ->and($order->items->sole()->fresh()->product_id)->toBe($product->id);
});

it('reuses the same product when a later receipt has the same brand, model and variant', function () {
    actingAsSuperAdmin();

    [$supplier, $location] = intakeSupplierAndLocation();

    $this->post(route('purchase-orders.store'), intakePayload($supplier, $location))->assertRedirect();

    $this->post(route('purchase-orders.store'), intakePayload($supplier, $location, [
        'items' => [
            ['brand_name' => 'realme', 'model' => 'c55', 'storage' => '128gb', 'color' => 'black', 'quantity' => 3, 'unit_price' => 310],
        ],
    ]))->assertRedirect();

    $product = Product::query()->sole();

    expect(Brand::query()->count())->toBe(1)
        ->and($product->stockRow->quantity)->toBe(7);
});

it('adds one pending IMEI unit per received piece', function () {
    actingAsSuperAdmin();

    [$supplier, $location] = intakeSupplierAndLocation();

    $this->post(route('purchase-orders.store'), intakePayload($supplier, $location))->assertRedirect();

    $product = Product::query()->sole();
    $item = PurchaseOrder::query()->firstOrFail()->items->sole()->fresh();
    $units = ProductUnit::query()->where('product_id', $product->id);

    expect($units->pendingImei()->count())->toBe(4)
        ->and($units->count())->toBe(4)
        ->and($units->get()->every(fn (ProductUnit $unit): bool => $unit->purchase_order_item_id === $item->id
            && $unit->location_id === $location->id
            && $unit->imei_1 === null))->toBeTrue()
        ->and(ProductUnitStatus::PendingImei)->toBe($units->first()->status);
});

it('removes the pending units and the stock when the receipt is deleted', function () {
    actingAsSuperAdmin();

    [$supplier, $location] = intakeSupplierAndLocation();

    $this->post(route('purchase-orders.store'), intakePayload($supplier, $location))->assertRedirect();

    $order = PurchaseOrder::query()->firstOrFail();
    $product = Product::query()->sole();

    $this->delete(route('purchase-invoices.destroy', $order))
        ->assertRedirect(route('purchase-invoices.index'))
        ->assertSessionHasNoErrors();

    expect($product->stockRow->fresh()->quantity)->toBe(0)
        ->and(ProductUnit::query()->where('product_id', $product->id)->count())->toBe(0);
});

it('refuses to delete a receipt when one of its units already has an IMEI', function () {
    actingAsSuperAdmin();

    [$supplier, $location] = intakeSupplierAndLocation();

    $this->post(route('purchase-orders.store'), intakePayload($supplier, $location))->assertRedirect();

    $order = PurchaseOrder::query()->firstOrFail();
    $product = Product::query()->sole();

    ProductUnit::query()
        ->where('product_id', $product->id)
        ->firstOrFail()
        ->update(['status' => ProductUnitStatus::InStock, 'imei_1' => '356938035643809']);

    $this->delete(route('purchase-invoices.destroy', $order))
        ->assertSessionHas('error', 'Some units of purchase order '.$order->reference_no.' already have IMEIs entered and are in stock, so the receipt cannot be reversed.');

    expect($order->fresh())->not->toBeNull()
        ->and($order->fresh()->purchase_status->value)->toBe('received')
        ->and($product->stockRow->fresh()->quantity)->toBe(4)
        ->and(ProductUnit::query()->where('product_id', $product->id)->count())->toBe(4);
});

it('renders the IMEI 1 scanner on purchase order create without IMEI 2', function () {
    actingAsSuperAdmin();

    $this->get(route('purchase-orders.create'))
        ->assertOk()
        ->assertSee('Products Received')
        ->assertSee('Add Product')
        ->assertSee('IMEI 1 Scanner')
        ->assertSee('Add IMEI 1')
        ->assertDontSee('IMEI 2');
});

it('creates InStock units with IMEI 1 for scanned devices and PendingImei for remaining quantity', function () {
    actingAsSuperAdmin();

    [$supplier, $location] = intakeSupplierAndLocation();

    $this->post(route('purchase-orders.store'), intakePayload($supplier, $location, [
        'items' => [
            [
                'brand_name' => 'Samsung',
                'model' => 'Galaxy A55',
                'storage' => '8GB/256GB',
                'color' => 'Iceblue',
                'quantity' => 3,
                'unit_price' => 38000,
                'imeis' => ['351234-567890-111', '351234567890222'],
            ],
        ],
    ]))->assertRedirect(route('purchase-invoices.index'));

    $product = Product::query()->sole();
    $units = ProductUnit::query()->where('product_id', $product->id)->orderBy('id')->get();

    expect($units)->toHaveCount(3)
        ->and($units->where('status', ProductUnitStatus::InStock)->pluck('imei_1')->all())
        ->toBe(['351234567890111', '351234567890222'])
        ->and($units->where('status', ProductUnitStatus::InStock)->pluck('imei_2')->unique()->all())
        ->toBe([null])
        ->and($units->where('status', ProductUnitStatus::PendingImei)->count())
        ->toBe(1);
});

it('rejects excess, duplicate, and already-registered IMEI 1 codes on purchase order create', function () {
    actingAsSuperAdmin();

    [$supplier, $location] = intakeSupplierAndLocation();

    // Pre-existing IMEI in inventory
    $existingProduct = Product::factory()->create();
    ProductUnit::create([
        'product_id' => $existingProduct->id,
        'location_id' => $location->id,
        'status' => ProductUnitStatus::InStock,
        'imei_1' => '359999888877771',
    ]);

    // 1. More IMEIs than quantity
    $this->post(route('purchase-orders.store'), intakePayload($supplier, $location, [
        'items' => [
            [
                'brand_name' => 'Realme',
                'model' => 'C67',
                'quantity' => 1,
                'unit_price' => 15000,
                'imeis' => ['351111111111111', '352222222222222'],
            ],
        ],
    ]))->assertSessionHasErrors('items.0.imeis');

    // 2. Duplicate IMEI within the same order
    $this->post(route('purchase-orders.store'), intakePayload($supplier, $location, [
        'items' => [
            [
                'brand_name' => 'Realme',
                'model' => 'C67',
                'quantity' => 2,
                'unit_price' => 15000,
                'imeis' => ['351111111111111', '351111-111111-111'],
            ],
        ],
    ]))->assertSessionHasErrors('items.0.imeis.1');

    // 3. IMEI already registered in inventory
    $this->post(route('purchase-orders.store'), intakePayload($supplier, $location, [
        'items' => [
            [
                'brand_name' => 'Realme',
                'model' => 'C67',
                'quantity' => 1,
                'unit_price' => 15000,
                'imeis' => ['359999888877771'],
            ],
        ],
    ]))->assertSessionHasErrors('items.0.imeis.0');

    expect(PurchaseOrder::count())->toBe(0);
});

it('wires received purchase order products directly into Inventory Products, Stocks, and POS across branches', function () {
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $branch = Location::factory()->brandShop()->create(['name' => 'Cox Flagship Outlet']);
    $supplier = Supplier::factory()->create(['opening_balance' => 0, 'purchase_due' => 0, 'purchase_return_due' => 0]);

    $admin = actingAsSuperAdmin();

    // 1. Purchase Order received at Main Warehouse with IMEI 1 scanned
    $this->actingAs($admin)->post(route('purchase-orders.store'), intakePayload($supplier, $warehouse, [
        'items' => [
            [
                'brand_name' => 'Vivo',
                'model' => 'V40',
                'storage' => '12GB/256GB',
                'color' => 'Ganges Blue',
                'quantity' => 2,
                'unit_price' => 42000,
                'imeis' => ['357777000000101', '357777000000102'],
            ],
        ],
    ]))->assertRedirect(route('purchase-invoices.index'));

    // Visible immediately in Inventory >> Products (Main Warehouse default)
    $this->actingAs($admin)
        ->get(route('products.index'))
        ->assertOk()
        ->assertSee('Vivo V40');

    // Visible immediately in Inventory >> Stocks
    $this->actingAs($admin)
        ->get(route('stocks.index'))
        ->assertOk()
        ->assertSee('Vivo V40');

    // Immediately scannable on POS by IMEI 1
    $this->actingAs($admin)
        ->getJson(route('pos.lookup-imei', ['imei' => '357777000000101', 'location_id' => $warehouse->id]))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('product_unit.imei_1', '357777000000101');

    // 2. Receive the SAME product into a Brand Shop via another Purchase Order
    $this->actingAs($admin)->post(route('purchase-orders.store'), intakePayload($supplier, $branch, [
        'items' => [
            [
                'brand_name' => 'Vivo',
                'model' => 'V40',
                'storage' => '12GB/256GB',
                'color' => 'Ganges Blue',
                'quantity' => 1,
                'unit_price' => 42000,
                'imeis' => ['357777000000201'],
            ],
        ],
    ]))->assertRedirect(route('purchase-invoices.index'));

    // Visible in Inventory >> Products when Super Admin filters by Branch B
    $this->actingAs($admin)
        ->get(route('products.index', ['location_id' => $branch->id]))
        ->assertOk()
        ->assertSee('Vivo V40');

    // Visible in Inventory >> Products for Branch B's Outlet Manager
    $branchManager = User::factory()->create([
        'branch_id' => $branch->id,
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
    $branchManager->assignRole('Outlet Manager');

    $this->actingAs($branchManager)
        ->get(route('products.index'))
        ->assertOk()
        ->assertSee('Vivo V40');
});
