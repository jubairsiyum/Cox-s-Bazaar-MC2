<?php

use App\Enums\ProductUnitStatus;
use App\Models\Brand;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\ProductService;
use App\Services\ProductUnitService;
use App\Services\StockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * A valid create payload with one variant card per given IMEI row.
 *
 * @param  array<int, array<string, ?string>>  $imeis
 * @return array<string, mixed>
 */
function imeiFormPayload(array $imeis, array $overrides = []): array
{
    return array_merge([
        'name' => 'Redmi Note 14',
        'brand_id' => Brand::factory()->create()->id,
        'model' => 'RN14',
        'status' => 'active',
        'variants' => array_map(fn (array $imei): array => [
            'storage' => null,
            'color' => null,
            'imei_1' => $imei['imei_1'] ?? null,
            'imei_2' => $imei['imei_2'] ?? null,
        ], $imeis),
    ], $overrides);
}

/**
 * A catalog product with no stock yet, created through the service.
 *
 * @param  array<string, mixed>  $attributes
 */
function imeiProduct(array $attributes = []): Product
{
    return ProductService::create(array_merge([
        'name' => 'Test Phone',
        'brand_id' => Brand::factory()->create()->id,
        'model' => fake()->unique()->bothify('MD-####'),
        'created_by' => null,
    ], $attributes), 0, 'Pcs');
}

it('creates a product with three IMEI rows and stock of three', function () {
    actingAsSuperAdmin();

    $this->post(route('products.store'), imeiFormPayload([
        ['imei_1' => '356789012345678', 'imei_2' => ''],
        ['imei_1' => '356789012345679', 'imei_2' => '356789012345680'],
        ['imei_1' => '356789012345681', 'imei_2' => null],
    ]))->assertRedirect(route('products.index'));

    $product = Product::query()->where('model', 'RN14')->firstOrFail();

    expect((int) $product->stockRow->quantity)->toBe(3)
        ->and($product->productUnits()->count())->toBe(3)
        ->and($product->productUnits()->where('status', ProductUnitStatus::InStock->value)->count())->toBe(3)
        ->and(ProductUnit::query()->where('imei_2', '356789012345680')->exists())->toBeTrue();
});

it('accepts a unit that has only IMEI 2', function () {
    actingAsSuperAdmin();

    $this->post(route('products.store'), imeiFormPayload([
        ['imei_1' => '', 'imei_2' => '861234567890123'],
    ]))->assertRedirect(route('products.index'));

    $unit = ProductUnit::query()->where('imei_2', '861234567890123')->firstOrFail();

    expect($unit->imei_1)->toBeNull()
        ->and((int) $unit->product->stockRow->quantity)->toBe(1);
});

it('rejects a row that has neither IMEI and creates nothing', function () {
    actingAsSuperAdmin();

    $this->post(route('products.store'), imeiFormPayload([
        ['imei_1' => '356789012345678', 'imei_2' => ''],
        ['imei_1' => ' ', 'imei_2' => '-'],
    ]))->assertSessionHasErrors('variants.1.imei_1');

    expect(Product::query()->where('model', 'RN14')->exists())->toBeFalse()
        ->and(ProductUnit::query()->count())->toBe(0);
});

it('rejects an IMEI repeated within the same submission', function () {
    actingAsSuperAdmin();

    $this->post(route('products.store'), imeiFormPayload([
        ['imei_1' => '356789012345678', 'imei_2' => ''],
        ['imei_1' => '35 6789-012345678', 'imei_2' => ''],
    ]))->assertSessionHasErrors('variants.1.imei_1');

    expect(Product::query()->where('model', 'RN14')->exists())->toBeFalse();
});

it('rejects an IMEI that is already registered to another unit', function () {
    $admin = actingAsSuperAdmin();
    $existing = imeiProduct();

    ProductUnitService::registerImeis($existing, null, [
        ['imei_1' => '356789012345678', 'imei_2' => null],
    ], $admin->id);

    $this->post(route('products.store'), imeiFormPayload([
        ['imei_1' => '356789012345678', 'imei_2' => ''],
    ]))->assertSessionHasErrors('variants.0.imei_1');

    expect(Product::query()->where('model', 'RN14')->exists())->toBeFalse()
        ->and(ProductUnit::query()->count())->toBe(1);
});

