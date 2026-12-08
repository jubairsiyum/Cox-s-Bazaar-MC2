<?php

use App\Models\Customer;
use App\Models\Location;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\Unit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

it('saves a sales order without an expected date', function () {
    actingAsBranchAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $customer = Customer::factory()->create(['mobile' => '01711000777']);

    post(route('sales-orders.store'), [
        'order_date' => now()->format('Y-m-d\TH:i'),
        'expected_date' => '',
        'customer_id' => $customer->id,
        'customer_name' => $customer->name,
        'mobile_no' => '01711000777',
        'tax_rate' => 0,
        'note' => null,
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 100, 'discount' => 0],
        ],
    ])->assertRedirect();

    expect(SalesOrder::count())->toBe(1)
        ->and(SalesOrder::first()->expected_date)->toBeNull();
});

it('shows the expected date on the invoice print only when the order has one', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $withDate = SalesOrder::factory()->create([
        'location_id' => $location->id,
        'expected_date' => '2026-12-05',
    ]);
    $withoutDate = SalesOrder::factory()->create([
        'location_id' => $location->id,
        'expected_date' => null,
    ]);

    $invoiceWithDate = SalesInvoice::factory()->create(['sales_order_id' => $withDate->id, 'location_id' => $location->id]);
    $invoiceWithoutDate = SalesInvoice::factory()->create(['sales_order_id' => $withoutDate->id, 'location_id' => $location->id]);

    get(route('sales-invoices.print', $invoiceWithDate))
        ->assertOk()
        ->assertSee('Expected:')
        ->assertSee('05/12/2026');

    get(route('sales-invoices.print', $invoiceWithoutDate))
        ->assertOk()
        ->assertDontSee('Expected:');
});

it('prints the order reference in the document header instead of inside the product rows', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $order = SalesOrder::factory()->create(['location_id' => $location->id]);
    $invoice = SalesInvoice::factory()->create([
        'sales_order_id' => $order->id,
        'location_id' => $location->id,
        'note' => 'Generated from Sales Order '.$order->order_no,
    ]);

    $response = get(route('sales-invoices.print', $invoice));

    $response->assertOk()
        ->assertSee('Generated from Sales Order')
        ->assertSee($order->order_no);

    // The order link is a confirmation line, not a description row: it must
    // not be rendered as the order's note inside the item table.
    expect($response->viewData('cleanNote'))->toBe('');
});

it('prints the order reference with every branch template', function (string $template) {
    actingAsSuperAdmin();

    $location = Location::factory()->create(['invoice_template' => $template]);
    $order = SalesOrder::factory()->create(['location_id' => $location->id]);
    $invoice = SalesInvoice::factory()->create([
        'sales_order_id' => $order->id,
        'location_id' => $location->id,
        'note' => 'Generated from Sales Order '.$order->order_no,
    ]);

    $response = get(route('sales-invoices.print', $invoice));

    $response->assertOk()
        ->assertSee('Generated from Sales Order')
        ->assertSee($order->order_no);

    expect($response->viewData('cleanNote'))->toBe('');
})->with(['custom', 'cmc2_warehouse', 'tecno_store', 'realme_store', 'oppo_brandshop', 'default']);

it('shows the order reference in its own card on the invoice page', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $order = SalesOrder::factory()->create(['location_id' => $location->id]);
    $invoice = SalesInvoice::factory()->create([
        'sales_order_id' => $order->id,
        'location_id' => $location->id,
        'note' => 'Generated from Sales Order '.$order->order_no,
    ]);

    get(route('sales-invoices.show', $invoice))
        ->assertOk()
        ->assertSee('Source Order')
        ->assertSee('Generated from Sales Order')
        ->assertSee($order->order_no);
});

it('keeps a real invoice note alongside the order reference', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $order = SalesOrder::factory()->create(['location_id' => $location->id]);
    $invoice = SalesInvoice::factory()->create([
        'sales_order_id' => $order->id,
        'location_id' => $location->id,
        'note' => 'Generated from Sales Order '.$order->order_no."\nWarranty card handed over.",
    ]);

    $response = get(route('sales-invoices.print', $invoice))->assertOk();

    expect($response->viewData('cleanNote'))->toBe('Warranty card handed over.');
});
