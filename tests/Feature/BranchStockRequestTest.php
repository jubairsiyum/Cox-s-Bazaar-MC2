<?php

declare(strict_types=1);

use App\Enums\StockTransferStatus;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockTransfer;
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
 * A verified Outlet Manager assigned to the given location.
 */
function requestManager(Location $location): User
{
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'branch_id' => $location->id,
    ]);
    $user->assignRole('Outlet Manager');

    return $user;
}

/**
 * Put stock of a unit on the ledger at one location.
 */
function restockAtLocation(Unit $unit, Location $location, int $quantity): void
{
    StockService::restock($unit, $quantity, null, 'Opening stock', $location->id);
}

/**
 * A request from the branch to the source, submitted through the product flow.
 *
 * @return array<string, mixed>
 */
function requestPayload(Location $source, Unit $unit, int $quantity = 20): array
{
    return [
        'from_location_id' => $source->id,
        'additional_notes' => 'Needed for weekend sale',
        'items' => [['unit_id' => $unit->id, 'quantity' => $quantity]],
    ];
}

/**
 * Titles of a user's in-app notifications.
 *
 * @return array<int, string>
 */
function notificationTitles(User $user): array
{
    return $user->fresh()->notifications->pluck('data.title')->all();
}

it('offers Request Stock on the products list to a branch manager', function () {
    $branch = Location::factory()->create();
    $product = Product::factory()->create(['name' => 'Galaxy Request Test']);
    $unit = Unit::factory()->for($product)->create(['quantity' => 0]);
    restockAtLocation($unit, $branch, 5);

    $this->actingAs(requestManager($branch))
        ->get(route('products.index'))
        ->assertOk()
        ->assertSee('Request Stock')
        ->assertSee(route('stock-transfers.requests.create', ['product' => $product->id]), false);
});

it('lets a branch manager request stock from the warehouse without a quantity cap', function () {
    $branch = Location::factory()->create();
    $warehouse = Location::factory()->warehouse()->create();
    $unit = Unit::factory()->create(['quantity' => 0]);
    $manager = requestManager($branch);

    $this->actingAs($manager)
        ->post(route('stock-transfers.requests.store'), requestPayload($warehouse, $unit, 500))
        ->assertRedirect();

    $transfer = StockTransfer::query()->sole();

    expect($transfer->is_request)->toBeTrue()
        ->and($transfer->status)->toBe(StockTransferStatus::Requested)
        ->and($transfer->from_location_id)->toBe($warehouse->id)
        ->and($transfer->to_location_id)->toBe($branch->id)
        ->and($transfer->created_by)->toBe($manager->id)
        ->and($transfer->additional_notes)->toBe('Needed for weekend sale')
        ->and((int) $transfer->items()->sum('quantity'))->toBe(500);
});

it('does not move stock until the source approves the request', function () {
    $branch = Location::factory()->create();
    $warehouse = Location::factory()->warehouse()->create();
    $unit = Unit::factory()->create(['quantity' => 0]);
    restockAtLocation($unit, $warehouse, 50);

    $this->actingAs(requestManager($branch))
        ->post(route('stock-transfers.requests.store'), requestPayload($warehouse, $unit, 20))
        ->assertRedirect();

    expect(StockService::quantityAt($unit, $warehouse->id))->toBe(50)
        ->and(StockService::quantityAt($unit, $branch->id))->toBe(0)
        ->and($unit->fresh()->quantity)->toBe(50);
});

it('alerts the warehouse managers and acknowledges the requester when a request is sent', function () {
    $branch = Location::factory()->create();
    $warehouse = Location::factory()->warehouse()->create();
    $unit = Unit::factory()->create(['quantity' => 0]);
    restockAtLocation($unit, $warehouse, 50);

    $warehouseManager = requestManager($warehouse);
    $requester = requestManager($branch);

    $this->actingAs($requester)
        ->post(route('stock-transfers.requests.store'), requestPayload($warehouse, $unit, 20))
        ->assertRedirect();

    $approvalAlert = $warehouseManager->fresh()->notifications->firstWhere('data.type', 'warning');

    expect($approvalAlert)->not->toBeNull()
        ->and($approvalAlert->data['title'])->toContain('awaits your approval')
        ->and($approvalAlert->data['location_id'])->toBe($warehouse->id)
        ->and(collect(notificationTitles($requester))->contains(fn (string $title): bool => str_contains($title, 'submitted')))->toBeTrue();
});

