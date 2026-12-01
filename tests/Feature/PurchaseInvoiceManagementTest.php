<?php

declare(strict_types=1);

use App\Models\Location;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\SupplierInvoiceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * A received purchase with one line, recorded through the purchase form as the
 * acting user would. Its stock is posted on save.
 */
function registerReceipt(Unit $unit, int $quantity = 5, float $unitPrice = 200.0): PurchaseOrder
{
    test()->post(route('purchase-orders.store'), [
        'order_date' => now()->format('Y-m-d\TH:i'),
        'supplier_id' => Supplier::factory()->create(['opening_balance' => 0, 'purchase_due' => 0])->id,
        'location_id' => Location::factory()->create()->id,
        'tax_rate' => 0,
        'items' => [
            ['unit_id' => $unit->id, 'brand_name' => 'Samsung', 'model' => 'Galaxy S24', 'quantity' => $quantity, 'unit_price' => $unitPrice],
        ],
    ])->assertRedirect(route('purchase-invoices.index'));

    return PurchaseOrder::query()->latest('id')->firstOrFail();
}

it('lists the purchase records with an add button to the purchase order form', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $order = registerReceipt($unit);

    $this->get(route('purchase-invoices.index'))
        ->assertOk()
        ->assertSee($order->reference_no)
        ->assertSee('Not Invoiced')
        ->assertSee(route('purchase-orders.create'));
});

it('shows the edit, detail, pdf and print views', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $order = registerReceipt($unit);

    $this->get(route('purchase-invoices.edit', $order))->assertOk()->assertSee('Purchase Tax', false);
    $this->get(route('purchase-invoices.show', $order))->assertOk()->assertSee($order->reference_no);
    $this->get(route('purchase-invoices.pdf-view'))->assertOk()->assertSee('Purchase Receipts List', false);
    $this->get(route('purchase-invoices.print-view'))->assertOk()->assertSee('Purchase Receipts List', false);
});

it('reverses stock and the supplier due when a receipt that is not invoiced is deleted', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $order = registerReceipt($unit);

    expect($unit->fresh()->quantity)->toBe(55);

    $this->delete(route('purchase-invoices.destroy', $order))
        ->assertRedirect(route('purchase-invoices.index'));

    $this->assertSoftDeleted('purchase_orders', ['id' => $order->id]);

    expect($unit->fresh()->quantity)->toBe(50)
        ->and((float) $order->supplier->fresh()->purchase_due)->toBe(0.0);
});

it('refuses to delete or edit a receipt once one of its lines is on a supplier invoice', function () {
    actingAsSuperAdmin();

    $unit = Unit::factory()->create(['quantity' => 50]);
    $order = registerReceipt($unit);

    SupplierInvoiceService::generate($order->supplier, $order->items, now()->toDateString(), null, null);

    $this->delete(route('purchase-invoices.destroy', $order))
        ->assertSessionHas('error');

    $this->patch(route('purchase-invoices.update', $order), [
        'order_date' => $order->order_date->format('Y-m-d\TH:i'),
        'supplier_id' => $order->supplier_id,
        'location_id' => $order->location_id,
        'tax_rate' => 10,
    ])->assertSessionHas('error');

    expect(PurchaseOrder::query()->whereKey($order->id)->exists())->toBeTrue()
        ->and($unit->fresh()->quantity)->toBe(55)
        ->and((float) $order->fresh()->tax_rate)->toBe(0.0);
});

it('lets accountants view the register but not add purchases', function () {
    $accountant = User::factory()->create(['email_verified_at' => now()]);
    $accountant->assignRole('Accountant');

    $this->actingAs($accountant);

    $this->get(route('purchase-invoices.index'))->assertOk();
    $this->get(route('purchase-orders.create'))->assertForbidden();
});
