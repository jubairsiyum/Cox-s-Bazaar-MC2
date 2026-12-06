<?php

declare(strict_types=1);

use App\Enums\ProductUnitStatus;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockTransfer;
use App\Models\Unit;
use App\Services\StockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * One IMEI-identified unit of a product, at a location (null = central pool).
 */
function imeiTestUnit(Unit $stockRow, ?int $locationId, string $imei1, ?string $imei2 = null, ProductUnitStatus $status = ProductUnitStatus::InStock): ProductUnit
{
    return ProductUnit::create([
        'product_id' => $stockRow->product_id,
        'location_id' => $locationId,
        'status' => $status,
        'imei_1' => $imei1,
        'imei_2' => $imei2,
    ]);
}

/**
 * A transfer payload between two locations with the given line items.
 *
 * @param  array<int, array<string, mixed>>  $lines
 * @return array<string, mixed>
 */
function imeiTestPayload(Location $from, Location $to, array $lines, string $status = 'draft'): array
{
    return [
        'transfer_date' => now()->format('Y-m-d\TH:i'),
        'reference_no' => null,
        'status' => $status,
        'from_location_id' => $from->id,
        'to_location_id' => $to->id,
        'shipping_charges' => 0,
        'additional_notes' => null,
        'items' => $lines,
    ];
}

it('moves exactly the selected IMEI units through dispatch and receipt', function () {
    actingAsSuperAdmin();

    $from = Location::factory()->create();
    $to = Location::factory()->create();
    $stockRow = stockRowFor('iPhone 13', ['quantity' => 0]);
    StockService::restock($stockRow, 3, null, 'Opening stock', $from->id);

    $first = imeiTestUnit($stockRow, $from->id, '356789012345671');
    $second = imeiTestUnit($stockRow, $from->id, '356789012345672', '356789012345682');
    $kept = imeiTestUnit($stockRow, $from->id, '356789012345673');

    $this->post(route('stock-transfers.store'), imeiTestPayload($from, $to, [
        ['product_unit_ids' => [$first->id, $second->id], 'unit_price' => 100],
    ]))->assertRedirect(route('stock-transfers.index'));

    $transfer = StockTransfer::firstOrFail();
    $line = $transfer->items()->firstOrFail();

    expect($line->quantity)->toBe(2)
        ->and($line->productUnits->pluck('id')->sort()->values()->all())->toBe([$first->id, $second->id]);

    $this->patch(route('stock-transfers.dispatch', $transfer))->assertRedirect(route('stock-transfers.index'));

    expect($first->fresh()->status)->toBe(ProductUnitStatus::InTransit)
        ->and($first->fresh()->location_id)->toBeNull()
        ->and($second->fresh()->status)->toBe(ProductUnitStatus::InTransit)
        ->and($second->fresh()->location_id)->toBeNull()
        ->and($kept->fresh()->status)->toBe(ProductUnitStatus::InStock)
        ->and($kept->fresh()->location_id)->toBe($from->id)
        ->and(StockService::availableAt($stockRow, $from->id))->toBe(1)
        ->and(StockService::availableAt($stockRow, $to->id))->toBe(0);

    $this->patch(route('stock-transfers.approve', $transfer))->assertRedirect(route('stock-transfers.index'));

    expect($transfer->fresh()->status->value)->toBe('received')
        ->and($first->fresh()->status)->toBe(ProductUnitStatus::InStock)
        ->and($first->fresh()->location_id)->toBe($to->id)
        ->and($second->fresh()->status)->toBe(ProductUnitStatus::InStock)
        ->and($second->fresh()->location_id)->toBe($to->id)
        ->and($kept->fresh()->location_id)->toBe($from->id)
        ->and(StockService::availableAt($stockRow, $from->id))->toBe(1)
        ->and(StockService::availableAt($stockRow, $to->id))->toBe(2)
        ->and($stockRow->fresh()->quantity)->toBe(3);
});

it('returns the IMEI units to the source when a dispatch is cancelled', function () {
    actingAsSuperAdmin();

    $from = Location::factory()->create();
    $to = Location::factory()->create();
    $stockRow = stockRowFor('iPhone 13', ['quantity' => 0]);
    StockService::restock($stockRow, 2, null, 'Opening stock', $from->id);
    $unit = imeiTestUnit($stockRow, $from->id, '356789012345690');

    $this->post(route('stock-transfers.store'), imeiTestPayload($from, $to, [
        ['product_unit_ids' => [$unit->id], 'unit_price' => 100],
    ], 'in-transit'))->assertRedirect(route('stock-transfers.index'));

    $transfer = StockTransfer::firstOrFail();

    expect($unit->fresh()->status)->toBe(ProductUnitStatus::InTransit)
        ->and(StockService::availableAt($stockRow, $from->id))->toBe(1);

    $this->patch(route('stock-transfers.cancel', $transfer))->assertRedirect(route('stock-transfers.index'));

    expect($unit->fresh()->status)->toBe(ProductUnitStatus::InStock)
        ->and($unit->fresh()->location_id)->toBe($from->id)
        ->and(StockService::availableAt($stockRow, $from->id))->toBe(2)
        ->and(StockService::availableAt($stockRow, $to->id))->toBe(0);
});

