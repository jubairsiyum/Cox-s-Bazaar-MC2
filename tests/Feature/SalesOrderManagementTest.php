<?php

declare(strict_types=1);

use App\Enums\AccountType;
use App\Http\Controllers\SalesOrderController;
use App\Models\Account;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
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
 * A sales order with one line item.
 */
function salesOrderWithItem(Unit $unit, int $quantity = 3, float $rate = 250.0, array $attributes = []): SalesOrder
{
    $locationId = $attributes['location_id'] ?? Location::factory()->create()->id;

    stockAtLocation($unit, $quantity, $locationId);

    $order = SalesOrder::factory()->create(array_merge([
        'customer_id' => Customer::factory()->create()->id,
        'location_id' => $locationId,
    ], $attributes));

    $order->items()->create([
        'unit_id' => $unit->id,
        'quantity' => $quantity,
        'unit_price' => $rate,
        'discount' => 0,
        'subtotal' => $quantity * $rate,
    ]);

    $order->update([
        'subtotal' => $quantity * $rate,
        'grand_total' => $quantity * $rate,
    ]);

    return $order->fresh();
}

/**
 * A minimal valid order payload for the given stock row. The customer is
 * created up front so the payload carries a consistent customer_id /
 * customer_name / mobile_no trio (the phone is the customer's own, so
 * the identity rules never flag it).
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function salesOrderPayload(Unit $unit, array $overrides = []): array
{
    $customer = Customer::factory()->create();
    $location = Location::factory()->create();

    stockAtLocation($unit, 3, $location->id);

    // Orders are always booked against the logged-in user's branch, so the
    // account that submits this payload must be assigned to this branch.
    actingAsBranchAdmin($location);

    return array_merge([
        'order_date' => now()->format('Y-m-d\TH:i'),
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'mobile_no' => $customer->mobile,
        'tax_rate' => 0,
        'note' => null,
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => 3, 'unit_price' => 250, 'discount' => 0],
        ],
    ], $overrides);
}

it('lists sales orders with a Create Order button', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $order = salesOrderWithItem($unit);

    $this->get(route('sales-orders.index'))
        ->assertOk()
        ->assertSee($order->order_no)
        ->assertSee('Create Order');
});

it('creates an order with computed totals and holds the invoice until the payment is confirmed', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);

    $this->post(route('sales-orders.store'), salesOrderPayload($unit, [
        'tax_rate' => 10,
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => 2, 'unit_price' => 500, 'discount' => 100],
        ],
    ]))->assertRedirect();

    $order = SalesOrder::first();

    expect($order)->not->toBeNull()
        ->and($order->order_no)->toStartWith('SO')
        ->and($order->status->value)->toBe('draft')
        ->and((float) $order->subtotal)->toBe(900.0)
        ->and((float) $order->tax_amount)->toBe(90.0)
        ->and((float) $order->grand_total)->toBe(990.0)
        ->and($order->items)->toHaveCount(1);

    // The order is only captured: no invoice exists and the stock is
    // untouched until the payment is confirmed.
    expect(SalesInvoice::count())->toBe(0)
        ->and($unit->fresh()->quantity)->toBe(50);
});

it('shows the confirm payment step on the order instead of a Create Invoice button', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);

    $this->post(route('sales-orders.store'), salesOrderPayload($unit));

    $order = SalesOrder::first();

    $this->get(route('sales-orders.show', $order))
        ->assertOk()
        ->assertSee('Confirm Payment &amp; Generate Invoice', false)
        ->assertDontSee('Create Invoice');

    $this->get(route('sales-orders.index'))
        ->assertOk()
        ->assertDontSee('Create Invoice');
});

it('voids the generated invoice and restores stock when a paid order is cancelled', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);

    $this->post(route('sales-orders.store'), salesOrderPayload($unit));

    $order = SalesOrder::first();

    expect($unit->fresh()->quantity)->toBe(50);

    $this->patch(route('sales-orders.confirm', $order), [
        'payment_method' => 'cash',
        'amount_received' => $order->grand_total,
    ])->assertRedirect(route('sales-orders.show', $order));

    $invoice = SalesInvoice::first();

    expect($unit->fresh()->quantity)->toBe(47);

    $this->patch(route('sales-orders.cancel', $order))
        ->assertRedirect(route('sales-orders.show', $order));

    $order->refresh();
    $invoice->refresh();

    expect($order->status->value)->toBe('cancelled')
        ->and($invoice->status->value)->toBe('voided')
        ->and($invoice->voided_at)->not->toBeNull()
        ->and((float) $invoice->due_amount)->toBe(0.0);

    expect($unit->fresh()->quantity)->toBe(50);

    // A cancelled order can no longer be edited or re-confirmed.
    $this->get(route('sales-orders.edit', $order))->assertRedirect(route('sales-orders.show', $order));
    $this->patch(route('sales-orders.confirm', $order), [
        'payment_method' => 'cash',
        'amount_received' => $order->grand_total,
    ])->assertSessionHas('error');
});

it('persists the order without touching stock when nothing is confirmed yet', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 1]);

    $this->post(route('sales-orders.store'), salesOrderPayload($unit, [
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => 5, 'unit_price' => 250, 'discount' => 0],
        ],
    ]))->assertRedirect();

    // Capturing the order posts nothing: the stock-out only happens when the
    // payment is confirmed and the invoice is generated.
    expect(SalesOrder::count())->toBe(1)
        ->and(SalesInvoice::count())->toBe(0)
        ->and($unit->fresh()->quantity)->toBe(1);
});

it('cancels a draft order that has no invoice', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $order = salesOrderWithItem($unit);

    $this->patch(route('sales-orders.cancel', $order))
        ->assertRedirect(route('sales-orders.show', $order));

    $order->refresh();

    expect($order->status->value)->toBe('cancelled')
        ->and(SalesInvoice::count())->toBe(0);

    // A cancelled order can no longer be edited or re-confirmed.
    $this->get(route('sales-orders.edit', $order))->assertRedirect(route('sales-orders.show', $order));
    $this->patch(route('sales-orders.confirm', $order), [
        'payment_method' => 'cash',
        'amount_received' => $order->grand_total,
    ])->assertSessionHas('error');
});

it('edits a draft order and recomputes the totals', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $order = salesOrderWithItem($unit);

    $this->patch(route('sales-orders.update', $order), salesOrderPayload($unit, [
        'customer_id' => $order->customer_id,
        'customer_name' => $order->customer->name,
        'mobile_no' => $order->customer->mobile,
        'location_id' => $order->location_id,
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => 5, 'unit_price' => 100, 'discount' => 50],
        ],
    ]))->assertRedirect(route('sales-orders.show', $order));

    $order->refresh();

    expect((float) $order->subtotal)->toBe(450.0)
        ->and((float) $order->grand_total)->toBe(450.0);
});

it('keeps the legacy order-to-invoice conversion for old draft orders', function () {
    // The manual conversion path (pre-filled from the order) is retained for
    // compatibility with legacy draft orders; new orders are invoiced when
    // their payment is confirmed.
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $order = salesOrderWithItem($unit, 3, 250.0);

    $this->get(route('sales-invoices.create', ['sales_order' => $order->id]))
        ->assertOk()
        ->assertSee('From Order '.$order->order_no)
        ->assertSee('Converted from Sales Order '.$order->order_no);
});

it('marks the order invoiced when its invoice is posted and confirmed again after a void', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $order = salesOrderWithItem($unit, 3, 250.0);

    $this->post(route('sales-invoices.store'), [
        'invoice_date' => now()->format('Y-m-d\TH:i'),
        'customer_id' => $order->customer_id,
        'sales_order_id' => $order->id,
        'location_id' => $order->location_id,
        'tax_rate' => 0,
        'paid_amount' => 0,
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => 3, 'unit_price' => 250, 'discount' => 0],
        ],
    ]);

    $invoice = SalesInvoice::first();

    expect($order->fresh()->status->value)->toBe('invoiced');

    $this->patch(route('sales-invoices.post', $invoice));
    $this->patch(route('sales-invoices.void', $invoice));

    expect($order->fresh()->status->value)->toBe('confirmed');

    // The invoiced order is protected from deletion.
    $this->post(route('sales-invoices.store'), [
        'invoice_date' => now()->format('Y-m-d\TH:i'),
        'customer_id' => $order->customer_id,
        'sales_order_id' => $order->id,
        'location_id' => $order->location_id,
        'items' => [['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 250, 'discount' => 0]],
    ]);

    $this->delete(route('sales-orders.destroy', $order->fresh()))
        ->assertSessionHas('error');
});

it('deletes a draft order', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $order = salesOrderWithItem($unit);

    $this->delete(route('sales-orders.destroy', $order))
        ->assertRedirect(route('sales-orders.index'));

    expect(SalesOrder::withTrashed()->find($order->id)->trashed())->toBeTrue();
});

it('validates the order payload', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);

    $this->post(route('sales-orders.store'), salesOrderPayload($unit, ['items' => []]))
        ->assertSessionHasErrors('items');

    $this->post(route('sales-orders.store'), salesOrderPayload($unit, [
        'customer_id' => 999999,
    ]))->assertSessionHasErrors('customer_id');

    expect(SalesOrder::count())->toBe(0);
});

it('scopes the order register to the assigned location', function () {
    $mine = Location::factory()->create();
    $other = Location::factory()->create();
    $unit = Unit::factory()->create(['quantity' => 50]);

    $myOrder = salesOrderWithItem($unit, 1, 100.0, ['location_id' => $mine->id]);
    $otherOrder = salesOrderWithItem($unit, 1, 100.0, ['location_id' => $other->id]);

    $manager = User::factory()->create(['email_verified_at' => now(), 'branch_id' => $mine->id]);
    $manager->assignRole('Outlet Manager');
    $manager->givePermissionTo('sales-orders.manage');

    $this->actingAs($manager)
        ->get(route('sales-orders.index'))
        ->assertOk()
        ->assertSee($myOrder->order_no)
        ->assertDontSee($otherOrder->order_no);

    $this->actingAs($manager)
        ->get(route('sales-orders.show', $otherOrder))
        ->assertForbidden();
});

it('searches units by product name for the order item picker', function () {
    actingAsBranchAdmin();

    $unit = Unit::factory()->create([
        'quantity' => 50,
        'product_id' => Product::factory()->create([
            'name' => 'Samsung Nebula X1 Cover',
            'storage' => null,
            'color' => null,
        ])->id,
    ]);
    Unit::factory()->create(['quantity' => 10]);

    $this->get(route('sales-orders.search-units', ['search' => 'Nebula X1']))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'units')
        ->assertJsonPath('units.0.id', (int) $unit->id)
        ->assertJsonPath('units.0.display_name', 'Samsung Nebula X1 Cover');
});

it('searches units by barcode for the order item picker', function () {
    actingAsBranchAdmin();

    $unit = Unit::factory()->create([
        'quantity' => 25,
        'product_id' => Product::factory()->create([
            'name' => 'Aurora Bluetooth Speaker',
            'storage' => null,
            'color' => null,
            'barcode' => '889912345678',
        ])->id,
    ]);
    Unit::factory()->create(['quantity' => 10]);

    $this->get(route('sales-orders.search-units', ['search' => '889912345678']))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'units')
        ->assertJsonPath('units.0.id', (int) $unit->id)
        ->assertJsonPath('units.0.barcode', '889912345678');
});

it('searches units by product code and model for the order item picker', function () {
    actingAsBranchAdmin();

    $unit = Unit::factory()->create([
        'quantity' => 25,
        'product_id' => Product::factory()->create([
            'name' => 'Orion Smart Watch',
            'storage' => null,
            'color' => null,
            'product_id' => 'PRD-7788',
            'model' => 'OSW-2000',
        ])->id,
    ]);

    $this->get(route('sales-orders.search-units', ['search' => 'PRD-7788']))
        ->assertOk()
        ->assertJsonCount(1, 'units')
        ->assertJsonPath('units.0.id', (int) $unit->id);

    $this->get(route('sales-orders.search-units', ['search' => 'OSW-2000']))
        ->assertOk()
        ->assertJsonCount(1, 'units')
        ->assertJsonPath('units.0.id', (int) $unit->id);
});

it('lists the in-stock products in the picker when no search term is given', function () {
    actingAsBranchAdmin();

    Unit::factory()->count(3)->create(['quantity' => 10]);
    Unit::factory()->create(['quantity' => 0]);

    // An out-of-stock product cannot be sold, so it is never offered.
    $this->get(route('sales-orders.search-units'))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(3, 'units');
});

it('restricts the order item picker to products stocked at the logged-in branch', function () {
    $branchA = Location::factory()->brandShop()->create(['name' => 'Branch A']);
    $branchB = Location::factory()->brandShop()->create(['name' => 'Branch B']);
    $admin = actingAsBranchAdmin($branchA);

    // A new stock row opens at the acting user's branch, so the headphone is
    // Branch A's. The power bank is moved over to Branch B.
    $stockedHere = Unit::factory()->create([
        'quantity' => 5,
        'product_id' => Product::factory()->create(['name' => 'Zephyr Headphones', 'storage' => null, 'color' => null])->id,
    ]);
    $stockedElsewhere = Unit::factory()->create([
        'quantity' => 7,
        'product_id' => Product::factory()->create(['name' => 'Volt Power Bank', 'storage' => null, 'color' => null])->id,
    ]);

    StockService::transferBetweenLocations($stockedElsewhere, 7, $branchA->id, $branchB->id);

    $this->actingAs($admin)->get(route('sales-orders.search-units', ['search' => 'Zephyr']))
        ->assertOk()
        ->assertJsonCount(1, 'units')
        ->assertJsonPath('units.0.id', (int) $stockedHere->id)
        ->assertJsonPath('units.0.quantity', 5);

    // A product only present at another branch is not offered at all.
    $this->actingAs($admin)->get(route('sales-orders.search-units', ['search' => 'Volt']))
        ->assertOk()
        ->assertJsonCount(0, 'units');
});

it('offers no products when the logged-in user has no branch', function () {
    actingAsSuperAdmin();

    Unit::factory()->create(['quantity' => 10]);

    $this->get(route('sales-orders.search-units'))
        ->assertOk()
        ->assertJsonCount(0, 'units');

    $this->get(route('sales-orders.available-products'))
        ->assertOk()
        ->assertJsonPath('location', null)
        ->assertJsonCount(0, 'units');

    $this->get(route('sales-orders.create'))
        ->assertOk()
        ->assertSee('No branch is assigned to your account.');
});

it('lists the branch available products under the order search bar', function () {
    $branch = Location::factory()->brandShop()->create(['name' => 'Cox Bazaar Counter']);
    actingAsBranchAdmin($branch);

    // A stock row created by this branch's user opens at this branch.
    $sellable = Unit::factory()->create([
        'quantity' => 6,
        'product_id' => Product::factory()->create(['name' => 'Available Phone', 'storage' => null, 'color' => null])->id,
    ]);

    $this->get(route('sales-orders.available-products'))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('location.name', 'Cox Bazaar Counter')
        ->assertJsonCount(1, 'units')
        ->assertJsonPath('units.0.id', (int) $sellable->id)
        ->assertJsonPath('units.0.quantity', 6);
});

it('rejects creating an order when the user is not assigned to a branch', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);

    $this->post(route('sales-orders.store'), [
        'order_date' => now()->format('Y-m-d\TH:i'),
        'customer_name' => 'Walk-In Buyer',
        'mobile_no' => '01711000111',
        'tax_rate' => 0,
        'note' => null,
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 100, 'discount' => 0],
        ],
    ])->assertSessionHas('error');

    expect(SalesOrder::query()->count())->toBe(0);
});

it('filters the sales order register by the outlet location', function () {
    actingAsSuperAdmin();

    $branchA = Location::factory()->create(['name' => 'Branch A']);
    $branchB = Location::factory()->create(['name' => 'Branch B']);
    $unit = Unit::factory()->create(['quantity' => 50]);

    $orderAtA = salesOrderWithItem($unit, 1, 100.0, ['location_id' => $branchA->id]);
    $orderAtB = salesOrderWithItem($unit, 1, 100.0, ['location_id' => $branchB->id]);

    $this->get(route('sales-orders.index', ['location_id' => $branchA->id]))
        ->assertOk()
        ->assertSee($orderAtA->order_no)
        ->assertDontSee($orderAtB->order_no);
});

it('lists the outlet locations in the sales order branch filter', function () {
    actingAsSuperAdmin();

    Location::factory()->create(['name' => 'Bandarban Outlet']);

    $this->get(route('sales-orders.index'))
        ->assertOk()
        ->assertSee('name="location_id"', false)
        ->assertDontSee('name="branch_id"', false)
        ->assertSee('>Bandarban Outlet</option>', false);
});

it('offers the stock a warehouse branch holds', function () {
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $admin = actingAsBranchAdmin($warehouse);

    $held = Unit::factory()->create([
        'quantity' => 4,
        'product_id' => Product::factory()->create(['name' => 'Held Stock Item', 'storage' => null, 'color' => null])->id,
    ]);

    // Nothing is in stock, so nothing can be offered.
    Unit::factory()->create([
        'quantity' => 0,
        'product_id' => Product::factory()->create(['name' => 'Empty Stock Item', 'storage' => null, 'color' => null])->id,
    ]);

    $this->actingAs($admin)->get(route('sales-orders.search-units'))
        ->assertOk()
        ->assertJsonCount(1, 'units')
        ->assertJsonPath('units.0.id', (int) $held->id)
        ->assertJsonPath('units.0.quantity', 4);
});

it('does not expose central-pool opening stock to a secondary warehouse branch in sales orders', function () {
    $mainWarehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $secondaryWarehouse = Location::factory()->warehouse()->create(['name' => 'Secondary Warehouse']);
    $otherBranch = Location::factory()->brandShop()->create(['name' => 'Other Outlet']);

    // Both rows open as the Main Warehouse's own stock; one is then transferred
    // to the other outlet, the other stays with the Main Warehouse.
    $mainAdmin = actingAsBranchAdmin($mainWarehouse);

    $centralOnly = Unit::factory()->create([
        'quantity' => 8,
        'product_id' => Product::factory()->create(['name' => 'Central Only Item', 'storage' => null, 'color' => null])->id,
    ]);

    $seededAtOther = Unit::factory()->create(['quantity' => 5]);
    StockService::transferBetweenLocations($seededAtOther, 5, $mainWarehouse->id, $otherBranch->id);

    // The Main Warehouse holds its own stock, but never the outlet's.
    $this->actingAs($mainAdmin)->get(route('sales-orders.search-units'))
        ->assertOk()
        ->assertJsonCount(1, 'units')
        ->assertJsonPath('units.0.id', (int) $centralOnly->id);

    // A secondary warehouse holds neither.
    $secondaryAdmin = actingAsBranchAdmin($secondaryWarehouse);

    $this->actingAs($secondaryAdmin)->get(route('sales-orders.search-units'))
        ->assertOk()
        ->assertJsonCount(0, 'units');

    expect(SalesOrderController::resolveLocationStock($centralOnly, $mainWarehouse->id))->toBe(8)
        ->and(SalesOrderController::resolveLocationStock($centralOnly, $secondaryWarehouse->id))->toBe(0)
        ->and(SalesOrderController::resolveLocationStock($seededAtOther, $otherBranch->id))->toBe(5)
        ->and(SalesOrderController::resolveLocationStock($seededAtOther, $mainWarehouse->id))->toBe(0);
});

it('returns the stock of the requested units at the logged-in branch', function () {
    $branch = Location::factory()->brandShop()->create(['name' => 'Branch X']);
    $other = Location::factory()->brandShop()->create(['name' => 'Branch Y']);
    $admin = actingAsBranchAdmin($branch);

    $stocked = Unit::factory()->create(['quantity' => 6]);
    $elsewhere = Unit::factory()->create(['quantity' => 9]);

    StockService::transferBetweenLocations($elsewhere, 9, $branch->id, $other->id);

    $this->actingAs($admin)->get(route('sales-orders.search-units', [
        'unit_ids' => [$stocked->id, $elsewhere->id],
    ]))
        ->assertOk()
        ->assertJsonCount(1, 'units')
        ->assertJsonPath('units.0.id', (int) $stocked->id)
        ->assertJsonPath('units.0.quantity', 6);
});

it('renders the product search field on the create and edit forms', function () {
    actingAsBranchAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $this->get(route('sales-orders.create'))
        ->assertOk()
        ->assertSee('Search product or scan barcode')
        ->assertSee('Available Products')
        ->assertSee('/search-units', false);

    $order = salesOrderWithItem($unit);

    $this->get(route('sales-orders.edit', $order))
        ->assertOk()
        ->assertSee('Search product or scan barcode')
        ->assertSee('Available Products')
        ->assertSee('/search-units', false);
});

it('filters sales orders by product name search, status, branch, and date range', function () {
    actingAsSuperAdmin();

    $branchA = Location::factory()->brandShop()->create();
    $branchB = Location::factory()->brandShop()->create();
    $galaxy = Unit::factory()->create(['quantity' => 50]);
    $galaxy->product->update(['name' => 'Galaxy Filter Pro']);
    $pixel = Unit::factory()->create(['quantity' => 50]);
    $pixel->product->update(['name' => 'Pixel Filter Lite']);

    $orderA = salesOrderWithItem($galaxy, 1, 500.0, [
        'location_id' => $branchA->id,
        'status' => 'confirmed',
        'order_date' => '2026-11-22 14:30:00',
    ]);
    $orderB = salesOrderWithItem($pixel, 1, 300.0, [
        'location_id' => $branchB->id,
        'status' => 'draft',
        'order_date' => '2026-11-10 09:00:00',
    ]);

    $this->get(route('sales-orders.index', ['search' => 'Galaxy Filter Pro']))
        ->assertOk()
        ->assertSee($orderA->order_no)
        ->assertDontSee($orderB->order_no);

    $this->get(route('sales-orders.index', ['location_id' => $branchB->id, 'status' => 'draft']))
        ->assertOk()
        ->assertSee($orderB->order_no)
        ->assertDontSee($orderA->order_no);

    $this->get(route('sales-orders.index', ['date_from' => '2026-11-22', 'date_to' => '2026-11-22']))
        ->assertOk()
        ->assertSee($orderA->order_no)
        ->assertDontSee($orderB->order_no);
});

it('credits branch cash till once on order confirmation and reverses the exact amount when cancelled', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $this->post(route('sales-orders.store'), salesOrderPayload($unit));
    $order = SalesOrder::firstOrFail();

    $this->patch(route('sales-orders.confirm', $order), [
        'payment_method' => 'cash',
        'amount_received' => $order->grand_total,
    ])->assertRedirect(route('sales-orders.show', $order));

    $cashTill = Account::query()
        ->where('location_id', $order->location_id)
        ->where('type', AccountType::Cash)
        ->first();

    expect($cashTill)->not->toBeNull()
        ->and((float) $cashTill->current_balance)->toBe((float) $order->grand_total);

    $this->patch(route('sales-orders.cancel', $order))
        ->assertRedirect(route('sales-orders.show', $order));

    expect((float) $cashTill->fresh()->current_balance)->toBe(0.0)
        ->and($unit->fresh()->quantity)->toBe(50);

    $this->get(route('sales-orders.index'))
        ->assertOk()
        ->assertViewHas('totals', fn (array $totals): bool => $totals['cancelled'] === 1
            && $totals['grand_total'] === 0.0);
});

it('requires payment method and exact full amount when confirm_and_invoice is enabled on store', function () {
    $branch = Location::factory()->brandShop()->create();
    $manager = User::factory()->create(['email_verified_at' => now(), 'branch_id' => $branch->id]);
    $manager->assignRole('Outlet Manager');
    $manager->givePermissionTo('sales-orders.manage');

    $customer = Customer::factory()->create();
    $unit = Unit::factory()->create(['quantity' => 10]);
    stockAtLocation($unit, 10, $branch->id);

    $this->actingAs($manager);

    $payload = [
        'order_date' => now()->format('Y-m-d\TH:i'),
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'mobile_no' => $customer->mobile,
        'tax_rate' => 0,
        'note' => null,
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => 2, 'unit_price' => 250, 'discount' => 0],
        ],
        'confirm_and_invoice' => '1',
    ];

    $this->post(route('sales-orders.store'), $payload)
        ->assertSessionHasErrors('payment_method');

    $this->post(route('sales-orders.store'), array_merge($payload, [
        'payment_method' => 'cash',
        'amount_received' => 100,
    ]))->assertSessionHasErrors('amount_received');

    expect(SalesOrder::count())->toBe(0)
        ->and(SalesInvoice::count())->toBe(0);
});

it('creates a paid invoiced sales order and redirects straight to the posted invoice when confirm_and_invoice is confirmed', function () {
    $branch = Location::factory()->brandShop()->create();
    $manager = User::factory()->create(['email_verified_at' => now(), 'branch_id' => $branch->id]);
    $manager->assignRole('Outlet Manager');
    $manager->givePermissionTo('sales-orders.manage');

    $customer = Customer::factory()->create();
    $unit = Unit::factory()->create(['quantity' => 10]);
    stockAtLocation($unit, 10, $branch->id);

    $this->actingAs($manager);

    $response = $this->post(route('sales-orders.store'), [
        'order_date' => now()->format('Y-m-d\TH:i'),
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'mobile_no' => $customer->mobile,
        'tax_rate' => 0,
        'note' => null,
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => 2, 'unit_price' => 250, 'discount' => 0],
        ],
        'confirm_and_invoice' => '1',
        'payment_method' => 'cash',
        'amount_received' => 500,
    ]);

    $order = SalesOrder::firstOrFail();
    $invoice = SalesInvoice::firstOrFail();

    $response->assertRedirect(route('sales-invoices.show', $invoice))
        ->assertSessionHas('success');

    expect($order->status->value)->toBe('invoiced')
        ->and($order->payment_method)->toBe('cash')
        ->and($order->paid_at)->not->toBeNull()
        ->and((float) $order->grand_total)->toBe(500.0)
        ->and($invoice->sales_order_id)->toBe($order->id)
        ->and($invoice->location_id)->toBe($branch->id)
        ->and($invoice->status->value)->toBe('posted')
        ->and($invoice->payment_status->value)->toBe('paid')
        ->and((float) $invoice->paid_amount)->toBe(500.0)
        ->and(StockService::availableAt($unit, $branch->id))->toBe(8);
});

it('stamps opening stock directly onto Main Warehouse, keeps it hidden from brand shops until transferred, and confirms branch orders cleanly', function () {
    $warehouse = Location::factory()->warehouse()->create(['name' => Location::MAIN_WAREHOUSE_NAME]);
    $realme = Location::factory()->brandShop()->create(['name' => 'Realme Store']);
    $tecno = Location::factory()->brandShop()->create(['name' => 'Tecno Store']);

    // Product added by Super Admin lands directly at Main Warehouse (no separate central pool).
    actingAsSuperAdmin();
    $warehouseUnit = Unit::factory()->create(['quantity' => 5]);

    expect(StockService::availableAt($warehouseUnit, $warehouse->id))->toBe(5)
        ->and(StockService::availableAt($warehouseUnit, null))->toBe(0);

    $realmeManager = User::factory()->create(['email_verified_at' => now(), 'branch_id' => $realme->id]);
    $realmeManager->assignRole('Outlet Manager');
    $realmeManager->givePermissionTo('sales-orders.manage');

    $tecnoManager = User::factory()->create(['email_verified_at' => now(), 'branch_id' => $tecno->id]);
    $tecnoManager->assignRole('Outlet Manager');
    $tecnoManager->givePermissionTo('sales-orders.manage');

    // Brand shops must see zero products before any transfer lands at their branch.
    $this->actingAs($realmeManager)
        ->getJson(route('sales-orders.available-products'))
        ->assertOk()
        ->assertJsonCount(0, 'units');

    $this->actingAs($tecnoManager)
        ->getJson(route('sales-orders.available-products'))
        ->assertOk()
        ->assertJsonCount(0, 'units');

    expect(SalesOrderController::resolveLocationStock($warehouseUnit, $realme->id))->toBe(0)
        ->and(SalesOrderController::resolveLocationStock($warehouseUnit, $warehouse->id))->toBe(5);

    // Transfer 2 units from Main Warehouse to Realme Store.
    StockService::transferBetweenLocations($warehouseUnit, 2, $warehouse->id, $realme->id);

    // Now Realme Store sees 2 units available and Tecno Store still sees 0.
    $this->actingAs($realmeManager)
        ->getJson(route('sales-orders.available-products'))
        ->assertOk()
        ->assertJsonCount(1, 'units')
        ->assertJsonPath('units.0.id', (int) $warehouseUnit->id)
        ->assertJsonPath('units.0.quantity', 2);

    $this->actingAs($tecnoManager)
        ->getJson(route('sales-orders.available-products'))
        ->assertOk()
        ->assertJsonCount(0, 'units');

    // Confirming the listed quantity at Realme Store succeeds without insufficient stock.
    $customer = Customer::factory()->create();
    $this->actingAs($realmeManager)->post(route('sales-orders.store'), [
        'order_date' => now()->format('Y-m-d\TH:i'),
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'mobile_no' => $customer->mobile,
        'tax_rate' => 0,
        'items' => [
            ['unit_id' => $warehouseUnit->id, 'quantity' => 2, 'unit_price' => 300, 'discount' => 0],
        ],
        'confirm_and_invoice' => '1',
        'payment_method' => 'cash',
        'amount_received' => 600,
    ])->assertRedirect();

    expect(StockService::availableForLocation($warehouseUnit, $realme->id))->toBe(0)
        ->and(StockService::availableForLocation($warehouseUnit, $warehouse->id))->toBe(3);
});