it('accepts form string ids and still notifies the source managers', function () {
    $branch = Location::factory()->create();
    $warehouse = Location::factory()->warehouse()->create();
    $unit = Unit::factory()->create(['quantity' => 0]);
    restockAtLocation($unit, $warehouse, 50);

    $warehouseManager = requestManager($warehouse);
    $requester = requestManager($branch);

    // The browser submits url-encoded strings, not typed integers.
    $payload = requestPayload($warehouse, $unit, 20);
    $payload['from_location_id'] = (string) $payload['from_location_id'];
    $payload['items'][0]['unit_id'] = (string) $payload['items'][0]['unit_id'];
    $payload['items'][0]['quantity'] = (string) $payload['items'][0]['quantity'];

    $this->actingAs($requester)
        ->post(route('stock-transfers.requests.store'), $payload)
        ->assertRedirect();

    $transfer = StockTransfer::query()->sole();

    expect($transfer->from_location_id)->toBe($warehouse->id)
        ->and($transfer->to_location_id)->toBe($branch->id);

    $approvalAlert = $warehouseManager->fresh()->notifications->firstWhere('data.type', 'warning');

    expect($approvalAlert)->not->toBeNull()
        ->and($approvalAlert->data['location_id'])->toBe($warehouse->id);
});

it('also alerts the Super Admin of a new request', function () {
    $branch = Location::factory()->create();
    $warehouse = Location::factory()->warehouse()->create();
    $unit = Unit::factory()->create(['quantity' => 0]);
    restockAtLocation($unit, $warehouse, 50);

    $superAdmin = User::factory()->create(['email_verified_at' => now()]);
    $superAdmin->assignRole('Super Admin');

    $this->actingAs(requestManager($branch))
        ->post(route('stock-transfers.requests.store'), requestPayload($warehouse, $unit, 20))
        ->assertRedirect();

    expect(collect(notificationTitles($superAdmin))->contains(fn (string $title): bool => str_contains($title, 'awaits your approval')))->toBeTrue();
});

it('moves stock to In Transit on source dispatch and adds stock to branch only after manager receives it', function () {
    $branch = Location::factory()->create();
    $warehouse = Location::factory()->warehouse()->create();
    $unit = Unit::factory()->create(['quantity' => 0]);
    restockAtLocation($unit, $warehouse, 50);

    $warehouseManager = requestManager($warehouse);
    $requester = requestManager($branch);

    $this->actingAs($requester)
        ->post(route('stock-transfers.requests.store'), requestPayload($warehouse, $unit, 20))
        ->assertRedirect();

    $transfer = StockTransfer::query()->sole();

    // 1. Warehouse / SA approves & dispatches -> status becomes In Transit; branch stock is STILL 0.
    $this->actingAs($warehouseManager)
        ->patch(route('stock-transfers.approve', $transfer))
        ->assertRedirect(route('stock-transfers.show', $transfer));

    $transfer->refresh();

    expect($transfer->status)->toBe(StockTransferStatus::InTransit)
        ->and(StockService::quantityAt($unit, $warehouse->id))->toBe(30)
        ->and(StockService::quantityAt($unit, $branch->id))->toBe(0)
        ->and($unit->fresh()->quantity)->toBe(30);

    // Warehouse manager cannot confirm receipt on behalf of the destination branch.
    $this->actingAs($warehouseManager)
        ->patch(route('stock-transfers.approve', $transfer))
        ->assertForbidden();

    // 2. Requesting branch manager receives the In-Transit stock -> status becomes Received; stock is added to branch!
    $this->actingAs($requester)
        ->patch(route('stock-transfers.approve', $transfer))
        ->assertRedirect(route('stock-transfers.index'));

    $transfer->refresh();

    expect($transfer->status)->toBe(StockTransferStatus::Received)
        ->and($transfer->approved_by)->toBe($requester->id)
        ->and(StockService::quantityAt($unit, $warehouse->id))->toBe(30)
        ->and(StockService::quantityAt($unit, $branch->id))->toBe(20)
        ->and($unit->fresh()->quantity)->toBe(50);

    $received = $requester->fresh()->notifications->firstWhere('data.type', 'success');

    expect($received)->not->toBeNull()
        ->and($received->data['title'])->toContain('approved and received')
        ->and($received->data['location_id'])->toBe($branch->id)
        ->and($received->data['title'])->toContain($transfer->reference_no);

    $this->actingAs($requester)
        ->get(route('stock-transfers.show', $transfer))
        ->assertOk()
        ->assertSee('Received');
});

