<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Services\SupplierInvoiceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * A received product line of a supplier at the given location, not yet invoiced.
 */
function methodWiringReceiptLine(Supplier $supplier, Location $location): PurchaseOrderItem
{
    $order = PurchaseOrder::factory()->received()->create([
        'supplier_id' => $supplier->id,
        'location_id' => $location->id,
    ]);

    return PurchaseOrderItem::factory()->create([
        'purchase_order_id' => $order->id,
        'quantity' => 1,
        'unit_price' => 5000,
        'subtotal' => 5000,
    ]);
}

/**
 * A supplier invoice of 5,000 at the given location with nothing paid yet.
 */
function methodWiringInvoice(Location $location): SupplierInvoice
{
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $line = methodWiringReceiptLine($supplier, $location);

    return SupplierInvoiceService::generate($supplier, $line->newCollection([$line]), now()->toDateString(), null, null);
}

it('wires the supplier-payments and supplier-dues method dropdowns to the reference list', function () {
    actingAsSuperAdmin();

    PaymentMethod::factory()->create(['name' => 'HandCash']);

    $invoice = methodWiringInvoice(Location::factory()->create());

    $this->get(route('supplier-payments.create', ['supplier_id' => $invoice->supplier_id]))
        ->assertOk()
        ->assertSee('HandCash');

    $this->get(route('supplier-dues.create'))
        ->assertOk()
        ->assertSee('HandCash');
});

it('validates supplier-payment and supplier-dues methods against the active reference rows', function () {
    actingAsSuperAdmin();

    PaymentMethod::factory()->create(['name' => 'HandCash']);
    PaymentMethod::factory()->inactive()->create(['name' => 'OldWay']);

    $location = Location::factory()->create();
    $invoice = methodWiringInvoice($location);
    $account = Account::factory()->cash()->withBalance(5000)->create();

    // Unknown and inactive methods are rejected on both screens…
    $this->post(route('supplier-payments.store'), [
        'supplier_id' => $invoice->supplier_id,
        'payment_date' => now()->toDateString(),
        'account_id' => $account->id,
        'method' => 'Mystery',
        'allocations' => [$invoice->id => '100'],
    ])->assertSessionHasErrors('method');

    $this->post(route('supplier-payments.store'), [
        'supplier_id' => $invoice->supplier_id,
        'payment_date' => now()->toDateString(),
        'account_id' => $account->id,
        'method' => 'OldWay',
        'allocations' => [$invoice->id => '100'],
    ])->assertSessionHasErrors('method');

    $line = methodWiringReceiptLine(Supplier::query()->findOrFail($invoice->supplier_id), $location);

    $this->post(route('supplier-dues.store'), [
        'supplier_id' => $invoice->supplier_id,
        'invoice_date' => now()->toDateString(),
        'item_ids' => [$line->id],
        'paid_amount' => '100',
        'account_id' => $account->id,
        'method' => 'OldWay',
    ])->assertSessionHasErrors('method');

    // …while active names go through and are stored as the chosen name.
    $this->post(route('supplier-payments.store'), [
        'supplier_id' => $invoice->supplier_id,
        'payment_date' => now()->toDateString(),
        'account_id' => $account->id,
        'method' => 'HandCash',
        'allocations' => [$invoice->id => '100'],
    ])->assertRedirect();

    expect(PurchasePayment::query()->firstOrFail()->method)->toBe('HandCash');
});

it('keeps legacy enum values valid alongside the reference names', function () {
    actingAsSuperAdmin();

    PaymentMethod::factory()->create(['name' => 'HandCash']);

    $invoice = methodWiringInvoice(Location::factory()->create());
    $account = Account::factory()->cash()->withBalance(5000)->create();

    $this->post(route('supplier-payments.store'), [
        'supplier_id' => $invoice->supplier_id,
        'payment_date' => now()->toDateString(),
        'account_id' => $account->id,
        'method' => 'cash',
        'allocations' => [$invoice->id => '100'],
    ])->assertRedirect();

    expect(PurchasePayment::query()->firstOrFail()->method)->toBe('cash');
});

it('keeps supplier payment methods free text while nothing is configured', function () {
    actingAsSuperAdmin();

    $invoice = methodWiringInvoice(Location::factory()->create());
    $account = Account::factory()->cash()->withBalance(5000)->create();

    $this->post(route('supplier-payments.store'), [
        'supplier_id' => $invoice->supplier_id,
        'payment_date' => now()->toDateString(),
        'account_id' => $account->id,
        'method' => 'bkash',
        'allocations' => [$invoice->id => '100'],
    ])->assertRedirect();

    $payment = PurchasePayment::query()->firstOrFail();

    expect($payment->method)->toBe('bkash');

    $this->get(route('supplier-payments.index'))
        ->assertOk()
        ->assertSee('bKash');
});

it('maps legacy purchase-payment method values to their display labels', function () {
    actingAsSuperAdmin();

    PurchasePayment::factory()->approved()->create(['method' => 'bkash']);

    // Legacy rows store enum values ('cash', 'bkash', …); they display
    // through the enum label.
    $this->get(route('supplier-payments.index'))
        ->assertOk()
        ->assertSee('bKash');
});
