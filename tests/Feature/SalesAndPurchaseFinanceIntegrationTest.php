<?php

declare(strict_types=1);

use App\Enums\AccountEntryStatus;
use App\Enums\AccountTransactionType;
use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\Customer;
use App\Models\Location;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchasePayment;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\Unit;
use App\Services\SalesInvoiceService;
use App\Services\SupplierInvoiceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

it('records a completed Finance income transaction when a sales order is paid in cash and reverses it on void', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create(['name' => 'Main Warehouse']);
    $cashTill = Account::factory()->cash()->withBalance(1000)->create([
        'location_id' => $location->id,
        'name' => 'Main Cash Till',
    ]);
    $customer = Customer::factory()->create(['name' => 'Rahim Telecom']);
    $unit = Unit::factory()->create(['quantity' => 10]);
    stockAtLocation($unit, 10, $location->id);

    $order = SalesOrder::factory()->create([
        'customer_id' => $customer->id,
        'location_id' => $location->id,
    ]);
    $order->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 2,
        'unit_price' => 15000,
        'discount' => 0,
        'subtotal' => 30000,
    ]);
    $order->update(['subtotal' => 30000, 'grand_total' => 30000]);

    $this->patch(route('sales-orders.confirm', $order), [
        'payment_method' => 'cash',
        'amount_received' => 30000,
    ])->assertRedirect(route('sales-orders.show', $order));

    $invoice = SalesInvoice::query()->where('sales_order_id', $order->id)->firstOrFail();

    expect((float) $cashTill->fresh()->current_balance)->toBe(31000.0);

    $tx = AccountTransaction::query()
        ->where('reference_no', $invoice->invoice_no)
        ->first();

    expect($tx)->not->toBeNull()
        ->and($tx->account_id)->toBe($cashTill->id)
        ->and($tx->type)->toBe(AccountTransactionType::Income)
        ->and($tx->status)->toBe(AccountEntryStatus::Completed)
        ->and($tx->category)->toBe('Sales Order')
        ->and($tx->method)->toBe('cash')
        ->and((float) $tx->amount)->toBe(30000.0);

    $this->get(route('transactions.index', ['search' => $invoice->invoice_no]))
        ->assertOk()
        ->assertSee($invoice->invoice_no)
        ->assertSee('Sales Order');

    $this->get(route('sales-orders.show', $order))
        ->assertOk()
        ->assertSee('Finance Ledger')
        ->assertSee('Main Cash Till');

    // Voiding the invoice reverses both account balance and the Finance ledger entry.
    SalesInvoiceService::void($invoice, 'Customer cancelled');

    expect((float) $cashTill->fresh()->current_balance)->toBe(1000.0)
        ->and($tx->fresh()->status)->toBe(AccountEntryStatus::Cancelled)
        ->and($tx->fresh()->note)->toContain('Voided');
});

it('routes electronic sales order payments to an active bank account in Finance', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create(['name' => 'Coxs Bazar Outlet']);
    $cashTill = Account::factory()->cash()->withBalance(500)->create([
        'location_id' => $location->id,
        'name' => 'Outlet Cash Till',
    ]);
    $bankAccount = Account::factory()->bank()->withBalance(5000)->create([
        'location_id' => $location->id,
        'name' => 'Dutch Bangla Bank',
    ]);
    $customer = Customer::factory()->create(['name' => 'Karim Enterprise']);
    $unit = Unit::factory()->create(['quantity' => 5]);
    stockAtLocation($unit, 5, $location->id);

    $order = SalesOrder::factory()->create([
        'customer_id' => $customer->id,
        'location_id' => $location->id,
    ]);
    $order->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 1,
        'unit_price' => 25000,
        'discount' => 0,
        'subtotal' => 25000,
    ]);
    $order->update(['subtotal' => 25000, 'grand_total' => 25000]);

    $this->patch(route('sales-orders.confirm', $order), [
        'payment_method' => 'bank',
        'amount_received' => 25000,
    ])->assertRedirect(route('sales-orders.show', $order));

    $invoice = SalesInvoice::query()->where('sales_order_id', $order->id)->firstOrFail();

    expect((float) $cashTill->fresh()->current_balance)->toBe(500.0)
        ->and((float) $bankAccount->fresh()->current_balance)->toBe(30000.0);

    $tx = AccountTransaction::query()
        ->where('reference_no', $invoice->invoice_no)
        ->firstOrFail();

    expect($tx->account_id)->toBe($bankAccount->id)
        ->and($tx->method)->toBe('bank')
        ->and($tx->type)->toBe(AccountTransactionType::Income)
        ->and($tx->status)->toBe(AccountEntryStatus::Completed)
        ->and((float) $tx->amount)->toBe(25000.0);
});

it('records a completed Finance expense transaction for supplier payments and cancels it when reversed', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create(['name' => 'Main Warehouse']);
    $supplier = Supplier::factory()->create(['name' => 'Samsung BD', 'purchase_due' => 0]);
    $bankAccount = Account::factory()->bank()->withBalance(100000)->create([
        'location_id' => $location->id,
        'name' => 'HQ Bank Account',
    ]);

    $order = PurchaseOrder::factory()->received()->create([
        'supplier_id' => $supplier->id,
        'location_id' => $location->id,
    ]);
    $line = PurchaseOrderItem::factory()->create([
        'purchase_order_id' => $order->id,
        'quantity' => 2,
        'unit_price' => 20000,
        'subtotal' => 40000,
    ]);
    $supplierInvoice = SupplierInvoiceService::generate(
        $supplier,
        $line->newCollection([$line]),
        now()->toDateString(),
        null,
        null
    );

    $this->post(route('supplier-payments.store'), [
        'supplier_id' => $supplier->id,
        'payment_date' => now()->toDateString(),
        'account_id' => $bankAccount->id,
        'method' => 'bank',
        'note' => 'Batch settlement',
        'allocations' => [
            $supplierInvoice->id => '25000',
        ],
    ])->assertRedirect();

    $payment = PurchasePayment::query()->firstOrFail();

    expect((float) $bankAccount->fresh()->current_balance)->toBe(75000.0);

    $tx = AccountTransaction::query()
        ->where('reference_no', 'SPAY-'.$payment->id)
        ->first();

    expect($tx)->not->toBeNull()
        ->and($tx->account_id)->toBe($bankAccount->id)
        ->and($tx->type)->toBe(AccountTransactionType::Expense)
        ->and($tx->status)->toBe(AccountEntryStatus::Completed)
        ->and($tx->category)->toBe('Supplier Payment')
        ->and($tx->method)->toBe('bank')
        ->and((float) $tx->amount)->toBe(25000.0)
        ->and($tx->note)->toContain('Samsung BD')
        ->and($tx->note)->toContain($supplierInvoice->invoice_no);

    $this->get(route('transactions.index', ['search' => 'SPAY-'.$payment->id]))
        ->assertOk()
        ->assertSee('SPAY-'.$payment->id)
        ->assertSee('Supplier Payment');

    // Deleting/reversing the supplier payment restores the account and cancels the Finance transaction.
    $this->delete(route('supplier-payments.destroy', $payment))
        ->assertRedirect();

    expect((float) $bankAccount->fresh()->current_balance)->toBe(100000.0)
        ->and($tx->fresh()->status)->toBe(AccountEntryStatus::Cancelled)
        ->and($tx->fresh()->note)->toContain('Payment reversed');
});
