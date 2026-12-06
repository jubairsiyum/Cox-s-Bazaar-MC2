<?php

declare(strict_types=1);

use App\Enums\StockTransferStatus;
use App\Models\DsrProfile;
use App\Models\Location;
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
 * A minimal valid transfer payload for the given unit and status.
 *
 * @return array<string, mixed>
 */
function transferPayload(Unit $unit, string $status = 'draft', int $quantity = 5, float $unitPrice = 200.0, float $shipping = 100.0): array
{
    $from = Location::factory()->create();

    stockAtLocation($unit, $quantity, $from->id);

    return [
        'transfer_date' => now()->format('Y-m-d\TH:i'),
        'reference_no' => null,
        'status' => $status,
        'from_location_id' => $from->id,
        'to_location_id' => Location::factory()->create()->id,
        'shipping_charges' => $shipping,
        'additional_notes' => 'Handle with care',
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => $quantity, 'unit_price' => $unitPrice],
        ],
    ];
}

it('lists stock transfers', function () {
    actingAsSuperAdmin();

    $transfer = StockTransfer::factory()->create();
    $dsrUser = User::factory()->create(['name' => 'Salim DSR', 'status' => 'active']);
    $dsrProfile = DsrProfile::factory()->create([
        'user_id' => $dsrUser->id,
        'representative_type' => 'dsr',
        'status' => 'active',
    ]);
    $dsrTransfer = StockTransfer::factory()->create([
        'from_location_id' => $transfer->from_location_id,
        'to_location_id' => null,
        'to_dsr_profile_id' => $dsrProfile->id,
    ]);

    $this->get(route('stock-transfers.index'))
        ->assertOk()
        ->assertSee($transfer->reference_no)
        ->assertSee($dsrTransfer->reference_no)
        ->assertSee("{$dsrProfile->dsr_no} · Salim DSR", false)
        ->assertSee('Location (From)', false);
});

it('shows the add stock transfer form', function () {
    actingAsSuperAdmin();

    $srUser = User::factory()->create(['name' => 'Rahim SR', 'status' => 'active']);
    $srProfile = DsrProfile::factory()->create([
        'user_id' => $srUser->id,
        'representative_type' => 'sr',
        'status' => 'active',
    ]);
    $dsrUser = User::factory()->create(['name' => 'Karim DSR', 'status' => 'active']);
    $dsrProfile = DsrProfile::factory()->create([
        'user_id' => $dsrUser->id,
        'representative_type' => 'dsr',
        'status' => 'active',
    ]);

    $this->get(route('stock-transfers.create'))
        ->assertOk()
        ->assertSee('Location (From)', false)
        ->assertSee('Location (To)', false)
        ->assertSee('SR / DSR', false)
        ->assertSee("SR · {$srProfile->dsr_no} · Rahim SR", false)
        ->assertSee("DSR · {$dsrProfile->dsr_no} · Karim DSR", false)
        ->assertSee('Search product (e.g. iPhone 13) or type IMEI', false)
        ->assertSee('toggleUnit(', false)
        ->assertDontSee('Add selected', false)
        ->assertDontSee('id="imei-input"', false)
        ->assertDontSee('Enter IMEI', false)
        ->assertSee('value="draft"', false)
        ->assertSee('value="in-transit"', false)
        ->assertSee('value="cancelled"', false)
        ->assertSee('Shipping Charges');
});

it('creates a stock transfer with line items and an auto reference number', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);

    $response = $this->post(route('stock-transfers.store'), transferPayload($unit));

    $response->assertRedirect(route('stock-transfers.index'));

    $transfer = StockTransfer::first();

    expect($transfer)->not->toBeNull()
        ->and($transfer->reference_no)->toStartWith('TRF')
        ->and((float) $transfer->total_amount)->toBe(1100.0)
        ->and($transfer->items)->toHaveCount(1)
        ->and((float) $transfer->items->first()->subtotal)->toBe(1000.0);

    $this->assertDatabaseHas('audit_logs', [
        'event' => 'created',
        'auditable_type' => StockTransfer::class,
        'auditable_id' => $transfer->id,
    ]);
});

