<?php

declare(strict_types=1);

use App\Enums\ProductUnitStatus;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\SalesInvoice;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

function posScannerUser(?Location $branch = null, bool $superAdmin = false): User
{
    $user = User::factory()->create([
        'branch_id' => $branch?->id,
        'email_verified_at' => now(),
    ]);

    if ($superAdmin) {
        $user->assignRole('Super Admin');
    } else {
        $user->givePermissionTo(['pos.access', 'sales-invoices.manage']);
    }

    return $user;
}

function seedBranchImeiDevice(Location $branch, string $imei1, ?string $imei2 = null, ProductUnitStatus $status = ProductUnitStatus::InStock): array
{
    $product = Product::factory()->create([
        'name' => 'iPhone 16 Pro',
        'sale_price' => 145000,
        'status' => 'active',
    ]);

    $unit = Unit::factory()->create([
        'product_id' => $product->id,
        'quantity' => 5,
    ]);

    StockMovement::create([
        'unit_id' => $unit->id,
        'location_id' => $branch->id,
        'type' => 'opening',
        'quantity' => 5,
        'quantity_after' => 5,
        'note' => 'Initial branch stock',
    ]);

    $productUnit = ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => $branch->id,
        'status' => $status,
        'imei_1' => $imei1,
        'imei_2' => $imei2,
    ]);

    return [$product, $unit, $productUnit];
}

it('renders the IMEI scanner bar on the POS terminal', function () {
    $branch = Location::factory()->create(['name' => 'Coxs Bazar Outlet']);
    $user = posScannerUser($branch);

    $this->actingAs($user)
        ->get(route('pos.index'))
        ->assertOk()
        ->assertSee('id="pos_imei_scanner"', false)
        ->assertSee('IMEI Scanner')
        ->assertSee('lookup-imei', false);
});

it('looks up an in-stock device by IMEI 1 or IMEI 2 at the active branch', function () {
    $branch = Location::factory()->create(['name' => 'Branch Alpha']);
    $user = posScannerUser($branch);
    [, $unit, $productUnit] = seedBranchImeiDevice($branch, '351234567890123', '351234567890456');

    $this->actingAs($user)
        ->getJson(route('pos.lookup-imei', [
            'imei' => '351234-567890-123',
            'location_id' => $branch->id,
        ]))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('unit.id', $unit->id)
        ->assertJsonPath('product_unit.id', $productUnit->id)
        ->assertJsonPath('product_unit.imei_1', '351234567890123');

    $this->actingAs($user)
        ->getJson(route('pos.lookup-imei', [
            'imei' => '351234567890456',
            'location_id' => $branch->id,
        ]))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('product_unit.id', $productUnit->id);
});

it('rejects sold, in-transit, unknown, and cross-branch IMEI lookups', function () {
    $branchA = Location::factory()->create(['name' => 'Branch A']);
    $branchB = Location::factory()->create(['name' => 'Branch B']);
    $userA = posScannerUser($branchA);

    seedBranchImeiDevice($branchA, '351111111111111', null, ProductUnitStatus::Sold);
    seedBranchImeiDevice($branchA, '352222222222222', null, ProductUnitStatus::InTransit);
    seedBranchImeiDevice($branchB, '353333333333333', null, ProductUnitStatus::InStock);

    // Unknown IMEI -> 404
    $this->actingAs($userA)
        ->getJson(route('pos.lookup-imei', ['imei' => '359999999999999', 'location_id' => $branchA->id]))
        ->assertNotFound();

    // Already sold -> 422
    $this->actingAs($userA)
        ->getJson(route('pos.lookup-imei', ['imei' => '351111111111111', 'location_id' => $branchA->id]))
        ->assertUnprocessable()
        ->assertJsonPath('success', false);

    // In transit -> 422
    $this->actingAs($userA)
        ->getJson(route('pos.lookup-imei', ['imei' => '352222222222222', 'location_id' => $branchA->id]))
        ->assertUnprocessable()
        ->assertJsonPath('success', false);

    // Device stocked at Branch B when Branch A user scans -> 422
    $this->actingAs($userA)
        ->getJson(route('pos.lookup-imei', ['imei' => '353333333333333', 'location_id' => $branchA->id]))
        ->assertUnprocessable()
        ->assertJsonPath('success', false);

    // Restricted user attempting to pass Branch B's location_id -> 403
    $this->actingAs($userA)
        ->getJson(route('pos.lookup-imei', ['imei' => '353333333333333', 'location_id' => $branchB->id]))
        ->assertForbidden();
});

it('marks scanned IMEI units as Sold on POS checkout and prevents selling the same IMEI twice', function () {
    $branch = Location::factory()->create(['name' => 'Branch A']);
    $user = posScannerUser($branch);
    [, $unit, $productUnit] = seedBranchImeiDevice($branch, '354444444444444');

    $this->actingAs($user)
        ->post(route('pos.store'), [
            'location_id' => $branch->id,
            'paid_amount' => 145000,
            'items' => [
                [
                    'unit_id' => $unit->id,
                    'quantity' => 1,
                    'unit_price' => 145000,
                    'discount' => 0,
                    'product_unit_ids' => [$productUnit->id],
                ],
            ],
        ])
        ->assertRedirect(route('pos.index'))
        ->assertSessionHas('pos_invoice_id');

    $productUnit->refresh();
    $invoice = SalesInvoice::query()->latest('id')->first();

    expect($productUnit->status)->toBe(ProductUnitStatus::Sold)
        ->and($invoice)->not->toBeNull()
        ->and($invoice->note)->toContain('354444444444444');

    // Attempting to sell the same IMEI again fails validation.
    $this->actingAs($user)
        ->post(route('pos.store'), [
            'location_id' => $branch->id,
            'paid_amount' => 145000,
            'items' => [
                [
                    'unit_id' => $unit->id,
                    'quantity' => 1,
                    'unit_price' => 145000,
                    'discount' => 0,
                    'product_unit_ids' => [$productUnit->id],
                ],
            ],
        ])
        ->assertSessionHasErrors('items.0.product_unit_ids');
});
