<?php

declare(strict_types=1);

use App\Enums\AccountType;
use App\Enums\ProductUnitStatus;
use App\Models\Account;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\SalesOrder;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

it('looks up an in-stock IMEI at the branch for sales order scanning', function () {
    $location = Location::factory()->create();
    $user = User::factory()->create(['branch_id' => $location->id]);
    $user->assignRole('Super Admin');

    $product = Product::factory()->create(['sale_price' => 18500]);
    $unit = Unit::factory()->create(['product_id' => $product->id, 'quantity' => 5]);
    stockAtLocation($unit, 5, $location->id);

    $pu = ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => $location->id,
        'imei_1' => '351234567890101',
        'imei_2' => '351234567890102',
        'status' => ProductUnitStatus::InStock,
    ]);

    $this->actingAs($user)
        ->getJson(route('sales-orders.lookup-imei', ['imei' => '351234567890101', 'location_id' => $location->id]))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('product_unit.id', $pu->id)
        ->assertJsonPath('product_unit.imei_1', '351234567890101')
        ->assertJsonPath('unit.id', $unit->id)
        ->assertJsonPath('unit.quantity', 5);
});

it('rejects already sold or other-branch IMEIs on sales order lookup', function () {
    $branchA = Location::factory()->create();
    $branchB = Location::factory()->create();
    $user = User::factory()->create(['branch_id' => $branchA->id]);
    $user->assignRole('Super Admin');

    $product = Product::factory()->create();
    $unit = Unit::factory()->create(['product_id' => $product->id, 'quantity' => 2]);
    stockAtLocation($unit, 2, $branchA->id);

    ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => $branchA->id,
        'imei_1' => '359999000000001',
        'status' => ProductUnitStatus::Sold,
    ]);

    ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => $branchB->id,
        'imei_1' => '359999000000002',
        'status' => ProductUnitStatus::InStock,
    ]);

    $this->actingAs($user)
        ->getJson(route('sales-orders.lookup-imei', ['imei' => '359999000000001', 'location_id' => $branchA->id]))
        ->assertStatus(422)
        ->assertJsonPath('success', false);

    $this->actingAs($user)
        ->getJson(route('sales-orders.lookup-imei', ['imei' => '359999000000002', 'location_id' => $branchA->id]))
        ->assertStatus(422)
        ->assertJsonPath('success', false);
});

it('stocks out the exact scanned IMEIs when confirming a sales order', function () {
    $location = Location::factory()->create();
    $user = User::factory()->create(['branch_id' => $location->id]);
    $user->assignRole('Super Admin');
    Account::factory()->create(['type' => AccountType::Cash]);

    $customer = Customer::factory()->create();
    $product = Product::factory()->create(['sale_price' => 15000]);
    $unit = Unit::factory()->create(['product_id' => $product->id, 'quantity' => 5]);
    stockAtLocation($unit, 5, $location->id);

    $units = collect(range(1, 5))->map(fn (int $i) => ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => $location->id,
        'imei_1' => '35000000000000'.$i,
        'status' => ProductUnitStatus::InStock,
    ]));

    $selectedIds = [$units[1]->id, $units[3]->id, $units[4]->id];

    $this->actingAs($user)
        ->post(route('sales-orders.store'), [
            'order_date' => now()->format('Y-m-d H:i:s'),
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'mobile_no' => $customer->mobile,
            'location_id' => $location->id,
            'tax_rate' => 0,
            'confirm_and_invoice' => 1,
            'payment_method' => 'cash',
            'amount_received' => 45000,
            'items' => [
                [
                    'unit_id' => $unit->id,
                    'product_unit_ids' => $selectedIds,
                    'quantity' => 3,
                    'unit_price' => 15000,
                    'discount' => 0,
                ],
            ],
        ])
        ->assertRedirect();

    $order = SalesOrder::query()->latest('id')->firstOrFail();
    expect($order->items()->first()->product_unit_ids)->toBe($selectedIds);

    foreach ($units as $idx => $pu) {
        $pu->refresh();
        if (in_array($pu->id, $selectedIds, true)) {
            expect($pu->status)->toBe(ProductUnitStatus::Sold);
        } else {
            expect($pu->status)->toBe(ProductUnitStatus::InStock);
        }
    }
});

it('applies cart_discount from the confirm modal to the sales order and generated invoice', function () {
    $location = Location::factory()->create();
    $user = User::factory()->create(['branch_id' => $location->id]);
    $user->assignRole('Super Admin');
    Account::factory()->create(['type' => AccountType::Cash]);

    $customer = Customer::factory()->create();
    $product = Product::factory()->create(['sale_price' => 10000]);
    $unit = Unit::factory()->create(['product_id' => $product->id, 'quantity' => 3]);
    stockAtLocation($unit, 3, $location->id);

    $this->actingAs($user)
        ->post(route('sales-orders.store'), [
            'order_date' => now()->format('Y-m-d H:i:s'),
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'mobile_no' => $customer->mobile,
            'location_id' => $location->id,
            'tax_rate' => 0,
            'cart_discount' => 1500,
            'confirm_and_invoice' => 1,
            'payment_method' => 'cash',
            'amount_received' => 18500,
            'items' => [
                [
                    'unit_id' => $unit->id,
                    'quantity' => 2,
                    'unit_price' => 10000,
                    'discount' => 0,
                ],
            ],
        ])
        ->assertRedirect();

    $order = SalesOrder::query()->with('invoices')->latest('id')->firstOrFail();
    expect((float) $order->subtotal)->toBe(20000.0)
        ->and((float) $order->cart_discount)->toBe(1500.0)
        ->and((float) $order->discount_amount)->toBe(1500.0)
        ->and((float) $order->grand_total)->toBe(18500.0);

    $invoice = $order->invoices->firstOrFail();
    expect((float) $invoice->cart_discount)->toBe(1500.0)
        ->and((float) $invoice->grand_total)->toBe(18500.0)
        ->and((float) $invoice->paid_amount)->toBe(18500.0);
});