it('validates the stock transfer form', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create();
    $location = Location::factory()->create();

    $this->post(route('stock-transfers.store'), [
        'transfer_date' => now()->format('Y-m-d\TH:i'),
        'from_location_id' => $location->id,
        'to_location_id' => $location->id,
        'items' => [],
    ])->assertSessionHasErrors(['status', 'to_location_id', 'items']);
});

it('does not move stock while a transfer is a draft', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $payload = transferPayload($unit);
    $movementsBefore = $unit->stockMovements()->count();

    $this->post(route('stock-transfers.store'), $payload)->assertRedirect();

    expect($unit->fresh()->quantity)->toBe(50)
        ->and($unit->stockMovements()->count())->toBe($movementsBefore);
});

it('moves stock out when a transfer is dispatched and back in when received', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $payload = transferPayload($unit);

    $this->post(route('stock-transfers.store'), $payload)->assertRedirect();
    $transfer = StockTransfer::first();

    $this->patch(route('stock-transfers.update', $transfer), array_merge($payload, ['status' => 'in-transit']))
        ->assertRedirect(route('stock-transfers.index'));

    expect($unit->fresh()->quantity)->toBe(45);

    $this->assertDatabaseHas('stock_movements', [
        'unit_id' => $unit->id,
        'type' => 'transfer_out',
        'quantity' => -5,
    ]);

    // The receiving side approves the transfer to receive the stock.
    $this->patch(route('stock-transfers.approve', $transfer))
        ->assertRedirect(route('stock-transfers.index'));

    expect($unit->fresh()->quantity)->toBe(50);

    $this->assertDatabaseHas('stock_movements', [
        'unit_id' => $unit->id,
        'type' => 'transfer_in',
        'quantity' => 5,
    ]);
});

it('returns stock when an in-transit transfer is cancelled', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $payload = transferPayload($unit);

    $this->post(route('stock-transfers.store'), $payload)->assertRedirect();
    $transfer = StockTransfer::first();

    $this->patch(route('stock-transfers.update', $transfer), array_merge($payload, ['status' => 'in-transit']))->assertRedirect();
    expect($unit->fresh()->quantity)->toBe(45);

    $this->patch(route('stock-transfers.update', $transfer), array_merge($payload, ['status' => 'cancelled']))->assertRedirect();
    expect($unit->fresh()->quantity)->toBe(50);
});

it('blocks dispatching more stock than available', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 3]);

    $this->post(route('stock-transfers.store'), transferPayload($unit, 'in-transit', 5))
        ->assertSessionHasErrors(['items.0.quantity']);

    $this->assertDatabaseCount('stock_transfers', 0);
    expect($unit->fresh()->quantity)->toBe(3);
});

it('rejects an invalid status transition', function () {
    actingAsSuperAdmin();

    $transfer = StockTransfer::factory()->cancelled()->create();

    $this->patch(route('stock-transfers.update', $transfer), ['status' => 'in-transit'])
        ->assertSessionHasErrors('status');
});

it('freezes line items once a transfer has left the source', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $payload = transferPayload($unit);

    $this->post(route('stock-transfers.store'), $payload)->assertRedirect();
    $transfer = StockTransfer::first();

    $this->patch(route('stock-transfers.update', $transfer), array_merge($payload, ['status' => 'in-transit']))->assertRedirect();

    // Attempting to change quantities after dispatch is ignored.
    $this->patch(route('stock-transfers.update', $transfer), array_merge($payload, [
        'status' => 'in-transit',
        'items' => [['unit_id' => $unit->id, 'quantity' => 20, 'unit_price' => 200.0]],
    ]))->assertRedirect(route('stock-transfers.index'));

    expect($transfer->items()->first()->quantity)->toBe(5)
        ->and($unit->fresh()->quantity)->toBe(45);
});

it('deletes a draft transfer', function () {
    actingAsSuperAdmin();

    $transfer = StockTransfer::factory()->create();

    $this->delete(route('stock-transfers.destroy', $transfer))
        ->assertRedirect(route('stock-transfers.index'));

    $this->assertSoftDeleted('stock_transfers', ['id' => $transfer->id]);
});

