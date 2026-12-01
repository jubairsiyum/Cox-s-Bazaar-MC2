<?php

declare(strict_types=1);

use App\Enums\ApprovalStatus;
use App\Models\Account;
use App\Models\Location;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchasePayment;
use App\Models\PurchaseReturn;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\SupplierInvoiceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * A verified Outlet Manager assigned to the given location.
 */
function outletManagerUser(Location $location): User
{
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'branch_id' => $location->id,
    ]);
    $user->assignRole('Outlet Manager');

    return $user;
}

/**
 * A purchase order at the given location with one line item.
 */
function managerPurchase(Location $location, Unit $unit, string $status = 'ordered'): PurchaseOrder
{
    $order = PurchaseOrder::factory()->create([
        'location_id' => $location->id,
        'purchase_status' => $status,
    ]);

    $order->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 5,
        'unit_price' => 200,
        'subtotal' => 1000,
    ]);

    return $order->fresh();
}

it('seeds the Outlet Manager role with branch-scoped permissions', function () {
    $role = Role::findByName('Outlet Manager');

    expect($role->hasPermissionTo('stock-transfers.approve'))->toBeTrue()
        ->and($role->hasPermissionTo('purchase-returns.approve'))->toBeTrue()
        ->and($role->hasPermissionTo('inventory.view'))->toBeTrue()
        ->and($role->hasPermissionTo('finance.view'))->toBeTrue();
});

it('scopes the purchase register to the assigned location', function () {
    $mine = Location::factory()->create();
    $other = Location::factory()->create();
    $unit = Unit::factory()->create();

    $myOrder = managerPurchase($mine, $unit);
    $otherOrder = managerPurchase($other, $unit);

    $this->actingAs(outletManagerUser($mine))
        ->get(route('purchase-invoices.index'))
        ->assertOk()
        ->assertSee($myOrder->reference_no)
        ->assertDontSee($otherOrder->reference_no);
});

it('blocks an outlet manager from viewing purchases of another location', function () {
    $mine = Location::factory()->create();
    $other = Location::factory()->create();
    $unit = Unit::factory()->create();

    $otherOrder = managerPurchase($other, $unit);

    $this->actingAs(outletManagerUser($mine))
        ->get(route('purchase-invoices.show', $otherOrder))
        ->assertForbidden();
});

it('lets an outlet manager edit receipts of their location only', function () {
    $mine = Location::factory()->create();
    $other = Location::factory()->create();
    $unit = Unit::factory()->create(['quantity' => 50]);

    $myOrder = managerPurchase($mine, $unit, 'received');
    $otherOrder = managerPurchase($other, $unit, 'received');
    $manager = outletManagerUser($mine);

    $headerFor = fn (PurchaseOrder $order): array => [
        'order_date' => $order->order_date->format('Y-m-d\TH:i'),
        'supplier_id' => $order->supplier_id,
        'location_id' => $order->location_id,
        'tax_rate' => 5,
    ];

    $this->actingAs($manager)
        ->patch(route('purchase-invoices.update', $otherOrder), $headerFor($otherOrder))
        ->assertForbidden();

    $this->actingAs($manager)
        ->patch(route('purchase-invoices.update', $myOrder), $headerFor($myOrder))
        ->assertRedirect(route('purchase-invoices.index'));

    expect((float) $myOrder->fresh()->tax_rate)->toBe(5.0)
        ->and((float) $otherOrder->fresh()->tax_rate)->toBe(0.0)
        ->and($unit->fresh()->quantity)->toBe(50);
});

it('scopes the transfer list to transfers leaving or arriving at the assigned location', function () {
    $mine = Location::factory()->create();
    $other = Location::factory()->create();

    $myTransfer = StockTransfer::factory()->inTransit()->create([
        'from_location_id' => $mine->id,
        'to_location_id' => $other->id,
    ]);
    $otherTransfer = StockTransfer::factory()->inTransit()->create([
        'from_location_id' => $other->id,
        'to_location_id' => Location::factory()->create()->id,
    ]);

    $this->actingAs(outletManagerUser($mine))
        ->get(route('stock-transfers.index'))
        ->assertOk()
        ->assertSee($myTransfer->reference_no)
        ->assertDontSee($otherTransfer->reference_no);
});

