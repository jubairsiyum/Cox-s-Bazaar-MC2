<?php

declare(strict_types=1);

use App\Enums\ApprovalStatus;
use App\Enums\PaymentStatus;
use App\Models\Location;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\GenericDatabaseNotification;
use App\Services\PurchaseApprovalNotifier;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * A minimal valid receipt payload for the given unit.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function purchaseOrderPayload(Unit $unit, array $overrides = []): array
{
    return array_merge([
        'order_date' => now()->format('Y-m-d\TH:i'),
        'reference_no' => null,
        'supplier_id' => Supplier::factory()->create(['opening_balance' => 0, 'purchase_due' => 0])->id,
        'location_id' => Location::factory()->create()->id,
        'tax_rate' => 5,
        'items' => [
            ['unit_id' => $unit->id, 'brand_name' => 'Samsung', 'model' => 'Galaxy S24', 'quantity' => 5, 'unit_price' => 200],
        ],
    ], $overrides);
}

/**
 * The header fields the receipt edit form submits, with the given overrides.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function purchaseOrderHeader(PurchaseOrder $order, array $overrides = []): array
{
    return array_merge([
        'order_date' => $order->order_date->format('Y-m-d\TH:i'),
        'supplier_id' => $order->supplier_id,
        'location_id' => $order->location_id,
        'tax_rate' => 0,
    ], $overrides);
}

it('redirects the purchase orders section to the add form', function () {
    actingAsSuperAdmin();

    $this->get(route('purchase-orders.index'))
        ->assertRedirect(route('purchase-orders.create'));
});

it('shows the new purchase order form as a receipt without status or payment inputs', function () {
    actingAsSuperAdmin();

    $this->get(route('purchase-orders.create'))
        ->assertOk()
        ->assertSee('Products Received', false)
        ->assertSee('Purchase Tax', false)
        ->assertSee('Attach Document', false)
        ->assertDontSee('name="purchase_status"', false)
        ->assertDontSee('name="paid_amount"', false);
});

it('creates a received purchase that takes effect immediately', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);

    $this->post(route('purchase-orders.store'), purchaseOrderPayload($unit))
        ->assertRedirect(route('purchase-invoices.index'));

    $order = PurchaseOrder::first();

    expect($order)->not->toBeNull()
        ->and($order->reference_no)->toStartWith('PO')
        ->and((float) $order->subtotal)->toBe(1000.0)
        ->and((float) $order->tax_amount)->toBe(50.0)
        ->and((float) $order->grand_total)->toBe(1050.0)
        ->and($order->purchase_status->value)->toBe('received')
        ->and($order->payment_status)->toBe(PaymentStatus::Due)
        ->and($order->approval_status)->toBe(ApprovalStatus::Approved)
        ->and($order->approved_by)->not->toBeNull()
        ->and($order->approved_at)->not->toBeNull()
        ->and((float) $order->payment_due)->toBe(1050.0)
        ->and($order->items)->toHaveCount(1)
        ->and((float) $order->items->first()->subtotal)->toBe(1000.0);

    // The receipt posts its stock immediately. Supplier dues are raised by the
    // supplier invoice generated from these products, not by the receipt.
    expect($unit->fresh()->quantity)->toBe(55)
        ->and((float) $order->supplier->fresh()->purchase_due)->toBe(0.0);

    $this->assertDatabaseHas('stock_movements', [
        'unit_id' => $unit->id,
        'type' => 'restock',
        'quantity' => 5,
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'event' => 'created',
        'auditable_type' => PurchaseOrder::class,
        'auditable_id' => $order->id,
    ]);
});

it("makes the creating manager's own receipt effective right away with no self-approval step", function () {
    Notification::fake();

    $location = Location::factory()->create();
    $manager = purchaseOrderTeamUser('Manager', ['branch_id' => $location->id]);
    $unit = Unit::factory()->create(['quantity' => 50]);

    $this->actingAs($manager)
        ->post(route('purchase-orders.store'), purchaseOrderPayload($unit, ['location_id' => $location->id]))
        ->assertRedirect(route('purchase-invoices.index'));

    $order = PurchaseOrder::first();

    // The creating manager is the responsible approver and the receipt has
    // already taken effect — nothing awaits sign-off.
    expect($order->approval_status)->toBe(ApprovalStatus::Approved)
        ->and($order->approved_by)->toBe($manager->id)
        ->and($order->approved_at)->not->toBeNull()
        ->and($unit->fresh()->quantity)->toBe(55);

    // No approve / reject UI is offered for the manager's own receipt.
    $this->get(route('purchase-invoices.show', $order))
        ->assertOk()
        ->assertDontSee('Approve / Receive', false)
        ->assertDontSee('Confirm Reject', false);
});

it('blocks a manager from recording a receipt for another branch location', function () {
    $myLocation = Location::factory()->create();
    $otherLocation = Location::factory()->create();

    $manager = purchaseOrderTeamUser('Manager', ['branch_id' => $myLocation->id]);
    $unit = Unit::factory()->create(['quantity' => 10]);

    $this->actingAs($manager)
        ->post(route('purchase-orders.store'), purchaseOrderPayload($unit, ['location_id' => $otherLocation->id]))
        ->assertSessionHasErrors(['location_id' => 'You may only record purchases for your own branch.']);

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('validates the purchase order form', function () {
    actingAsSuperAdmin();

    $this->post(route('purchase-orders.store'), [
        'order_date' => now()->format('Y-m-d\TH:i'),
        'items' => [],
    ])->assertSessionHasErrors(['supplier_id', 'location_id', 'items']);

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('ignores any submitted receiving status because every purchase is a received receipt', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);

    $this->post(route('purchase-orders.store'), purchaseOrderPayload($unit, [
        'purchase_status' => 'ordered',
    ]))->assertRedirect(route('purchase-invoices.index'));

    $order = PurchaseOrder::first();

    expect($order->purchase_status->value)->toBe('received')
        ->and($unit->fresh()->quantity)->toBe(55);

    // The edit form only changes the header; a status sent with it is ignored.
    $this->patch(route('purchase-invoices.update', $order), purchaseOrderHeader($order, [
        'purchase_status' => 'ordered',
    ]))->assertRedirect(route('purchase-invoices.index'));

    expect($order->fresh()->purchase_status->value)->toBe('received')
        ->and($unit->fresh()->quantity)->toBe(55);
});

it('changes only the header of a received purchase on the edit form', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $this->post(route('purchase-orders.store'), purchaseOrderPayload($unit))->assertRedirect();
    $order = PurchaseOrder::first();

    $this->get(route('purchase-invoices.edit', $order))
        ->assertOk()
        ->assertDontSee('name="purchase_status"', false)
        ->assertDontSee('name="paid_amount"', false);

    $this->patch(route('purchase-invoices.update', $order), purchaseOrderHeader($order, [
        'tax_rate' => 10,
        'reference_no' => 'PO-EDITED-1',
    ]))->assertRedirect(route('purchase-invoices.index'));

    $order->refresh();

    expect($order->reference_no)->toBe('PO-EDITED-1')
        ->and((float) $order->tax_rate)->toBe(10.0)
        ->and((float) $order->grand_total)->toBe(1100.0)
        ->and($order->items)->toHaveCount(1)
        ->and((int) $order->items->first()->quantity)->toBe(5)
        ->and($unit->fresh()->quantity)->toBe(55);
});

it('shows the received status for a newly created purchase', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $this->post(route('purchase-orders.store'), purchaseOrderPayload($unit))->assertRedirect();
    $order = PurchaseOrder::first();

    foreach ([route('purchase-invoices.show', $order), route('purchase-invoices.index'), route('purchase-invoices.edit', $order)] as $url) {
        $this->get($url)
            ->assertOk()
            ->assertSee('Received')
            ->assertDontSee('Awaiting Approval');
    }
});

it('sends no notifications to users when a receipt is recorded', function () {
    Notification::fake();

    $location = Location::factory()->create();

    $outletManager = purchaseOrderTeamUser('Outlet Manager', ['branch_id' => $location->id]);
    $branchManager = purchaseOrderTeamUser('Manager', ['branch_id' => $location->id]);
    $creator = purchaseOrderTeamUser('Manager', ['branch_id' => $location->id]);
    $unit = Unit::factory()->create(['quantity' => 50]);

    $this->actingAs($creator)
        ->post(route('purchase-orders.store'), purchaseOrderPayload($unit, ['location_id' => $location->id]))
        ->assertRedirect(route('purchase-invoices.index'));

    foreach ([$outletManager, $branchManager, $creator] as $user) {
        Notification::assertNotSentTo($user, GenericDatabaseNotification::class);
    }
});

/**
 * A verified purchasing user with the given role and branch assignment.
 *
 * @param  array<string, mixed>  $attributes
 */
function purchaseOrderTeamUser(string $role, array $attributes = []): User
{
    $user = User::factory()->create($attributes);
    $user->assignRole($role);

    return $user;
}

it('finds the responsible managers by their assigned branch', function () {
    $location = Location::factory()->create();

    // A user's branch IS their assigned outlet — the legacy branches-table
    // user scoping is gone, so managers are found by outlet assignment alone.
    $assigned = purchaseOrderTeamUser('Outlet Manager', ['branch_id' => $location->id]);
    $assignedManager = purchaseOrderTeamUser('Manager', ['branch_id' => $location->id]);
    $inactive = purchaseOrderTeamUser('Outlet Manager', ['branch_id' => $location->id, 'status' => 'inactive']);
    $elsewhere = purchaseOrderTeamUser('Outlet Manager', ['branch_id' => Location::factory()->create()->id]);

    $found = PurchaseApprovalNotifier::managersFor($location->id);

    expect($found->pluck('id')->all())
        ->toContain($assigned->id, $assignedManager->id)
        ->not->toContain($inactive->id, $elsewhere->id);
});