it('prevents deleting an in-transit transfer', function () {
    actingAsSuperAdmin();

    $transfer = StockTransfer::factory()->inTransit()->create();

    $this->delete(route('stock-transfers.destroy', $transfer))
        ->assertSessionHas('error');

    $this->assertDatabaseHas('stock_transfers', ['id' => $transfer->id, 'deleted_at' => null]);
});

it('searches products for the transfer form', function () {
    actingAsSuperAdmin();

    stockRowFor('iPhone 16 Silicone Case');

    $this->getJson(route('stock-transfers.search-units', ['q' => 'iPhone']))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.product_name', 'iPhone 16 Silicone Case');
});

it('denies access without the stock-transfers.manage permission', function () {
    $user = User::factory()->create();
    $user->assignRole('Accountant');

    $this->actingAs($user)->get(route('stock-transfers.index'))->assertForbidden();
});

/**
 * A verified Outlet Manager assigned to the given location.
 */
function transferManagerAt(Location $location): User
{
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'branch_id' => $location->id,
    ]);
    $user->assignRole('Outlet Manager');

    return $user;
}

it('lets the receiving manager accept a submitted draft request', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $payload = transferPayload($unit, 'draft', 5);

    $this->post(route('stock-transfers.store'), $payload)->assertRedirect();
    $transfer = StockTransfer::first();

    expect($unit->fresh()->quantity)->toBe(50);

    $this->patch(route('stock-transfers.approve', $transfer))
        ->assertRedirect(route('stock-transfers.index'));

    expect($transfer->fresh()->status->value)->toBe('received')
        ->and($unit->fresh()->quantity)->toBe(50);

    $this->assertDatabaseHas('stock_movements', [
        'unit_id' => $unit->id,
        'type' => 'transfer_out',
        'quantity' => -5,
    ]);

    $this->assertDatabaseHas('stock_movements', [
        'unit_id' => $unit->id,
        'type' => 'transfer_in',
        'quantity' => 5,
    ]);
});

it('marks a rejected transfer as rejected and returns dispatched stock', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $payload = transferPayload($unit, 'draft', 5);

    $this->post(route('stock-transfers.store'), $payload)->assertRedirect();
    $draft = StockTransfer::first();

    $this->patch(route('stock-transfers.reject', $draft))->assertRedirect();

    expect($draft->fresh()->status->value)->toBe('rejected')
        ->and($unit->fresh()->quantity)->toBe(50);

    $this->post(route('stock-transfers.store'), $payload)->assertRedirect();
    $dispatched = StockTransfer::latest('id')->first();

    $this->patch(route('stock-transfers.update', $dispatched), array_merge($payload, ['status' => 'in-transit']))->assertRedirect();
    expect($unit->fresh()->quantity)->toBe(45);

    $this->patch(route('stock-transfers.reject', $dispatched))->assertRedirect();

    expect($dispatched->fresh()->status->value)->toBe('rejected')
        ->and($unit->fresh()->quantity)->toBe(50);
});

it('lets the sending manager cancel a pending transfer', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $payload = transferPayload($unit, 'draft', 5);

    $this->post(route('stock-transfers.store'), $payload)->assertRedirect();
    $transfer = StockTransfer::first();

    $this->patch(route('stock-transfers.cancel', $transfer))
        ->assertRedirect(route('stock-transfers.index'));

    expect($transfer->fresh()->status->value)->toBe('cancelled')
        ->and($unit->fresh()->quantity)->toBe(50);
});

