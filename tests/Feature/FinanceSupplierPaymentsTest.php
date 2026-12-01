<?php

declare(strict_types=1);

use App\Enums\ApprovalStatus;
use App\Models\Account;
use App\Models\Location;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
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
 * location, with nothing paid yet. The supplier's purchase due rises by it.
 */
function financeSupplierInvoice(Supplier $supplier, float $amount, Location $location): SupplierInvoice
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

it('records a payment that clears an invoice and debits the account', function () {
    $admin = actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['name' => 'Bismillah Phone Distributors', 'purchase_due' => 0]);
    $invoice = financeSupplierInvoice($supplier, 5000, $location);
    $account = Account::factory()->cash()->withBalance(2000)->create(['name' => 'Counter Cash Box', 'location_id' => $location->id]);

    $this->post(route('supplier-payments.store'), [
        'supplier_id' => $supplier->id,
        'payment_date' => now()->toDateString(),
        'account_id' => $account->id,
        'method' => 'cash',
        'allocations' => [$invoice->id => '1000'],
    ])->assertRedirect();

    $payment = PurchasePayment::query()->firstOrFail();

    expect($payment->status)->toBe(ApprovalStatus::Approved)
        ->and((int) $payment->account_id)->toBe($account->id)
        ->and((float) $payment->amount)->toBe(1000.0)
        ->and((int) $payment->created_by)->toBe($admin->id)
        ->and((float) $invoice->fresh()->paid_amount)->toBe(1000.0)
        ->and((float) $invoice->fresh()->due_amount)->toBe(4000.0)
        ->and((float) $supplier->fresh()->purchase_due)->toBe(4000.0)
        ->and((float) $account->fresh()->current_balance)->toBe(1000.0);
});

it('caps the payment on an invoice at its remaining due', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $invoice = financeSupplierInvoice($supplier, 5000, $location);
    $account = Account::factory()->cash()->withBalance(9000)->create(['location_id' => $location->id]);

    $this->from(route('supplier-payments.create', ['supplier_id' => $supplier->id]))
        ->post(route('supplier-payments.store'), [
            'supplier_id' => $supplier->id,
            'payment_date' => now()->toDateString(),
            'account_id' => $account->id,
            'allocations' => [$invoice->id => '5001'],
        ])
        ->assertSessionHas('error');

    expect(PurchasePayment::query()->count())->toBe(0)
        ->and((float) $invoice->fresh()->paid_amount)->toBe(0.0)
        ->and((float) $supplier->fresh()->purchase_due)->toBe(5000.0);
});

it("rejects payments against another supplier's invoice", function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $otherSupplier = Supplier::factory()->create(['purchase_due' => 0]);
    $invoice = financeSupplierInvoice($supplier, 5000, $location);
    $account = Account::factory()->cash()->withBalance(9000)->create(['location_id' => $location->id]);

    $this->post(route('supplier-payments.store'), [
        'supplier_id' => $otherSupplier->id,
        'payment_date' => now()->toDateString(),
        'account_id' => $account->id,
        'allocations' => [$invoice->id => '100'],
    ])->assertSessionHas('error', 'Every selected invoice must belong to the chosen supplier.');

    expect(PurchasePayment::query()->count())->toBe(0);
});

it('blocks payments from an account without sufficient balance', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $invoice = financeSupplierInvoice($supplier, 5000, $location);
    $poorAccount = Account::factory()->cash()->withBalance(50)->create(['location_id' => $location->id]);

    $this->post(route('supplier-payments.store'), [
        'supplier_id' => $supplier->id,
        'payment_date' => now()->toDateString(),
        'account_id' => $poorAccount->id,
        'allocations' => [$invoice->id => '1000'],
    ])->assertSessionHas('error');

    expect(PurchasePayment::query()->count())->toBe(0)
        ->and((float) $poorAccount->fresh()->current_balance)->toBe(50.0)
        ->and((float) $invoice->fresh()->paid_amount)->toBe(0.0)
        ->and((float) $supplier->fresh()->purchase_due)->toBe(5000.0);
});

it('filters the payment register by supplier and paying account', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['name' => 'Bismillah Phone Distributors', 'purchase_due' => 0]);
    $invoice = financeSupplierInvoice($supplier, 5000, $location);

    $account = Account::factory()->cash()->withBalance(2000)->create(['location_id' => $location->id]);
    $otherAccount = Account::factory()->bank()->withBalance(9000)->create(['name' => 'City Bank Main', 'location_id' => $location->id]);

    $this->post(route('supplier-payments.store'), [
        'supplier_id' => $supplier->id,
        'payment_date' => now()->toDateString(),
        'account_id' => $account->id,
        'allocations' => [$invoice->id => '1000'],
    ]);

    $this->post(route('supplier-payments.store'), [
        'supplier_id' => $supplier->id,
        'payment_date' => now()->toDateString(),
        'account_id' => $otherAccount->id,
        'allocations' => [$invoice->id => '1000'],
    ]);

    $counterPayment = PurchasePayment::query()->orderBy('id')->firstOrFail();
    $bankPayment = PurchasePayment::query()->orderByDesc('id')->firstOrFail();

    $this->get(route('supplier-payments.index', ['account_id' => $account->id]))
        ->assertOk()
        ->assertSee(route('supplier-payments.show', $counterPayment), false)
        ->assertDontSee(route('supplier-payments.show', $bankPayment), false);

    $this->get(route('supplier-payments.index', ['supplier_id' => $supplier->id]))
        ->assertOk()
        ->assertSee('Bismillah Phone Distributors');

    $this->get(route('supplier-payments.index', ['date_from' => now()->addDay()->toDateString()]))
        ->assertOk()
        ->assertSee('No supplier payments found');
});