it('refuses an IMEI unit that is already in another open transfer', function () {
    actingAsSuperAdmin();

    $from = Location::factory()->create();
    $to = Location::factory()->create();
    $stockRow = stockRowFor('iPhone 13', ['quantity' => 0]);
    StockService::restock($stockRow, 2, null, 'Opening stock', $from->id);
    $unit = imeiTestUnit($stockRow, $from->id, '356789012345701');

    $this->post(route('stock-transfers.store'), imeiTestPayload($from, $to, [
        ['product_unit_ids' => [$unit->id], 'unit_price' => 100],
    ]))->assertRedirect(route('stock-transfers.index'));

    $this->post(route('stock-transfers.store'), imeiTestPayload($from, $to, [
        ['product_unit_ids' => [$unit->id], 'unit_price' => 100],
    ]))->assertSessionHasErrors(['items.0.product_unit_ids']);

    expect(StockTransfer::count())->toBe(1)
        ->and($unit->fresh()->status)->toBe(ProductUnitStatus::InStock);
});

it('refuses an IMEI unit that sits at another branch', function () {
    actingAsSuperAdmin();

    $from = Location::factory()->create();
    $other = Location::factory()->create();
    $to = Location::factory()->create();
    $stockRow = stockRowFor('iPhone 13', ['quantity' => 0]);
    StockService::restock($stockRow, 1, null, 'Opening stock', $other->id);
    $unit = imeiTestUnit($stockRow, $other->id, '356789012345711');

    $this->post(route('stock-transfers.store'), imeiTestPayload($from, $to, [
        ['product_unit_ids' => [$unit->id], 'unit_price' => 100],
    ]))->assertSessionHasErrors(['items.0.product_unit_ids']);

    expect(StockTransfer::count())->toBe(0)
        ->and($unit->fresh()->location_id)->toBe($other->id);
});

it('lists the in-stock IMEI units of the source branch only, grouped by product', function () {
    actingAsSuperAdmin();

    $from = Location::factory()->create();
    $other = Location::factory()->create();
    $iphone13 = Unit::factory()->for(Product::factory()->create(['name' => 'iPhone 13', 'model' => 'A2633', 'storage' => null, 'color' => null]))->create(['quantity' => 0]);
    $iphone14 = Unit::factory()->for(Product::factory()->create(['name' => 'iPhone 14', 'model' => 'A2882', 'storage' => null, 'color' => null]))->create(['quantity' => 0]);

    $first = imeiTestUnit($iphone13, $from->id, '111111111111111');
    $second = imeiTestUnit($iphone13, $from->id, '222222222222222', '222222222222223');
    imeiTestUnit($iphone13, $from->id, '333333333333333', null, ProductUnitStatus::Sold);
    imeiTestUnit($iphone13, $other->id, '444444444444444');
    imeiTestUnit($iphone14, $from->id, '555555555555555');

    $response = $this->getJson(route('stock-transfers.product-units.search', [
        'q' => 'iPhone 13',
        'from_location_id' => $from->id,
    ]))->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'groups')
        ->assertJsonPath('groups.0.product_name', 'iPhone 13')
        ->assertJsonPath('groups.0.available_count', 2)
        ->assertJsonCount(2, 'groups.0.units');

    expect(collect($response->json('groups.0.units'))->pluck('id')->sort()->values()->all())
        ->toBe([$first->id, $second->id]);

    $this->getJson(route('stock-transfers.product-units.search', [
        'q' => '222 222 222 222 223',
        'from_location_id' => $from->id,
    ]))->assertOk()
        ->assertJsonCount(1, 'groups')
        ->assertJsonCount(1, 'groups.0.units')
        ->assertJsonPath('groups.0.units.0.id', $second->id)
        ->assertJsonPath('groups.0.units.0.imei_2', '222222222222223');
});