it('supports due sales and accumulates unpaid due across multiple invoices for a retailer', function () {
    $location = Location::factory()->create();
    $user = User::factory()->create(['branch_id' => $location->id]);
    $user->assignRole('Super Admin');
    $cashAccount = Account::factory()->create(['type' => AccountType::Cash, 'location_id' => $location->id, 'current_balance' => 0]);

    $customer = Customer::factory()->create();
    $product = Product::factory()->create(['sale_price' => 10000]);
    $unit = Unit::factory()->create(['product_id' => $product->id, 'quantity' => 10]);
    stockAtLocation($unit, 10, $location->id);

    // 1. First order on full Due (0 paid now)
    $this->actingAs($user)
        ->post(route('sales-orders.store'), [
            'order_date' => now()->format('Y-m-d H:i:s'),
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'mobile_no' => $customer->mobile,
            'location_id' => $location->id,
            'tax_rate' => 0,
            'confirm_and_invoice' => 1,
            'payment_method' => 'due',
            'amount_received' => 0,
            'items' => [
                ['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 10000, 'discount' => 0],
            ],
        ])
        ->assertRedirect();

    $firstInvoice = $customer->salesInvoices()->orderBy('id')->firstOrFail();
    expect((float) $firstInvoice->paid_amount)->toBe(0.0)
        ->and((float) $firstInvoice->due_amount)->toBe(10000.0)
        ->and($firstInvoice->payment_status->value)->toBe('due')
        ->and((float) $cashAccount->fresh()->current_balance)->toBe(0.0);

    // 2. Second order on Due with partial down payment before clearing first due
    $this->actingAs($user)
        ->post(route('sales-orders.store'), [
            'order_date' => now()->format('Y-m-d H:i:s'),
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'mobile_no' => $customer->mobile,
            'location_id' => $location->id,
            'tax_rate' => 0,
            'confirm_and_invoice' => 1,
            'payment_method' => 'due',
            'amount_received' => 4000,
            'items' => [
                ['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 15000, 'discount' => 0],
            ],
        ])
        ->assertRedirect();

    $secondInvoice = $customer->salesInvoices()->orderByDesc('id')->firstOrFail();
    expect((float) $secondInvoice->paid_amount)->toBe(4000.0)
        ->and((float) $secondInvoice->due_amount)->toBe(11000.0)
        ->and($secondInvoice->payment_status->value)->toBe('partial')
        ->and((float) $cashAccount->fresh()->current_balance)->toBe(4000.0)
        ->and((float) $customer->salesInvoices()->sum('due_amount'))->toBe(21000.0);
});

it('settles previous due together with a new sales order and exposes customer-collections routes', function () {
    $location = Location::factory()->create();
    $user = User::factory()->create(['branch_id' => $location->id]);
    $user->assignRole('Super Admin');
    $cashAccount = Account::factory()->create(['type' => AccountType::Cash, 'location_id' => $location->id, 'current_balance' => 0]);

    $customer = Customer::factory()->create();
    $product = Product::factory()->create(['sale_price' => 15000]);
    $unit = Unit::factory()->create(['product_id' => $product->id, 'quantity' => 5]);
    stockAtLocation($unit, 5, $location->id);

    // 1. Create an initial Due sale of 10,000
    $this->actingAs($user)
        ->post(route('sales-orders.store'), [
            'order_date' => now()->format('Y-m-d H:i:s'),
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'mobile_no' => $customer->mobile,
            'location_id' => $location->id,
            'tax_rate' => 0,
            'confirm_and_invoice' => 1,
            'payment_method' => 'due',
            'amount_received' => 0,
            'items' => [
                ['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 10000, 'discount' => 0],
            ],
        ])
        ->assertRedirect();

    $oldInvoice = $customer->salesInvoices()->firstOrFail();
    expect((float) $oldInvoice->due_amount)->toBe(10000.0);

    // 2. Customer buys another phone for 15,000 and pays 25,000 to settle previous 10,000 due too
    $this->actingAs($user)
        ->post(route('sales-orders.store'), [
            'order_date' => now()->format('Y-m-d H:i:s'),
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'mobile_no' => $customer->mobile,
            'location_id' => $location->id,
            'tax_rate' => 0,
            'confirm_and_invoice' => 1,
            'payment_method' => 'cash',
            'previous_due_paid' => 10000,
            'amount_received' => 25000,
            'items' => [
                ['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 15000, 'discount' => 0],
            ],
        ])
        ->assertRedirect();

    $oldInvoice->refresh();
    $newInvoice = $customer->salesInvoices()->orderByDesc('id')->firstOrFail();

    expect((float) $oldInvoice->due_amount)->toBe(0.0)
        ->and($oldInvoice->payment_status->value)->toBe('paid')
        ->and((float) $newInvoice->due_amount)->toBe(0.0)
        ->and($newInvoice->payment_status->value)->toBe('paid')
        ->and((float) $customer->salesInvoices()->sum('due_amount'))->toBe(0.0)
        ->and((float) $cashAccount->fresh()->current_balance)->toBe(25000.0);

    // 3. Verify the collections hub and payment form are accessible
    $this->actingAs($user)->followingRedirects()->get(route('customer-collections.index'))->assertOk();
    $this->actingAs($user)->get(route('customer-collections.create', ['customer' => $customer->id]))->assertOk();
});