it('shows awaiting approval to the receiver and Delivered/Received after approval', function () {
    $from = Location::factory()->create();
    $to = Location::factory()->create();

    $transfer = StockTransfer::factory()->inTransit()->create([
        'from_location_id' => $from->id,
        'to_location_id' => $to->id,
    ]);

    $receiver = outletManagerUser($to);
    $sender = outletManagerUser($from);

    // While on the way, the receiver is asked to review it.
    expect($transfer->displayStatusFor($receiver)['label'])->toBe('Awaiting Approval')
        ->and($transfer->displayStatusFor($sender)['label'])->toBe('In Transit');

    $this->actingAs($receiver)
        ->patch(route('stock-transfers.approve', $transfer))
        ->assertRedirect(route('stock-transfers.index'));

    $transfer->refresh();

    // Once approved the receiver reads "Received" and the sender "Delivered".
    expect($transfer->status->value)->toBe('received')
        ->and($transfer->approved_by)->toBe($receiver->id)
        ->and($transfer->displayStatusFor($receiver)['label'])->toBe('Received')
        ->and($transfer->displayStatusFor($sender)['label'])->toBe('Delivered');
});

it('stops the sending side from approving its own transfer', function () {
    $from = Location::factory()->create();
    $to = Location::factory()->create();

    $transfer = StockTransfer::factory()->inTransit()->create([
        'from_location_id' => $from->id,
        'to_location_id' => $to->id,
    ]);

    $this->actingAs(outletManagerUser($from))
        ->patch(route('stock-transfers.approve', $transfer))
        ->assertForbidden();
});

it('shows accept and reject options to the receiving manager for a submitted request', function () {
    $from = Location::factory()->create();
    $to = Location::factory()->create();
    $unit = Unit::factory()->create(['quantity' => 50]);
    stockAtLocation($unit, 5, $from->id);

    $sender = outletManagerUser($from);
    $receiver = outletManagerUser($to);

    $this->actingAs($sender)
        ->post(route('stock-transfers.store'), [
            'transfer_date' => now()->format('Y-m-d\TH:i'),
            'reference_no' => null,
            'status' => 'draft',
            'from_location_id' => $from->id,
            'to_location_id' => $to->id,
            'shipping_charges' => 0,
            'additional_notes' => 'Please restock',
            'items' => [['unit_id' => $unit->id, 'quantity' => 5, 'unit_price' => 200.0]],
        ])
        ->assertRedirect(route('stock-transfers.index'));

    $transfer = StockTransfer::first();

    // The request reads as awaiting approval on the receiving side.
    expect($transfer->displayStatusFor($receiver)['label'])->toBe('Awaiting Approval')
        ->and($transfer->displayStatusFor($sender)['label'])->toBe('Pending');

    // The receiving manager is alerted so the request cannot be missed.
    expect($receiver->fresh()->notifications()->count())->toBe(1)
        ->and($receiver->fresh()->notifications()->first()->data['type'])->toBe('warning');

    $this->actingAs($receiver)
        ->get(route('stock-transfers.index'))
        ->assertOk()
        ->assertSee($transfer->reference_no)
        ->assertSee('Accept')
        ->assertSee('Reject');

    $this->actingAs($receiver)
        ->patch(route('stock-transfers.approve', $transfer))
        ->assertRedirect(route('stock-transfers.index'));

    expect($transfer->fresh()->status->value)->toBe('received')
        ->and($transfer->fresh()->approved_by)->toBe($receiver->id)
        ->and(collect($sender->fresh()->notifications)->pluck('data.type')->all())->toContain('success');
});

it('lets the receiving manager reject a submitted request', function () {
    $from = Location::factory()->create();
    $to = Location::factory()->create();
    $unit = Unit::factory()->create(['quantity' => 50]);
    stockAtLocation($unit, 5, $from->id);

    $sender = outletManagerUser($from);
    $receiver = outletManagerUser($to);

    $this->actingAs($sender)
        ->post(route('stock-transfers.store'), [
            'transfer_date' => now()->format('Y-m-d\TH:i'),
            'reference_no' => null,
            'status' => 'draft',
            'from_location_id' => $from->id,
            'to_location_id' => $to->id,
            'shipping_charges' => 0,
            'additional_notes' => null,
            'items' => [['unit_id' => $unit->id, 'quantity' => 5, 'unit_price' => 200.0]],
        ])
        ->assertRedirect(route('stock-transfers.index'));

    $transfer = StockTransfer::first();

    $this->actingAs($receiver)
        ->patch(route('stock-transfers.reject', $transfer))
        ->assertRedirect(route('stock-transfers.index'));

    expect($transfer->fresh()->status->value)->toBe('rejected')
        ->and((int) $unit->fresh()->quantity)->toBe(50)
        ->and(collect($sender->fresh()->notifications)->pluck('data.type')->all())->toContain('error');
});