it('moves no stock and tells the requester why when the warehouse rejects', function () {
    $branch = Location::factory()->create();
    $warehouse = Location::factory()->warehouse()->create();
    $unit = Unit::factory()->create(['quantity' => 0]);
    restockAtLocation($unit, $warehouse, 50);

    $warehouseManager = requestManager($warehouse);
    $requester = requestManager($branch);

    $this->actingAs($requester)
        ->post(route('stock-transfers.requests.store'), requestPayload($warehouse, $unit, 20))
        ->assertRedirect();

    $transfer = StockTransfer::query()->sole();

    $this->actingAs($warehouseManager)
        ->patch(route('stock-transfers.reject', $transfer), ['reason' => 'Warehouse is reserved for the wholesale order'])
        ->assertRedirect(route('stock-transfers.index'));

    $transfer->refresh();

    expect($transfer->status)->toBe(StockTransferStatus::Rejected)
        ->and($transfer->rejection_reason)->toBe('Warehouse is reserved for the wholesale order')
        ->and(StockService::quantityAt($unit, $warehouse->id))->toBe(50)
        ->and(StockService::quantityAt($unit, $branch->id))->toBe(0);

    $rejected = $requester->fresh()->notifications->firstWhere('data.type', 'error');

    expect($rejected)->not->toBeNull()
        ->and($rejected->data['title'])->toContain('rejected')
        ->and($rejected->data['body'])->toContain('Warehouse is reserved for the wholesale order');
});

it('requires a reason to reject a stock request', function () {
    $branch = Location::factory()->create();
    $warehouse = Location::factory()->warehouse()->create();
    $unit = Unit::factory()->create(['quantity' => 0]);
    restockAtLocation($unit, $warehouse, 50);

    $this->actingAs(requestManager($branch))
        ->post(route('stock-transfers.requests.store'), requestPayload($warehouse, $unit, 20));

    $transfer = StockTransfer::query()->sole();

    $this->actingAs(requestManager($warehouse))
        ->patch(route('stock-transfers.reject', $transfer))
        ->assertSessionHasErrors('reason');

    expect($transfer->fresh()->status)->toBe(StockTransferStatus::Requested);
});

it('stops the requesting branch manager from approving or rejecting their own request', function () {
    $branch = Location::factory()->create();
    $warehouse = Location::factory()->warehouse()->create();
    $unit = Unit::factory()->create(['quantity' => 0]);
    restockAtLocation($unit, $warehouse, 50);

    $requester = requestManager($branch);

    $this->actingAs($requester)
        ->post(route('stock-transfers.requests.store'), requestPayload($warehouse, $unit, 20));

    $transfer = StockTransfer::query()->sole();

    $this->actingAs($requester)
        ->patch(route('stock-transfers.approve', $transfer))
        ->assertForbidden();

    $this->actingAs($requester)
        ->patch(route('stock-transfers.reject', $transfer), ['reason' => 'Changed my mind'])
        ->assertForbidden();

    expect($transfer->fresh()->status)->toBe(StockTransferStatus::Requested)
        ->and(StockService::quantityAt($unit, $warehouse->id))->toBe(50);
});

it('offers only other locations as the request source', function () {
    $branch = Location::factory()->create(['name' => 'Own Outlet Test']);
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $otherShop = Location::factory()->brandShop()->create(['name' => 'Partner Shop Test']);

    $this->actingAs(requestManager($branch))
        ->get(route('stock-transfers.requests.create', ['product' => Unit::factory()->create()->product_id]))
        ->assertOk()
        ->assertSee($warehouse->name)
        ->assertSee($otherShop->name)
        ->assertDontSee('Own Outlet Test</option>', false);
});