it('fills pending units with their IMEI without changing stock', function () {
    $admin = actingAsSuperAdmin();
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $product = imeiProduct(['location_id' => $warehouse->id]);

    // Goods received on a purchase order: the stock is counted, the IMEIs are still to come.
    StockService::restock($product->stockRow, 2, $product, 'Received on purchase order', $warehouse->id);

    foreach (range(1, 2) as $_) {
        ProductUnit::query()->create([
            'product_id' => $product->id,
            'location_id' => $warehouse->id,
            'status' => ProductUnitStatus::PendingImei,
            'created_by' => $admin->id,
        ]);
    }

    $result = ProductUnitService::registerImeis($product, $warehouse->id, [
        ['imei_1' => '356789012345601', 'imei_2' => ''],
        ['imei_1' => '356789012345602', 'imei_2' => ''],
        ['imei_1' => '356789012345603', 'imei_2' => ''],
    ], $admin->id);

    expect($result)->toMatchArray(['added' => 1, 'filled' => 2, 'stock' => 3])
        ->and((int) $product->stockRow()->first()->quantity)->toBe(3)
        ->and($product->productUnits()->where('status', ProductUnitStatus::PendingImei->value)->count())->toBe(0)
        ->and($product->productUnits()->where('status', ProductUnitStatus::InStock->value)->count())->toBe(3);
});

it('adds IMEIs to an existing product at the Main Warehouse for a Super Admin', function () {
    actingAsSuperAdmin();
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $product = imeiProduct(['location_id' => $warehouse->id]);

    $this->post(route('products.imeis.store', $product), [
        'imeis' => [['imei_1' => '356789012345701', 'imei_2' => '']],
    ])->assertRedirect(route('products.edit', $product));

    $unit = ProductUnit::query()->where('imei_1', '356789012345701')->firstOrFail();

    expect($unit->location_id)->toBe($warehouse->id)
        ->and((int) $product->stockRow()->first()->quantity)->toBe(1);
});

it('prints a stock invoice of only the units added within the chosen date and time', function () {
    $admin = actingAsSuperAdmin();
    $brand = Brand::factory()->create(['name' => 'Walton']);
    $product = imeiProduct(['name' => 'Invoice Phone', 'brand_id' => $brand->id]);
    $otherProduct = imeiProduct(['name' => 'Other Phone']);

    $units = [
        ['product' => $product, 'imei' => '111222333444001', 'at' => '2026-11-30 08:00:00'],
        ['product' => $product, 'imei' => '111222333444002', 'at' => '2026-11-30 10:00:00'],
        ['product' => $product, 'imei' => '111222333444003', 'at' => '2026-11-30 10:30:30'],
        ['product' => $product, 'imei' => '111222333444004', 'at' => '2026-11-30 11:00:00'],
        ['product' => $otherProduct, 'imei' => '111222333444005', 'at' => '2026-11-30 10:15:00'],
    ];

    foreach ($units as $unit) {
        $created = ProductUnit::query()->create([
            'product_id' => $unit['product']->id,
            'status' => ProductUnitStatus::InStock,
            'imei_1' => $unit['imei'],
            'created_by' => $admin->id,
        ]);

        ProductUnit::query()->whereKey($created->id)->update([
            'created_at' => $unit['at'],
            'updated_at' => $unit['at'],
        ]);
    }

    $this->get(route('products.stock-invoice', ['from' => '2026-11-30T09:00', 'to' => '2026-11-30T10:30']))
        ->assertOk()
        ->assertSee('111222333444002')
        ->assertSee('111222333444003')
        ->assertSee('Walton')
        ->assertDontSee('111222333444001')
        ->assertDontSee('111222333444004');

    $this->get(route('products.stock-invoice', [
        'from' => '2026-11-30T09:00',
        'to' => '2026-11-30T12:00',
        'product_id' => $otherProduct->id,
    ]))
        ->assertOk()
        ->assertSee('111222333444005')
        ->assertDontSee('111222333444002');
});

it('lists the IMEI units but does not offer to add more on the edit page', function () {
    $admin = actingAsSuperAdmin();
    $product = imeiProduct(['name' => 'Edit Phone']);

    ProductUnitService::registerImeis($product, null, [
        ['imei_1' => '356789012345900', 'imei_2' => null],
    ], $admin->id);

    $this->get(route('products.edit', $product))
        ->assertOk()
        ->assertSee('356789012345900')
        ->assertDontSee('Add IMEIs to Stock')
        ->assertDontSee(route('products.imeis.store', $product), false);
});

it('offers the stock invoice print from the products list', function () {
    actingAsSuperAdmin();

    $this->get(route('products.index'))
        ->assertOk()
        ->assertSee('Print Stock Invoice')
        ->assertSee(route('products.stock-invoice'), false);
});

it('requires a valid stock invoice period with the end after the start', function () {
    actingAsSuperAdmin();

    $this->get(route('products.stock-invoice', ['from' => '2026-11-30T12:00', 'to' => '2026-11-30T09:00']))
        ->assertSessionHasErrors('to');

    $this->get(route('products.stock-invoice'))
        ->assertSessionHasErrors(['from', 'to']);
});