it('scopes the return register and its approval to the assigned location', function () {
    $mine = Location::factory()->create();
    $other = Location::factory()->create();
    $unit = Unit::factory()->create(['quantity' => 50]);

    $myOrder = managerPurchase($mine, $unit);
    $otherOrder = managerPurchase($other, $unit);

    $myReturn = PurchaseReturn::factory()->forPurchase($myOrder)->create();
    $otherReturn = PurchaseReturn::factory()->forPurchase($otherOrder)->create();

    $manager = outletManagerUser($mine);

    $this->actingAs($manager)
        ->get(route('purchase-returns.index'))
        ->assertOk()
        ->assertSee($myReturn->reference_no)
        ->assertDontSee($otherReturn->reference_no);

    $this->actingAs($manager)
        ->patch(route('purchase-returns.approve', $otherReturn))
        ->assertForbidden();

    $this->actingAs($manager)
        ->patch(route('purchase-returns.approve', $myReturn))
        ->assertRedirect(route('purchase-returns.index'));

    expect($myReturn->fresh()->approval_status->value)->toBe('approved')
        ->and($unit->fresh()->quantity)->toBe(50);
});

it('lets an outlet manager record supplier payments against their own outlet invoices', function () {
    $mine = Location::factory()->create();

    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $order = PurchaseOrder::factory()->received()->create([
        'supplier_id' => $supplier->id,
        'location_id' => $mine->id,
    ]);
    $line = PurchaseOrderItem::factory()->create([
        'purchase_order_id' => $order->id,
        'quantity' => 1,
        'unit_price' => 5000,
        'subtotal' => 5000,
    ]);
    $invoice = SupplierInvoiceService::generate($supplier, $line->newCollection([$line]), now()->toDateString(), null, null);

    $account = Account::factory()->cash()->withBalance(9000)->create(['location_id' => $mine->id]);
    $manager = outletManagerUser($mine);

    $this->actingAs($manager)->post(route('supplier-payments.store'), [
        'supplier_id' => $supplier->id,
        'payment_date' => now()->toDateString(),
        'account_id' => $account->id,
        'allocations' => [$invoice->id => 3000],
    ])->assertRedirect();

    $payment = PurchasePayment::query()->first();

    // No self-approval theater: the manager's own payment is applied at once
    // and they are never asked to approve their own task.
    expect($payment)->not->toBeNull()
        ->and($payment->status)->toBe(ApprovalStatus::Approved)
        ->and((int) $payment->created_by)->toBe($manager->id)
        ->and((int) $payment->approved_by)->toBe($manager->id)
        ->and((float) $invoice->fresh()->paid_amount)->toBe(3000.0)
        ->and((float) $supplier->fresh()->purchase_due)->toBe(2000.0)
        ->and($manager->fresh()->notifications()->count())->toBe(0);
});

it('aligns Outlet Manager route access with sidebar visibility on Master Data, Suppliers, and HQ Finance', function () {
    $branch = Location::factory()->brandShop()->create(['name' => 'Outlet Beta']);
    $outletManager = User::factory()->create(['email_verified_at' => now(), 'status' => 'active', 'branch_id' => $branch->id]);
    $outletManager->assignRole('Outlet Manager');

    foreach ([
        'brands.index',
        'categories.index',
        'units.index',
        'suppliers.index',
        'cash-accounts.index',
        'bank-accounts.index',
        'transactions.index',
        'transaction-categories.index',
        'payment-methods.index',
    ] as $routeName) {
        $this->actingAs($outletManager)->get(route($routeName))->assertForbidden();
    }

    // Operational branch screens remain accessible
    $this->actingAs($outletManager)->get(route('account-transfers.index'))->assertOk();
    $this->actingAs($outletManager)->get(route('day-closings.index'))->assertOk();
    $this->actingAs($outletManager)->get(route('purchase-invoices.index'))->assertOk();
});