it('stops a branch user from requesting stock from their own branch', function () {
    $branch = Location::factory()->create();
    $unit = Unit::factory()->create(['quantity' => 0]);

    $this->actingAs(requestManager($branch))
        ->post(route('stock-transfers.requests.store'), requestPayload($branch, $unit, 5))
        ->assertSessionHasErrors('from_location_id');

    $this->assertDatabaseCount('stock_transfers', 0);
});

it('does not give a user without a branch the request form', function () {
    $unit = Unit::factory()->create(['quantity' => 0]);
    $warehouse = Location::factory()->warehouse()->create();

    $this->actingAs(actingAsSuperAdmin())
        ->get(route('stock-transfers.requests.create'))
        ->assertForbidden();

    $this->actingAs(actingAsSuperAdmin())
        ->post(route('stock-transfers.requests.store'), requestPayload($warehouse, $unit, 5))
        ->assertForbidden();

    $this->assertDatabaseCount('stock_transfers', 0);
});

it('hides a request from managers of other branches and blocks them from deciding it', function () {
    $branch = Location::factory()->create();
    $warehouse = Location::factory()->warehouse()->create();
    $unit = Unit::factory()->create(['quantity' => 0]);
    restockAtLocation($unit, $warehouse, 50);

    $this->actingAs(requestManager($branch))
        ->post(route('stock-transfers.requests.store'), requestPayload($warehouse, $unit, 20));

    $transfer = StockTransfer::query()->sole();
    $outsider = requestManager(Location::factory()->create());

    $this->flushSession();

    $this->actingAs($outsider)
        ->get(route('stock-transfers.index'))
        ->assertOk()
        ->assertDontSee($transfer->reference_no);

    $this->actingAs($outsider)
        ->get(route('stock-transfers.show', $transfer))
        ->assertForbidden();

    $this->actingAs($outsider)
        ->patch(route('stock-transfers.approve', $transfer))
        ->assertForbidden();

    expect($transfer->fresh()->status)->toBe(StockTransferStatus::Requested);
});

it('shows the request to the source as awaiting approval and to the requester as requested', function () {
    $branch = Location::factory()->create();
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $unit = Unit::factory()->create(['quantity' => 0]);
    restockAtLocation($unit, $warehouse, 50);

    $requester = requestManager($branch);
    $source = requestManager($warehouse);

    $this->actingAs($requester)
        ->post(route('stock-transfers.requests.store'), requestPayload($warehouse, $unit, 20));

    $transfer = StockTransfer::query()->sole();

    expect($transfer->displayStatusFor($requester)['label'])->toBe('Requested')
        ->and($transfer->displayStatusFor($source)['label'])->toBe('Awaiting Approval');

    $this->actingAs($source)
        ->get(route('stock-transfers.index'))
        ->assertOk()
        ->assertSee($transfer->reference_no)
        ->assertSee('Requested from '.$warehouse->name)
        ->assertSee('Awaiting Approval');
});

it('does not approve a request the source cannot cover and leaves stock untouched', function () {
    $branch = Location::factory()->create();
    $warehouse = Location::factory()->warehouse()->create();
    $unit = Unit::factory()->create(['quantity' => 0]);
    restockAtLocation($unit, $warehouse, 5);

    $this->actingAs(requestManager($branch))
        ->post(route('stock-transfers.requests.store'), requestPayload($warehouse, $unit, 20));

    $transfer = StockTransfer::query()->sole();

    $this->actingAs(requestManager($warehouse))
        ->patch(route('stock-transfers.approve', $transfer))
        ->assertSessionHas('error');

    expect($transfer->fresh()->status)->toBe(StockTransferStatus::Requested)
        ->and(StockService::quantityAt($unit, $warehouse->id))->toBe(5)
        ->and(StockService::quantityAt($unit, $branch->id))->toBe(0);
});