it('lists available quantity products and searches by product details', function () {
    actingAsSuperAdmin();

    $from = Location::factory()->create();
    $product = Product::factory()->create([
        'name' => 'Galaxy A55',
        'model' => 'SM-A556E',
        'barcode' => '8801234567890',
    ]);
    $stockRow = Unit::factory()->for($product)->create([
        'quantity' => 7,
        'unit' => 'Pcs',
    ]);
    stockAtLocation($stockRow, 7, $from->id);

    $this->getJson(route('stock-transfers.product-units.search', [
        'q' => 'A556E',
        'from_location_id' => $from->id,
    ]))->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'groups')
        ->assertJsonPath('groups.0.product_id', $product->id)
        ->assertJsonPath('groups.0.product_name', 'Galaxy A55')
        ->assertJsonPath('groups.0.stock_quantity', 7)
        ->assertJsonPath('groups.0.available_count', 7)
        ->assertJsonPath('groups.0.has_imei', false)
        ->assertJsonPath('groups.0.unit', 'Pcs');

    $otherProduct = Product::factory()->create(['name' => 'USB-C Cable', 'model' => 'CABLE-01']);
    $otherRow = Unit::factory()->for($otherProduct)->create(['quantity' => 5, 'unit' => 'Pcs']);
    stockAtLocation($otherRow, 5, $from->id);

    $this->getJson(route('stock-transfers.product-units.search', [
        'q' => '999999999999999',
        'from_location_id' => $from->id,
    ]))->assertOk()
        ->assertJsonCount(0, 'groups');

    $this->getJson(route('stock-transfers.product-units.search', [
        'q' => 'CABLE-01',
        'from_location_id' => $from->id,
    ]))->assertOk()
        ->assertJsonCount(1, 'groups')
        ->assertJsonPath('groups.0.product_id', $otherProduct->id);
});

it('finds one exact unit by IMEI at the source branch', function () {
    actingAsSuperAdmin();

    $from = Location::factory()->create();
    $other = Location::factory()->create();
    $stockRow = stockRowFor('iPhone 13', ['quantity' => 0]);
    $unit = imeiTestUnit($stockRow, $from->id, '356789012345721', '356789012345722');
    $elsewhere = imeiTestUnit($stockRow, $other->id, '356789012345731');

    $this->getJson(route('stock-transfers.product-units.lookup', [
        'imei' => '356 789 012 345 722',
        'from_location_id' => $from->id,
    ]))->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('unit.id', $unit->id)
        ->assertJsonPath('unit.product_name', 'iPhone 13')
        ->assertJsonPath('unit.imei_1', '356789012345721')
        ->assertJsonPath('unit.imei_2', '356789012345722')
        ->assertJsonPath('unit.location_name', $from->name);

    $this->getJson(route('stock-transfers.product-units.lookup', [
        'imei' => '356789012345731',
        'from_location_id' => $from->id,
    ]))->assertUnprocessable()
        ->assertJsonPath('success', false);

    $this->getJson(route('stock-transfers.product-units.lookup', [
        'imei' => '000000000000000',
        'from_location_id' => $from->id,
    ]))->assertNotFound();

    expect($elsewhere->fresh()->location_id)->toBe($other->id);
});

it('lets a draft keep its own IMEI units when it is edited and shows them on the transfer', function () {
    actingAsSuperAdmin();

    $from = Location::factory()->create();
    $to = Location::factory()->create();
    $stockRow = stockRowFor('iPhone 13', ['quantity' => 0]);
    StockService::restock($stockRow, 2, null, 'Opening stock', $from->id);
    $first = imeiTestUnit($stockRow, $from->id, '356789012345801');
    $second = imeiTestUnit($stockRow, $from->id, '356789012345802');

    $this->post(route('stock-transfers.store'), imeiTestPayload($from, $to, [
        ['product_unit_ids' => [$first->id], 'unit_price' => 100],
    ]))->assertRedirect(route('stock-transfers.index'));

    $transfer = StockTransfer::firstOrFail();

    $this->patch(route('stock-transfers.update', $transfer), imeiTestPayload($from, $to, [
        ['product_unit_ids' => [$first->id, $second->id], 'unit_price' => 100],
    ]))->assertRedirect(route('stock-transfers.index'));

    expect($transfer->items()->firstOrFail()->productUnits->pluck('id')->sort()->values()->all())
        ->toBe([$first->id, $second->id]);

    $this->get(route('stock-transfers.show', $transfer))
        ->assertOk()
        ->assertSee('IMEI 1: 356789012345801', false)
        ->assertSee('IMEI 1: 356789012345802', false);

    $this->get(route('stock-transfers.edit', $transfer))
        ->assertOk()
        ->assertSee('356789012345801', false);
});