it('notifies the receiving managers on creation and the creator on decisions', function () {
    $admin = actingAsSuperAdmin();

    $to = Location::factory()->create();
    $receiver = transferManagerAt($to);
    $unit = Unit::factory()->create(['quantity' => 50]);
    $payload = transferPayload($unit, 'draft', 5);
    $payload['to_location_id'] = $to->id;

    $this->post(route('stock-transfers.store'), $payload)->assertRedirect();
    $transfer = StockTransfer::first();

    $notifications = $receiver->fresh()->notifications();

    expect($notifications->count())->toBe(1)
        ->and($notifications->first()->data['type'])->toBe('warning');

    $this->patch(route('stock-transfers.approve', $transfer))->assertRedirect();

    expect($admin->fresh()->notifications()->first()->data['type'])->toBe('success');

    stockAtLocation($unit, 5, $payload['from_location_id']);
    $this->post(route('stock-transfers.store'), $payload)->assertRedirect();
    $second = StockTransfer::latest('id')->first();

    $this->patch(route('stock-transfers.reject', $second))->assertRedirect();

    expect(collect($admin->fresh()->notifications)->pluck('data.type')->all())
        ->toContain('error');

    stockAtLocation($unit, 5, $payload['from_location_id']);
    $this->post(route('stock-transfers.store'), $payload)->assertRedirect();
    $third = StockTransfer::latest('id')->first();

    $this->patch(route('stock-transfers.cancel', $third))->assertRedirect();

    $receiverTypes = collect($receiver->fresh()->notifications)->pluck('data.type')->all();
    $creatorTypes = collect($admin->fresh()->notifications)->pluck('data.type')->all();

    expect($receiverTypes)->toContain('warning')
        ->and($receiverTypes)->toContain('info')
        ->and($creatorTypes)->toContain('success')
        ->and($creatorTypes)->toContain('error');
});

it('rejects creating a transfer with a decided status', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $payload = transferPayload($unit, 'draft', 5);

    $this->post(route('stock-transfers.store'), array_merge($payload, ['status' => 'received']))
        ->assertSessionHasErrors('status');

    $this->post(route('stock-transfers.store'), array_merge($payload, ['status' => 'rejected']))
        ->assertSessionHasErrors('status');

    $this->assertDatabaseCount('stock_transfers', 0);
});

it('blocks an outlet manager from dispatching stock of another location', function () {
    $mine = Location::factory()->create();
    $other = Location::factory()->create();
    $to = Location::factory()->create();
    $unit = Unit::factory()->create(['quantity' => 50]);

    $manager = transferManagerAt($mine);

    $this->actingAs($manager)
        ->post(route('stock-transfers.store'), [
            'transfer_date' => now()->format('Y-m-d\TH:i'),
            'reference_no' => null,
            'status' => 'draft',
            'from_location_id' => $other->id,
            'to_location_id' => $to->id,
            'shipping_charges' => 0,
            'additional_notes' => null,
            'items' => [['unit_id' => $unit->id, 'quantity' => 5, 'unit_price' => 200.0]],
        ])
        ->assertSessionHasErrors('from_location_id');

    $this->assertDatabaseCount('stock_transfers', 0);
});

it('implements the proper in-transit lifecycle: dispatch takes stock from source and receipt brings stock to destination', function () {
    $from = Location::factory()->create(['name' => 'HQ Warehouse']);
    $to = Location::factory()->create(['name' => 'Branch Shop']);

    $unit = Unit::factory()->create(['quantity' => 20]);
    stockAtLocation($unit, 20, $from->id);

    $hqManager = transferManagerAt($from);
    $branchManager = transferManagerAt($to);

    // Create a draft transfer from HQ to Branch
    $transfer = StockTransfer::factory()->create([
        'status' => 'draft',
        'from_location_id' => $from->id,
        'to_location_id' => $to->id,
    ]);
    $transfer->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 10,
        'unit_price' => 100,
        'subtotal' => 1000,
    ]);

    // Initial state: HQ has 20, Branch has 0
    expect(StockService::quantityAt($unit, $from->id))->toBe(20)
        ->and(StockService::quantityAt($unit, $to->id))->toBe(0);

    // 1. HQ dispatches the transfer (In-Transit)
    $this->actingAs($hqManager)
        ->patch(route('stock-transfers.dispatch', $transfer))
        ->assertRedirect(route('stock-transfers.index'));

    $transfer->refresh();

    // After dispatch: goods left HQ (now 10), but have NOT arrived at Branch (still 0)
    expect($transfer->status->value)->toBe('in-transit')
        ->and(StockService::quantityAt($unit, $from->id))->toBe(10)
        ->and(StockService::quantityAt($unit, $to->id))->toBe(0);

    // 2. Branch manager receives the shipment
    $this->actingAs($branchManager)
        ->patch(route('stock-transfers.approve', $transfer))
        ->assertRedirect(route('stock-transfers.index'));

    $transfer->refresh();

    // After receipt: goods arrived at Branch (now 10)
    expect($transfer->status->value)->toBe('received')
        ->and(StockService::quantityAt($unit, $from->id))->toBe(10)
        ->and(StockService::quantityAt($unit, $to->id))->toBe(10);
});

