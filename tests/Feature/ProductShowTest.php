<?php

use App\Enums\ProductUnitStatus;
use App\Models\Brand;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * A verified user assigned to the given branch, with the Sales Staff role.
 */
function showBranchUser(Location $location): User
{
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'branch_id' => $location->id,
    ]);
    $user->assignRole('Sales Staff');

    return $user;
}

it('shows a product with its details and every IMEI unit to a Super Admin', function () {
    actingAsSuperAdmin();

    $brand = Brand::factory()->create(['name' => 'Samsung']);
    $location = Location::factory()->create(['name' => 'Show Test Branch']);
    $product = Product::factory()->create([
        'name' => 'Galaxy Show Test',
        'brand_id' => $brand->id,
        'location_id' => $location->id,
        'storage' => '256GB',
        'color' => 'Titanium Gray',
    ]);
    Unit::factory()->for($product)->create(['quantity' => 2, 'unit' => 'Pcs']);

    ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => $location->id,
        'status' => ProductUnitStatus::InStock,
        'imei_1' => '356789012345678',
        'imei_2' => '356789012345679',
    ]);
    ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => null,
        'status' => ProductUnitStatus::PendingImei,
        'imei_1' => '356789012345680',
        'imei_2' => null,
    ]);

    $this->get(route('products.show', $product))
        ->assertOk()
        ->assertSee('Galaxy Show Test')
        ->assertSee('Samsung')
        ->assertSee('Show Test Branch')
        ->assertSee('356789012345678')
        ->assertSee('356789012345679')
        ->assertSee('356789012345680')
        ->assertSee('Pending IMEI');
});

it('links product names on the products list to the product view', function () {
    actingAsSuperAdmin();

    $product = Product::factory()->create(['name' => 'Linked Phone']);

    $this->get(route('products.index'))
        ->assertOk()
        ->assertSee(route('products.show', $product));
});

it('shows a branch user the stock held at their own branch', function () {
    $mine = Location::factory()->create(['name' => 'Show Branch A']);

    $product = Product::factory()->create(['name' => 'Branch Scoped Phone', 'storage' => null, 'color' => null]);
    $unit = Unit::factory()->for($product)->create(['quantity' => 0, 'unit' => 'Pcs']);
    StockService::restock($unit, 4, null, null, $mine->id);

    $this->actingAs(showBranchUser($mine))
        ->get(route('products.show', $product))
        ->assertOk()
        ->assertSee('Branch Scoped Phone')
        ->assertSee('Stock at Your Branch');
});

it('forbids a branch user from viewing a product not in stock at their branch', function () {
    $mine = Location::factory()->create(['name' => 'Show Branch A']);
    $other = Location::factory()->create(['name' => 'Show Branch B']);

    $product = Product::factory()->create(['name' => 'Away Scoped Phone', 'storage' => null, 'color' => null]);
    $unit = Unit::factory()->for($product)->create(['quantity' => 0, 'unit' => 'Pcs']);
    StockService::restock($unit, 4, null, null, $other->id);

    $this->actingAs(showBranchUser($mine))
        ->get(route('products.show', $product))
        ->assertForbidden();
});

it('forbids users without product permission from viewing a product', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $product = Product::factory()->create();

    $this->actingAs($user)
        ->get(route('products.show', $product))
        ->assertForbidden();
});