it('creates one product per storage and colour pair from the variant cards', function () {
    actingAsSuperAdmin();
    $brand = Brand::factory()->create();

    $this->post(route('products.store'), [
        'name' => 'Pixel 9',
        'brand_id' => $brand->id,
        'model' => 'PX9',
        'status' => 'active',
        'unit' => 'Pcs',
        'variants' => [
            ['storage' => '128GB', 'color' => 'Black', 'imei_1' => '356789012345001', 'imei_2' => ''],
            ['storage' => '256GB', 'color' => 'Black', 'imei_1' => '356789012345002', 'imei_2' => ''],
            ['storage' => '256GB', 'color' => 'Black', 'imei_1' => '356789012345003', 'imei_2' => '356789012345004'],
        ],
    ])->assertRedirect(route('products.index'))
        ->assertSessionHas('success', '3 units added to stock across 2 products.');

    $products = Product::query()->where('model', 'PX9')->orderBy('storage')->get();

    expect($products)->toHaveCount(2)
        ->and($products->pluck('storage')->all())->toBe(['128GB', '256GB'])
        ->and((int) $products[0]->stockRow->quantity)->toBe(1)
        ->and((int) $products[1]->stockRow->quantity)->toBe(2)
        ->and(ProductUnit::query()->whereIn('product_id', $products->pluck('id'))->count())->toBe(3)
        ->and($products[0]->name)->toBe('Pixel 9')
        ->and($products[1]->productUnits()->where('imei_2', '356789012345004')->exists())->toBeTrue();
});

it('creates one product with stock of two for cards that share storage and colour', function () {
    actingAsSuperAdmin();
    $brand = Brand::factory()->create();

    $this->post(route('products.store'), [
        'brand_id' => $brand->id,
        'model' => 'PX9',
        'status' => 'active',
        'variants' => [
            ['storage' => '128GB', 'color' => 'Black', 'imei_1' => '356789012345011', 'imei_2' => ''],
            ['storage' => ' 128GB ', 'color' => 'black', 'imei_1' => '356789012345012', 'imei_2' => ''],
        ],
    ])->assertRedirect(route('products.index'));

    $product = Product::query()->where('model', 'PX9')->sole();

    expect((int) $product->stockRow->quantity)->toBe(2)
        ->and($product->productUnits()->count())->toBe(2);
});

it('reuses an existing product with the same identity instead of creating a duplicate', function () {
    $admin = actingAsSuperAdmin();
    $brand = Brand::factory()->create();
    $existing = imeiProduct(['brand_id' => $brand->id, 'model' => 'PX9', 'storage' => '128GB', 'color' => 'Black']);

    ProductUnitService::registerImeis($existing, null, [
        ['imei_1' => '356789012345021', 'imei_2' => null],
    ], $admin->id);

    $this->post(route('products.store'), [
        'brand_id' => $brand->id,
        'model' => ' px9 ',
        'status' => 'active',
        'variants' => [
            ['storage' => '128gb', 'color' => 'BLACK', 'imei_1' => '356789012345022', 'imei_2' => ''],
        ],
    ])->assertRedirect(route('products.index'));

    expect(Product::query()->where('brand_id', $brand->id)->count())->toBe(1)
        ->and((int) $existing->fresh()->stockRow->quantity)->toBe(2)
        ->and($existing->productUnits()->count())->toBe(2);
});

it('rejects a variant card with no IMEI and keeps the other cards out of stock', function () {
    actingAsSuperAdmin();

    $this->post(route('products.store'), imeiFormPayload([
        ['imei_1' => '356789012345031', 'imei_2' => ''],
        ['imei_1' => '', 'imei_2' => ''],
    ]))->assertSessionHasErrors(['variants.1.imei_1' => 'Enter IMEI 1 or IMEI 2 for this unit.']);

    expect(Product::query()->where('model', 'RN14')->exists())->toBeFalse()
        ->and(ProductUnit::query()->count())->toBe(0);
});

it('rejects an IMEI repeated across variant cards with different storage', function () {
    actingAsSuperAdmin();

    $this->post(route('products.store'), [
        'brand_id' => Brand::factory()->create()->id,
        'model' => 'PX9',
        'status' => 'active',
        'variants' => [
            ['storage' => '128GB', 'color' => 'Black', 'imei_1' => '356789012345041', 'imei_2' => ''],
            ['storage' => '256GB', 'color' => 'Black', 'imei_1' => '', 'imei_2' => '356789012345041'],
        ],
    ])->assertSessionHasErrors('variants.1.imei_2');

    expect(Product::query()->where('model', 'PX9')->exists())->toBeFalse();
});

it('rejects an IMEI that is not 8 to 20 digits on the card it belongs to', function () {
    actingAsSuperAdmin();

    $this->post(route('products.store'), imeiFormPayload([
        ['imei_1' => '356789012345051', 'imei_2' => ''],
        ['imei_1' => 'ABC123', 'imei_2' => ''],
    ]))->assertSessionHasErrors(['variants.1.imei_1' => 'An IMEI must be 8 to 20 digits.']);

    expect(ProductUnit::query()->count())->toBe(0);
});