it('keeps stock transfer receipt approval idempotent and prevents double stock updates', function () {
    actingAsSuperAdmin();

    $src = Location::factory()->warehouse()->create();
    $dst = Location::factory()->brandShop()->create();
    $unit = Unit::factory()->create(['quantity' => 10]);
    stockAtLocation($unit, 10, $src->id);

    $stockTransfer = StockTransfer::factory()->inTransit()->create([
        'from_location_id' => $src->id,
        'to_location_id' => $dst->id,
    ]);
    $stockTransfer->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 4,
        'unit_price' => 1000,
        'subtotal' => 4000,
    ]);

    $this->patch(route('stock-transfers.approve', $stockTransfer))->assertRedirect(route('stock-transfers.index'));
    $this->patch(route('stock-transfers.approve', $stockTransfer))->assertSessionHas('error');

    expect($stockTransfer->fresh()->status)->toBe(StockTransferStatus::Received)
        ->and($unit->fresh()->quantity)->toBe(14);
});

it('blocks deleting or cancelling Received stock transfers without stock reversal and receiving approval', function () {
    $admin = actingAsSuperAdmin();
    $src = Location::factory()->warehouse()->create(['name' => 'Warehouse Src']);
    $dst = Location::factory()->brandShop()->create(['name' => 'Shop Dst']);

    $unit = Unit::factory()->create(['quantity' => 20]);
    stockAtLocation($unit, 20, $src->id);

    $sender = User::factory()->create(['email_verified_at' => now(), 'status' => 'active', 'branch_id' => $src->id]);
    $sender->assignRole('Outlet Manager');

    $transfer = StockTransfer::factory()->received()->create([
        'from_location_id' => $src->id,
        'to_location_id' => $dst->id,
        'created_by' => $sender->id,
    ]);
    $transfer->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 5,
        'unit_price' => 1000,
        'subtotal' => 5000,
    ]);

    StockService::transferOut($unit, 5, $transfer, 'Dispatched', $src->id);
    StockService::transferIn($unit, 5, $transfer, 'Received', $dst->id);

    // Sending manager cannot delete, cancel, or edit a Received transfer back to Cancelled
    $this->actingAs($sender)->delete(route('stock-transfers.destroy', $transfer))->assertForbidden();
    $this->actingAs($sender)->patch(route('stock-transfers.cancel', $transfer))->assertForbidden();
    $this->actingAs($sender)->patch(route('stock-transfers.update', $transfer), [
        'transfer_date' => now()->format('Y-m-d\TH:i'),
        'status' => 'cancelled',
        'from_location_id' => $src->id,
        'to_location_id' => $dst->id,
    ])->assertForbidden();

    // Even Super Admin cannot silently delete or status-flip a Received transfer to Cancelled
    $this->actingAs($admin)->delete(route('stock-transfers.destroy', $transfer))->assertSessionHas('error');
    $this->actingAs($admin)->patch(route('stock-transfers.update', $transfer), [
        'transfer_date' => now()->format('Y-m-d\TH:i'),
        'status' => 'cancelled',
        'from_location_id' => $src->id,
        'to_location_id' => $dst->id,
    ])->assertSessionHasErrors('status');

    expect($transfer->fresh()->status)->toBe(StockTransferStatus::Received)
        ->and($transfer->fresh()->deleted_at)->toBeNull();
});

it('renders unified print-color-adjust CSS on stock transfer show page', function () {
    actingAsSuperAdmin();

    $transfer = StockTransfer::factory()->inTransit()->create();

    $this->get(route('stock-transfers.show', $transfer))
        ->assertOk()
        ->assertSee('print-color-adjust: exact !important;', false)
        ->assertSee('Stock Transfer Invoice');
});