it('keeps a request notification in the requesting branch notification centre only', function () {
    $branch = Location::factory()->create();
    $warehouse = Location::factory()->warehouse()->create();
    $unit = Unit::factory()->create(['quantity' => 0]);
    restockAtLocation($unit, $warehouse, 50);

    $requester = requestManager($branch);
    $warehouseManager = requestManager($warehouse);

    $this->actingAs($requester)
        ->post(route('stock-transfers.requests.store'), requestPayload($warehouse, $unit, 20));

    $transfer = StockTransfer::query()->sole();

    $this->actingAs($warehouseManager)
        ->patch(route('stock-transfers.reject', $transfer), ['reason' => 'Out of stock this week'])
        ->assertRedirect();

    $this->actingAs($requester)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertSee($transfer->reference_no);

    $otherBranchManager = requestManager(Location::factory()->create());

    $this->actingAs($otherBranchManager)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertDontSee($transfer->reference_no);
});

it('shows branch stock, source availability, and preselects the best source when requesting an individual product', function () {
    $branch = Location::factory()->create(['name' => 'Outlet Cox']);
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $otherShop = Location::factory()->brandShop()->create(['name' => 'Brand Shop A']);

    $product = Product::factory()->create(['name' => 'Redmi Note 14 Pro']);
    $unit = Unit::factory()->for($product)->create(['quantity' => 0]);
    restockAtLocation($unit, $branch, 2);
    restockAtLocation($unit, $warehouse, 18);
    restockAtLocation($unit, $otherShop, 4);

    $this->actingAs(requestManager($branch))
        ->get(route('stock-transfers.requests.create', ['product' => $product->id]))
        ->assertOk()
        ->assertSee('Redmi Note 14 Pro')
        ->assertSee('At Outlet Cox:')
        ->assertSee('Main Warehouse')
        ->assertSee('<option value="'.$warehouse->id.'" selected>', false);
});

it('includes low stock quick-add suggestions and searches units with availability for stock requests', function () {
    $branch = Location::factory()->create(['name' => 'Outlet Cox']);
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);

    $lowProduct = Product::factory()->create(['name' => 'Vivo Low Phone']);
    $lowUnit = Unit::factory()->for($lowProduct)->create(['quantity' => 0]);
    restockAtLocation($lowUnit, $branch, 1);
    restockAtLocation($lowUnit, $warehouse, 12);

    $manager = requestManager($branch);

    $this->actingAs($manager)
        ->get(route('stock-transfers.requests.create'))
        ->assertOk()
        ->assertSee('Vivo Low Phone')
        ->assertSee('Also Low at Outlet Cox');

    $this->actingAs($manager)
        ->getJson(route('stock-transfers.requests.search-units', ['q' => 'Vivo Low']))
        ->assertOk()
        ->assertJsonPath('items.0.unit_id', $lowUnit->id)
        ->assertJsonPath('items.0.branch_stock', 1)
        ->assertJsonPath('items.0.best_source.location_id', $warehouse->id)
        ->assertJsonPath('items.0.best_source.quantity', 12);
});

it('shows requesting branch and source stock verification to the Super Admin when viewing a stock request', function () {
    $branch = Location::factory()->create(['name' => 'Outlet Verification']);
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $product = Product::factory()->create(['name' => 'OnePlus 13R']);
    $unit = Unit::factory()->for($product)->create(['quantity' => 0, 'unit' => 'Pcs']);
    restockAtLocation($unit, $branch, 2);
    restockAtLocation($unit, $warehouse, 14);

    $requester = requestManager($branch);
    $warehouseManager = requestManager($warehouse);

    $this->actingAs($requester)
        ->post(route('stock-transfers.requests.store'), requestPayload($warehouse, $unit, 10))
        ->assertRedirect();

    $transfer = StockTransfer::query()->sole();

    $this->actingAs(actingAsSuperAdmin())
        ->get(route('stock-transfers.show', $transfer))
        ->assertOk()
        ->assertSee('Stock Verification (Super Admin)')
        ->assertSee('Source stock covers all lines')
        ->assertSee('At Outlet Verification')
        ->assertSee('2 Pcs')
        ->assertSee('14 Pcs');

    $this->actingAs($warehouseManager)
        ->get(route('stock-transfers.show', $transfer))
        ->assertOk()
        ->assertDontSee('Stock Verification (Super Admin)');
});

