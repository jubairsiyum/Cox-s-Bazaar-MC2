<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\Location;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierPaymentAllocation;
use App\Models\User;
use App\Services\SupplierInvoiceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * A supplier invoice of the given amount for a product received at the given
 * location. The supplier's purchase due rises by it.
 */
function allocationInvoice(Supplier $supplier, Location $location, float $amount): SupplierInvoice
{
    $order = PurchaseOrder::factory()->received()->create([
        'supplier_id' => $supplier->id,
        'location_id' => $location->id,
    ]);
    $line = PurchaseOrderItem::factory()->create([
        'purchase_order_id' => $order->id,
        'quantity' => 1,
        'unit_price' => $amount,
        'subtotal' => $amount,
    ]);

    return SupplierInvoiceService::generate($supplier, $line->newCollection([$line]), now()->toDateString(), null, null);
}

/**
 * @param  array<int, string|float>  $allocations  invoice id => amount
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function allocationPayload(Supplier $supplier, Account $account, array $allocations, array $overrides = []): array
{
    return array_merge([
        'supplier_id' => $supplier->id,
        'payment_date' => now()->toDateString(),
        'account_id' => $account->id,
        'note' => 'Settling open invoices',
        'allocations' => $allocations,
    ], $overrides);
}

it('clears several invoices with one payment and the exact amount on each', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $first = allocationInvoice($supplier, $location, 300);
    $second = allocationInvoice($supplier, $location, 500);
    $account = Account::factory()->cash()->withBalance(2000)->create(['location_id' => $location->id]);

    expect((float) $supplier->fresh()->purchase_due)->toBe(800.0);

    $this->post(route('supplier-payments.store'), allocationPayload($supplier, $account, [
        $first->id => '100',
        $second->id => '250',
    ]))->assertRedirect();

    $payment = PurchasePayment::query()->firstOrFail();

    expect(PurchasePayment::query()->count())->toBe(1)
        ->and((float) $payment->amount)->toBe(350.0)
        ->and($payment->allocations)->toHaveCount(2)
        ->and((float) $payment->allocations()->where('supplier_invoice_id', $first->id)->sole()->amount)->toBe(100.0)
        ->and((float) $payment->allocations()->where('supplier_invoice_id', $second->id)->sole()->amount)->toBe(250.0)
        ->and((float) $first->fresh()->paid_amount)->toBe(100.0)
        ->and((float) $first->fresh()->due_amount)->toBe(200.0)
        ->and((float) $second->fresh()->paid_amount)->toBe(250.0)
        ->and((float) $second->fresh()->due_amount)->toBe(250.0)
        ->and((float) $supplier->fresh()->purchase_due)->toBe(450.0)
        ->and((float) $account->fresh()->current_balance)->toBe(1650.0);
});

it('refuses an allocation above the remaining due of its invoice', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $invoice = allocationInvoice($supplier, $location, 300);
    $account = Account::factory()->cash()->withBalance(2000)->create(['location_id' => $location->id]);

    $this->post(route('supplier-payments.store'), allocationPayload($supplier, $account, [
        $invoice->id => '301',
    ]))->assertSessionHas('error');

    expect(PurchasePayment::query()->count())->toBe(0)
        ->and((float) $invoice->fresh()->due_amount)->toBe(300.0)
        ->and((float) $supplier->fresh()->purchase_due)->toBe(300.0);

    $this->post(route('supplier-payments.store'), allocationPayload($supplier, $account, [
        $invoice->id => '100',
    ]))->assertRedirect();

    // After part payment only the remaining 200 can be applied.
    $this->post(route('supplier-payments.store'), allocationPayload($supplier, $account, [
        $invoice->id => '201',
    ]))->assertSessionHas('error');

    expect(PurchasePayment::query()->count())->toBe(1)
        ->and((float) $invoice->fresh()->due_amount)->toBe(200.0)
        ->and((float) $account->fresh()->current_balance)->toBe(1900.0);
});

it('restores every invoice, the supplier due and the account when a payment is deleted', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $first = allocationInvoice($supplier, $location, 300);
    $second = allocationInvoice($supplier, $location, 500);
    $account = Account::factory()->cash()->withBalance(2000)->create(['location_id' => $location->id]);

    $this->post(route('supplier-payments.store'), allocationPayload($supplier, $account, [
        $first->id => '300',
        $second->id => '200',
    ]))->assertRedirect();

    $payment = PurchasePayment::query()->firstOrFail();

    $this->delete(route('supplier-payments.destroy', $payment))
        ->assertSessionHas('success');

    expect(PurchasePayment::query()->count())->toBe(0)
        ->and(SupplierPaymentAllocation::query()->count())->toBe(0)
        ->and((float) $first->fresh()->paid_amount)->toBe(0.0)
        ->and((float) $first->fresh()->due_amount)->toBe(300.0)
        ->and((float) $second->fresh()->paid_amount)->toBe(0.0)
        ->and((float) $second->fresh()->due_amount)->toBe(500.0)
        ->and((float) $supplier->fresh()->purchase_due)->toBe(800.0)
        ->and((float) $account->fresh()->current_balance)->toBe(2000.0);
});

it("refuses a branch user paying another branch's invoice", function () {
    actingAsSuperAdmin();

    $mine = Location::factory()->create();
    $other = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $otherInvoice = allocationInvoice($supplier, $other, 300);
    $myAccount = Account::factory()->cash()->withBalance(2000)->create(['location_id' => $mine->id]);

    $manager = User::factory()->create(['email_verified_at' => now(), 'branch_id' => $mine->id]);
    $manager->assignRole('Outlet Manager');

    $this->actingAs($manager)
        ->post(route('supplier-payments.store'), allocationPayload($supplier, $myAccount, [
            $otherInvoice->id => '100',
        ]))
        ->assertSessionHas('error', 'You can only pay invoices of your own branch.');

    expect(PurchasePayment::query()->count())->toBe(0)
        ->and((float) $otherInvoice->fresh()->paid_amount)->toBe(0.0);
});

it("refuses a branch user paying from another branch's account", function () {
    actingAsSuperAdmin();

    $mine = Location::factory()->create();
    $other = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $myInvoice = allocationInvoice($supplier, $mine, 300);
    $otherAccount = Account::factory()->cash()->withBalance(2000)->create(['location_id' => $other->id]);

    $manager = User::factory()->create(['email_verified_at' => now(), 'branch_id' => $mine->id]);
    $manager->assignRole('Outlet Manager');

    $this->actingAs($manager)
        ->post(route('supplier-payments.store'), allocationPayload($supplier, $otherAccount, [
            $myInvoice->id => '100',
        ]))
        ->assertSessionHas('error', 'You can only pay from accounts of your own branch.');

    expect(PurchasePayment::query()->count())->toBe(0);
});

it('lets a branch user pay their own branch invoice and keeps the payment hidden from other branches', function () {
    actingAsSuperAdmin();

    $mine = Location::factory()->create();
    $other = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $myInvoice = allocationInvoice($supplier, $mine, 300);
    $myAccount = Account::factory()->cash()->withBalance(2000)->create(['location_id' => $mine->id]);

    $manager = User::factory()->create(['email_verified_at' => now(), 'branch_id' => $mine->id]);
    $manager->assignRole('Outlet Manager');

    $this->actingAs($manager)
        ->post(route('supplier-payments.store'), allocationPayload($supplier, $myAccount, [
            $myInvoice->id => '300',
        ]))
        ->assertRedirect();

    $payment = PurchasePayment::query()->firstOrFail();

    $this->actingAs($manager)
        ->get(route('supplier-payments.show', $payment))
        ->assertOk();

    $otherManager = User::factory()->create(['email_verified_at' => now(), 'branch_id' => $other->id]);
    $otherManager->assignRole('Outlet Manager');

    $otherInvoice = allocationInvoice($supplier, $other, 100);
    $otherAccount = Account::factory()->cash()->withBalance(2000)->create(['location_id' => $other->id]);

    $this->actingAs($otherManager)
        ->post(route('supplier-payments.store'), allocationPayload($supplier, $otherAccount, [
            $otherInvoice->id => '100',
        ]))
        ->assertRedirect();

    $otherPayment = PurchasePayment::query()->latest('id')->firstOrFail();

    $this->actingAs($manager)
        ->get(route('supplier-payments.show', $otherPayment))
        ->assertForbidden();
});

it('lists only the open invoices of the chosen supplier in the payment form', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $otherSupplier = Supplier::factory()->create(['purchase_due' => 0]);
    $ownInvoice = allocationInvoice($supplier, $location, 300);
    $foreignInvoice = allocationInvoice($otherSupplier, $location, 400);

    $this->get(route('supplier-payments.create', ['supplier_id' => $supplier->id]))
        ->assertOk()
        ->assertSee($ownInvoice->invoice_no)
        ->assertDontSee($foreignInvoice->invoice_no);
});