it('reverses a payment, restoring the invoice due, supplier due and account balance', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['name' => 'Bismillah Phone Distributors', 'purchase_due' => 0]);
    $invoice = financeSupplierInvoice($supplier, 5000, $location);
    $account = Account::factory()->cash()->withBalance(2000)->create(['location_id' => $location->id]);

    $this->post(route('supplier-payments.store'), [
        'supplier_id' => $supplier->id,
        'payment_date' => now()->toDateString(),
        'account_id' => $account->id,
        'allocations' => [$invoice->id => '1000'],
    ]);

    $payment = PurchasePayment::query()->firstOrFail();

    $this->get(route('supplier-payments.show', $payment))
        ->assertOk()
        ->assertSee('Bismillah Phone Distributors');

    $this->delete(route('supplier-payments.destroy', $payment))
        ->assertSessionHas('success');

    expect(PurchasePayment::query()->count())->toBe(0)
        ->and((float) $invoice->fresh()->paid_amount)->toBe(0.0)
        ->and((float) $supplier->fresh()->purchase_due)->toBe(5000.0)
        ->and((float) $account->fresh()->current_balance)->toBe(2000.0);
});

it('gates recording and reversing supplier payments by permission', function () {
    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $invoice = financeSupplierInvoice($supplier, 5000, $location);
    $account = Account::factory()->cash()->withBalance(2000)->create(['location_id' => $location->id]);

    $viewer = User::factory()->create(['status' => 'active']);
    $viewer->givePermissionTo('supplier-payments.view');

    $this->actingAs($viewer)
        ->get(route('supplier-payments.index'))
        ->assertOk();

    $this->actingAs($viewer)
        ->post(route('supplier-payments.store'), [
            'supplier_id' => $supplier->id,
            'payment_date' => now()->toDateString(),
            'account_id' => $account->id,
            'allocations' => [$invoice->id => '100'],
        ])
        ->assertForbidden();

    $manager = User::factory()->create(['status' => 'active', 'branch_id' => $location->id]);
    $manager->givePermissionTo('supplier-payments.manage');

    $this->actingAs($manager)
        ->post(route('supplier-payments.store'), [
            'supplier_id' => $supplier->id,
            'payment_date' => now()->toDateString(),
            'account_id' => $account->id,
            'allocations' => [$invoice->id => '100'],
        ])
        ->assertRedirect();

    $payment = PurchasePayment::query()->firstOrFail();

    $this->actingAs($viewer)
        ->delete(route('supplier-payments.destroy', $payment))
        ->assertForbidden();

    $this->actingAs($manager)
        ->delete(route('supplier-payments.destroy', $payment))
        ->assertSessionHas('success');
});

it('keeps the supplier invoice list showing the remaining due after a finance payment', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $invoice = financeSupplierInvoice($supplier, 5000, $location);
    $account = Account::factory()->cash()->withBalance(9000)->create(['location_id' => $location->id]);

    $this->post(route('supplier-payments.store'), [
        'supplier_id' => $supplier->id,
        'payment_date' => now()->toDateString(),
        'account_id' => $account->id,
        'allocations' => [$invoice->id => '1000'],
    ]);

    $this->get(route('supplier-dues.index'))
        ->assertOk()
        ->assertSee($invoice->invoice_no)
        ->assertSee('4,000.00');
});

it('keeps the receipt invoiced when a payment settles its invoice', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $invoice = financeSupplierInvoice($supplier, 3000, $location);
    $account = Account::factory()->cash()->withBalance(9000)->create(['location_id' => $location->id]);

    $this->post(route('supplier-payments.store'), [
        'supplier_id' => $supplier->id,
        'payment_date' => now()->toDateString(),
        'account_id' => $account->id,
        'method' => 'bank',
        'allocations' => [$invoice->id => '3000'],
    ])->assertRedirect();

    // Settling the invoice does not change the receipt itself: it stays a
    // received purchase, and its lines remain on the invoice.
    $receipt = $invoice->items()->firstOrFail()->purchaseOrder->fresh();

    expect($invoice->fresh()->payment_status->value)->toBe('paid')
        ->and($receipt->purchase_status->value)->toBe('received')
        ->and($receipt->invoicingDisplayStatus()[0])->toBe('invoiced');
});