it('normalizes multiple requests from the same branch to the same source into a single pending request', function () {
    $branch = Location::factory()->create(['name' => 'Outlet Norm']);
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $otherShop = Location::factory()->brandShop()->create(['name' => 'Other Shop']);

    $unitA = Unit::factory()->for(Product::factory()->create(['name' => 'Phone Alpha', 'purchase_price' => 10000]))->create(['quantity' => 0, 'unit' => 'Pcs']);
    $unitB = Unit::factory()->for(Product::factory()->create(['name' => 'Phone Beta', 'purchase_price' => 5000]))->create(['quantity' => 0, 'unit' => 'Pcs']);
    $requester = requestManager($branch);

    $this->actingAs($requester)
        ->post(route('stock-transfers.requests.store'), requestPayload($warehouse, $unitA, 3))
        ->assertRedirect();

    // Second request from same branch to same source for another product merges into the first request.
    $this->actingAs($requester)
        ->post(route('stock-transfers.requests.store'), [
            'from_location_id' => $warehouse->id,
            'additional_notes' => 'Add beta too',
            'items' => [
                ['unit_id' => $unitA->id, 'quantity' => 2],
                ['unit_id' => $unitB->id, 'quantity' => 4],
            ],
        ])
        ->assertRedirect();

    expect(StockTransfer::query()->where('from_location_id', $warehouse->id)->count())->toBe(1);

    $consolidated = StockTransfer::query()->where('from_location_id', $warehouse->id)->firstOrFail();

    expect($consolidated->items()->where('unit_id', $unitA->id)->value('quantity'))->toBe(5)
        ->and($consolidated->items()->where('unit_id', $unitB->id)->value('quantity'))->toBe(4)
        ->and((float) $consolidated->total_amount)->toBe(70000.0)
        ->and($consolidated->additional_notes)->toContain('Needed for weekend sale')
        ->and($consolidated->additional_notes)->toContain('Add beta too');

    // Request to a different source still creates a separate request for that source.
    $this->actingAs($requester)
        ->post(route('stock-transfers.requests.store'), requestPayload($otherShop, $unitA, 1))
        ->assertRedirect();

    expect(StockTransfer::query()->count())->toBe(2);
});

