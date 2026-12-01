<?php

declare(strict_types=1);

use App\Enums\ProductUnitStatus;
use App\Models\Brand;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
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
        'purchase_status' => 'received',
        'tax_rate' => 0,
        'paid_amount' => 0,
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

it('takes an order for a product that is not in the catalog yet', function () {
    actingAsSuperAdmin();

    [$supplier, $location] = intakeSupplierAndLocation();

    $this->post(route('purchase-orders.store'), intakePayload($supplier, $location, ['purchase_status' => 'ordered']))
        ->assertRedirect(route('purchase-invoices.index'));

    $order = PurchaseOrder::query()->firstOrFail();
    $item = $order->items->sole();

    expect($item->brand_name)->toBe('Realme')
        ->and($item->model)->toBe('C55')
        ->and($item->storage)->toBe('128GB')
        ->and($item->color)->toBe('Black')
        ->and($item->product_id)->toBeNull()
        ->and($item->displayName())->toBe('Realme C55 (128GB / Black)')
        ->and(Product::query()->count())->toBe(0);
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

it('removes the pending units and the stock when the receipt is reversed', function () {
    actingAsSuperAdmin();

    [$supplier, $location] = intakeSupplierAndLocation();

    $this->post(route('purchase-orders.store'), intakePayload($supplier, $location))->assertRedirect();

    $order = PurchaseOrder::query()->firstOrFail();
    $product = Product::query()->sole();

    $this->patch(route('purchase-invoices.update', $order), [
        'order_date' => $order->order_date->format('Y-m-d\TH:i'),
        'supplier_id' => $order->supplier_id,
        'location_id' => $order->location_id,
        'purchase_status' => 'ordered',
        'paid_amount' => 0,
    ])->assertRedirect(route('purchase-invoices.index'))
        ->assertSessionHasNoErrors();

    expect($order->fresh()->purchase_status->value)->toBe('ordered')
        ->and($product->stockRow->fresh()->quantity)->toBe(0)
        ->and(ProductUnit::query()->where('product_id', $product->id)->count())->toBe(0);
});

it('refuses to reverse a receipt when one of its units already has an IMEI', function () {
    actingAsSuperAdmin();

    [$supplier, $location] = intakeSupplierAndLocation();

    $this->post(route('purchase-orders.store'), intakePayload($supplier, $location))->assertRedirect();

    $order = PurchaseOrder::query()->firstOrFail();
    $product = Product::query()->sole();

    ProductUnit::query()
        ->where('product_id', $product->id)
        ->firstOrFail()
        ->update(['status' => ProductUnitStatus::InStock, 'imei_1' => '356938035643809']);

    $this->patch(route('purchase-invoices.update', $order), [
        'order_date' => $order->order_date->format('Y-m-d\TH:i'),
        'supplier_id' => $order->supplier_id,
        'location_id' => $order->location_id,
        'purchase_status' => 'ordered',
        'paid_amount' => 0,
    ])->assertSessionHas('error', 'Some units of purchase order '.$order->reference_no.' already have IMEIs entered and are in stock, so the receipt cannot be reversed.');

    expect($order->fresh()->purchase_status->value)->toBe('received')
        ->and($product->stockRow->fresh()->quantity)->toBe(4)
        ->and(ProductUnit::query()->where('product_id', $product->id)->count())->toBe(4);
});
