<?php

declare(strict_types=1);

use App\Enums\PaymentStatus;
use App\Models\Account;
use App\Models\Location;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * Record a received purchase of the given lines at a branch on a given day, as
 * the acting user would through the purchase form.
 *
 * @param  list<array{model: string, quantity: int, unit_price: float}>  $lines
 */
function dueReceiptOn(Supplier $supplier, Location $location, string $day, array $lines, float $taxRate = 0): PurchaseOrder
{
    test()->post(route('purchase-orders.store'), [
        'order_date' => $day.'T10:00',
        'supplier_id' => $supplier->id,
        'location_id' => $location->id,
        'tax_rate' => $taxRate,
        'items' => array_map(fn (array $line): array => $line + ['brand_name' => 'Samsung'], $lines),
    ])->assertRedirect(route('purchase-invoices.index'));

    return PurchaseOrder::query()->latest('id')->firstOrFail();
}

/**
 * The purchase_order_item ids of a receipt, in line order.
 *
 * @return list<int>
 */
function dueItemIds(PurchaseOrder $order): array
{
    return $order->items()->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();
}

/**
 * @param  list<int>  $itemIds
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function dueInvoicePayload(Supplier $supplier, array $itemIds, array $overrides = []): array
{
    return array_merge([
        'supplier_id' => $supplier->id,
        'invoice_date' => '2026-11-20',
        'item_ids' => $itemIds,
    ], $overrides);
}

it('generates one invoice from one day of received products of one supplier', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $order = dueReceiptOn($supplier, $location, '2026-11-20', [
        ['model' => 'Galaxy S24', 'quantity' => 2, 'unit_price' => 100],
        ['model' => 'C55', 'quantity' => 1, 'unit_price' => 50],
    ]);

    $this->post(route('supplier-dues.store'), dueInvoicePayload($supplier, dueItemIds($order)))
        ->assertRedirect();

    $invoice = SupplierInvoice::query()->firstOrFail();

    expect($invoice->supplier_id)->toBe($supplier->id)
        ->and((int) $invoice->location_id)->toBe($location->id)
        ->and($invoice->invoice_date->toDateString())->toBe('2026-11-20')
        ->and((float) $invoice->total_amount)->toBe(250.0)
        ->and((float) $invoice->paid_amount)->toBe(0.0)
        ->and((float) $invoice->due_amount)->toBe(250.0)
        ->and($invoice->payment_status)->toBe(PaymentStatus::Due)
        ->and($invoice->items)->toHaveCount(2)
        ->and((float) $supplier->fresh()->purchase_due)->toBe(250.0);

    $this->get(route('supplier-dues.show', $invoice))
        ->assertOk()
        ->assertSee($invoice->invoice_no);
});

it('totals each selected line with the tax rate of its receipt', function () {
    actingAsSuperAdmin();

    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $order = dueReceiptOn($supplier, Location::factory()->create(), '2026-11-20', [
        ['model' => 'Galaxy S24', 'quantity' => 1, 'unit_price' => 1000],
    ], 5);

    $this->post(route('supplier-dues.store'), dueInvoicePayload($supplier, dueItemIds($order)))
        ->assertRedirect();

    $invoice = SupplierInvoice::query()->firstOrFail();

    expect((float) $invoice->total_amount)->toBe(1050.0)
        ->and((float) $invoice->items->first()->tax_amount)->toBe(50.0)
        ->and((float) $supplier->fresh()->purchase_due)->toBe(1050.0);
});

it('refuses products that are already on a supplier invoice', function () {
    actingAsSuperAdmin();

    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $order = dueReceiptOn($supplier, Location::factory()->create(), '2026-11-20', [
        ['model' => 'Galaxy S24', 'quantity' => 2, 'unit_price' => 100],
    ]);
    $itemIds = dueItemIds($order);

    $this->post(route('supplier-dues.store'), dueInvoicePayload($supplier, $itemIds))->assertRedirect();

    $this->post(route('supplier-dues.store'), dueInvoicePayload($supplier, $itemIds))
        ->assertSessionHas('error');

    expect(SupplierInvoice::query()->count())->toBe(1)
        ->and((float) $supplier->fresh()->purchase_due)->toBe(200.0);
});

it('refuses products of another supplier, and receipts that are not received or are cancelled', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $otherSupplier = Supplier::factory()->create(['purchase_due' => 0]);

    $otherReceipt = dueReceiptOn($otherSupplier, $location, '2026-11-20', [
        ['model' => 'Galaxy S24', 'quantity' => 1, 'unit_price' => 100],
    ]);

    $ordered = PurchaseOrder::factory()->create(['supplier_id' => $supplier->id, 'location_id' => $location->id]);
    $orderedLine = PurchaseOrderItem::factory()->create(['purchase_order_id' => $ordered->id, 'quantity' => 1, 'unit_price' => 100, 'subtotal' => 100]);

    $cancelled = PurchaseOrder::factory()->cancelled()->create(['supplier_id' => $supplier->id, 'location_id' => $location->id]);
    $cancelledLine = PurchaseOrderItem::factory()->create(['purchase_order_id' => $cancelled->id, 'quantity' => 1, 'unit_price' => 100, 'subtotal' => 100]);

    $refusal = 'Only products received from this supplier can be invoiced.';

    $this->post(route('supplier-dues.store'), dueInvoicePayload($supplier, dueItemIds($otherReceipt)))
        ->assertSessionHas('error', $refusal);

    $this->post(route('supplier-dues.store'), dueInvoicePayload($supplier, [$orderedLine->id]))
        ->assertSessionHas('error', $refusal);

    $this->post(route('supplier-dues.store'), dueInvoicePayload($supplier, [$cancelledLine->id]))
        ->assertSessionHas('error', $refusal);

    expect(SupplierInvoice::query()->count())->toBe(0)
        ->and((float) $supplier->fresh()->purchase_due)->toBe(0.0);
});

it('records an amount paid at generation as a supplier payment that debits the account', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $account = Account::factory()->cash()->withBalance(1000)->create(['location_id' => $location->id]);
    $order = dueReceiptOn($supplier, $location, '2026-11-20', [
        ['model' => 'Galaxy S24', 'quantity' => 2, 'unit_price' => 125],
    ]);

    $this->post(route('supplier-dues.store'), dueInvoicePayload($supplier, dueItemIds($order), [
        'paid_amount' => '100',
        'account_id' => $account->id,
    ]))->assertRedirect();

    $invoice = SupplierInvoice::query()->firstOrFail();
    $payment = PurchasePayment::query()->firstOrFail();

    expect((float) $invoice->total_amount)->toBe(250.0)
        ->and((float) $invoice->paid_amount)->toBe(100.0)
        ->and((float) $invoice->due_amount)->toBe(150.0)
        ->and($invoice->payment_status)->toBe(PaymentStatus::Partial)
        ->and((float) $payment->amount)->toBe(100.0)
        ->and((int) $payment->account_id)->toBe($account->id)
        ->and($payment->allocations()->sole()->supplier_invoice_id)->toBe($invoice->id)
        ->and((float) $supplier->fresh()->purchase_due)->toBe(150.0)
        ->and((float) $account->fresh()->current_balance)->toBe(900.0);
});

it('refuses an amount paid above the invoice total and creates nothing', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $account = Account::factory()->cash()->withBalance(1000)->create(['location_id' => $location->id]);
    $order = dueReceiptOn($supplier, $location, '2026-11-20', [
        ['model' => 'Galaxy S24', 'quantity' => 2, 'unit_price' => 125],
    ]);

    $this->post(route('supplier-dues.store'), dueInvoicePayload($supplier, dueItemIds($order), [
        'paid_amount' => '300',
        'account_id' => $account->id,
    ]))->assertSessionHas('error');

    expect(SupplierInvoice::query()->count())->toBe(0)
        ->and(PurchasePayment::query()->count())->toBe(0)
        ->and((float) $supplier->fresh()->purchase_due)->toBe(0.0)
        ->and((float) $account->fresh()->current_balance)->toBe(1000.0)
        ->and($order->items()->first()->supplierInvoiceItem)->toBeNull();
});

it('refuses an amount paid without choosing the paying account', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $order = dueReceiptOn($supplier, $location, '2026-11-20', [
        ['model' => 'Galaxy S24', 'quantity' => 2, 'unit_price' => 125],
    ]);

    $this->post(route('supplier-dues.store'), dueInvoicePayload($supplier, dueItemIds($order), [
        'paid_amount' => '50',
    ]))->assertSessionHas('error', 'Choose the cash/bank account the payment is made from.');

    expect(SupplierInvoice::query()->count())->toBe(0);
});

it('refuses to invoice products received at different branches together', function () {
    actingAsSuperAdmin();

    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $first = dueReceiptOn($supplier, Location::factory()->create(), '2026-11-20', [
        ['model' => 'Galaxy S24', 'quantity' => 1, 'unit_price' => 100],
    ]);
    $second = dueReceiptOn($supplier, Location::factory()->create(), '2026-11-20', [
        ['model' => 'C55', 'quantity' => 1, 'unit_price' => 100],
    ]);

    $this->post(route('supplier-dues.store'), dueInvoicePayload($supplier, [...dueItemIds($first), ...dueItemIds($second)]))
        ->assertSessionHas('error', 'An invoice can only cover products received at one branch.');

    expect(SupplierInvoice::query()->count())->toBe(0);
});

it('stops a branch user from invoicing products received at another branch', function () {
    actingAsSuperAdmin();

    $mine = Location::factory()->create();
    $other = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);

    $otherReceipt = dueReceiptOn($supplier, $other, '2026-11-20', [
        ['model' => 'Galaxy S24', 'quantity' => 1, 'unit_price' => 100],
    ]);
    $myReceipt = dueReceiptOn($supplier, $mine, '2026-11-20', [
        ['model' => 'C55', 'quantity' => 1, 'unit_price' => 100],
    ]);

    $manager = User::factory()->create(['email_verified_at' => now(), 'branch_id' => $mine->id]);
    $manager->assignRole('Manager');
    $manager->givePermissionTo('supplier-dues.manage');

    $this->actingAs($manager)
        ->post(route('supplier-dues.store'), dueInvoicePayload($supplier, dueItemIds($otherReceipt)))
        ->assertSessionHas('error', 'You can only invoice products received at your own branch.');

    expect(SupplierInvoice::query()->count())->toBe(0);

    $this->actingAs($manager)
        ->post(route('supplier-dues.store'), dueInvoicePayload($supplier, dueItemIds($myReceipt)))
        ->assertRedirect();

    $this->actingAs($manager)
        ->getJson(route('supplier-dues.products', ['supplier_id' => $supplier->id, 'date' => '2026-11-20']))
        ->assertOk()
        ->assertJsonCount(0, 'items');

    expect(SupplierInvoice::query()->where('location_id', $mine->id)->count())->toBe(1);
});

it('lists only the chosen supplier products received that day that are not invoiced yet', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();
    $supplier = Supplier::factory()->create(['purchase_due' => 0]);
    $otherSupplier = Supplier::factory()->create(['purchase_due' => 0]);

    $invoiced = dueReceiptOn($supplier, $location, '2026-11-20', [
        ['model' => 'Alpha', 'quantity' => 1, 'unit_price' => 100],
    ]);
    $open = dueReceiptOn($supplier, $location, '2026-11-20', [
        ['model' => 'Beta', 'quantity' => 1, 'unit_price' => 100],
    ]);
    dueReceiptOn($supplier, $location, '2026-11-21', [
        ['model' => 'Gamma', 'quantity' => 1, 'unit_price' => 100],
    ]);
    dueReceiptOn($otherSupplier, $location, '2026-11-20', [
        ['model' => 'Delta', 'quantity' => 1, 'unit_price' => 100],
    ]);

    $this->post(route('supplier-dues.store'), dueInvoicePayload($supplier, dueItemIds($invoiced)))->assertRedirect();

    $openLineId = dueItemIds($open)[0];

    $this->getJson(route('supplier-dues.products', ['supplier_id' => $supplier->id, 'date' => '2026-11-20']))
        ->assertOk()
        ->assertJson(['success' => true])
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.id', $openLineId)
        ->assertJsonPath('items.0.label', 'Samsung Beta');
});