it('lets Super Admin adjust and dispatch available products as In Transit, keeps full requested vs sent vs received history, and adds stock only when manager receives', function () {
    $branch = Location::factory()->create(['name' => 'Outlet Partial']);
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);

    $unitAvailable = Unit::factory()->for(Product::factory()->create(['name' => 'Available Phone', 'purchase_price' => 10000]))->create(['quantity' => 0, 'unit' => 'Pcs']);
    $unitPartial = Unit::factory()->for(Product::factory()->create(['name' => 'Partial Phone', 'purchase_price' => 20000]))->create(['quantity' => 0, 'unit' => 'Pcs']);
    $unitMissing = Unit::factory()->for(Product::factory()->create(['name' => 'Out Phone', 'purchase_price' => 15000]))->create(['quantity' => 0, 'unit' => 'Pcs']);

    restockAtLocation($unitAvailable, $warehouse, 10);
    restockAtLocation($unitPartial, $warehouse, 2);

    $requester = requestManager($branch);

    $this->actingAs($requester)
        ->post(route('stock-transfers.requests.store'), [
            'from_location_id' => $warehouse->id,
            'additional_notes' => 'Mixed stock request',
            'items' => [
                ['unit_id' => $unitAvailable->id, 'quantity' => 4],
                ['unit_id' => $unitPartial->id, 'quantity' => 5],
                ['unit_id' => $unitMissing->id, 'quantity' => 3],
            ],
        ])
        ->assertRedirect();

    $requestTransfer = StockTransfer::query()->sole();
    $admin = actingAsSuperAdmin();

    $this->actingAs($admin)
        ->get(route('stock-transfers.show', $requestTransfer))
        ->assertOk()
        ->assertSee('Adjust &amp; Send (6)', false)
        ->assertSee('Restock from Supplier')
        ->assertSee(route('purchase-orders.create', ['unit_id' => $unitMissing->id, 'qty' => 3, 'location_id' => $warehouse->id]));

    // Requester cannot dispatch items on their own request.
    $this->actingAs($requester)
        ->patch(route('stock-transfers.approve-available', $requestTransfer))
        ->assertForbidden();

    // Super Admin adjusts & sends available stock (e.g. 3 of Available Phone + 2 of Partial Phone) -> In Transit!
    $this->actingAs($admin)
        ->patch(route('stock-transfers.approve-available', $requestTransfer), [
            'quantities' => [
                $unitAvailable->id => 3,
                $unitPartial->id => 2,
                $unitMissing->id => 0,
            ],
        ])
        ->assertRedirect(route('stock-transfers.show', $requestTransfer))
        ->assertSessionHas('success');

    // Goods left warehouse, but branch stock is STILL 0 because manager hasn't received yet!
    expect(StockService::quantityAt($unitAvailable, $warehouse->id))->toBe(7)
        ->and(StockService::quantityAt($unitAvailable, $branch->id))->toBe(0)
        ->and(StockService::quantityAt($unitPartial, $warehouse->id))->toBe(0)
        ->and(StockService::quantityAt($unitPartial, $branch->id))->toBe(0);

    $requestTransfer->refresh();

    // Original request keeps ALL requested lines permanently with Requested vs Dispatched vs Received counts.
    $availLine = $requestTransfer->items()->where('unit_id', $unitAvailable->id)->firstOrFail();
    $partialLine = $requestTransfer->items()->where('unit_id', $unitPartial->id)->firstOrFail();
    $missingLine = $requestTransfer->items()->where('unit_id', $unitMissing->id)->firstOrFail();

    expect($requestTransfer->status)->toBe(StockTransferStatus::Requested)
        ->and($availLine->requestedQty())->toBe(4)
        ->and($availLine->dispatchedQty())->toBe(3)
        ->and($availLine->receivedQty())->toBe(0)
        ->and($availLine->remainingToSendQty())->toBe(1)
        ->and($partialLine->requestedQty())->toBe(5)
        ->and($partialLine->dispatchedQty())->toBe(2)
        ->and($partialLine->remainingToSendQty())->toBe(3)
        ->and($missingLine->requestedQty())->toBe(3)
        ->and($missingLine->dispatchedQty())->toBe(0);

    $shipment = $requestTransfer->dispatches()->sole();
    expect($shipment->status)->toBe(StockTransferStatus::InTransit)
        ->and((int) $shipment->items()->sum('quantity'))->toBe(5);

    // Requesting manager opens the request and sees incoming In-Transit shipment + Receive Stock button.
    $this->actingAs($requester)
        ->get(route('stock-transfers.show', $requestTransfer))
        ->assertOk()
        ->assertSee('5 units currently In Transit')
        ->assertSee($shipment->reference_no)
        ->assertSee('Receive Stock');

    // Manager receives the incoming shipment -> NOW stock is added to the branch!
    $this->actingAs($requester)
        ->patch(route('stock-transfers.approve', $shipment))
        ->assertRedirect(route('stock-transfers.show', $requestTransfer));

    expect($shipment->fresh()->status)->toBe(StockTransferStatus::Received)
        ->and(StockService::quantityAt($unitAvailable, $branch->id))->toBe(3)
        ->and(StockService::quantityAt($unitPartial, $branch->id))->toBe(2)
        ->and($availLine->fresh()->receivedQty())->toBe(3)
        ->and($partialLine->fresh()->receivedQty())->toBe(2);
});

it('prefills purchase order form when Super Admin clicks restock from supplier', function () {
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $product = Product::factory()->create(['name' => 'Restock Target Phone', 'model' => 'Restock Target Model', 'purchase_price' => 45000]);
    $unit = Unit::factory()->for($product)->create(['quantity' => 0, 'unit' => 'Pcs']);

    $this->actingAs(actingAsSuperAdmin())
        ->get(route('purchase-orders.create', [
            'unit_id' => $unit->id,
            'qty' => 8,
            'location_id' => $warehouse->id,
        ]))
        ->assertOk()
        ->assertSee('Restock Target Model')
        ->assertSee('<option value="'.$warehouse->id.'" selected>', false);
});
