<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\AccountTransaction;
use App\Models\AccountTransfer;
use App\Models\DayClosing;
use App\Models\DsrProfile;
use App\Models\Location;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\User;
use App\Services\SupplierInvoiceService;
use App\Services\SupplierPaymentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

it('exports Finance Transactions, Account Transfers, and Day Closings as professional CSVs', function () {
    $admin = actingAsSuperAdmin();

    $location = Location::factory()->create(['name' => 'Main Warehouse']);
    $cash = Account::factory()->cash()->withBalance(20000)->create([
        'location_id' => $location->id,
        'name' => 'Main Cash Till',
    ]);
    $bank = Account::factory()->bank()->withBalance(50000)->create([
        'location_id' => $location->id,
        'name' => 'HQ Bank Account',
    ]);

    AccountTransaction::factory()->completed()->income()->create([
        'account_id' => $cash->id,
        'location_id' => $location->id,
        'category' => 'Sales Order',
        'amount' => 15000,
        'reference_no' => 'INV-2026-01',
    ]);
    AccountTransaction::factory()->completed()->expense()->create([
        'account_id' => $cash->id,
        'location_id' => $location->id,
        'category' => 'Rent',
        'amount' => 3000,
        'reference_no' => 'EXP-2026-01',
    ]);
    AccountTransfer::factory()->completed()->create([
        'from_account_id' => $cash->id,
        'to_account_id' => $bank->id,
        'location_id' => $location->id,
        'amount' => 8000,
        'reference_no' => 'TRF-2026-01',
    ]);

    DayClosing::create([
        'location_id' => $location->id,
        'closing_date' => now()->toDateString(),
        'opening_cash' => 5000,
        'cash_sales' => 15000,
        'cash_collections' => 0,
        'cash_expenses' => 3000,
        'expected_cash' => 17000,
        'counted_cash' => 17000,
        'variance' => 0,
        'variance_status' => 'exact',
        'status' => 'closed',
        'closed_by' => $admin->id,
        'closed_at' => now(),
    ]);

    // 1. Transactions CSV
    $txResponse = $this->get(route('transactions.export'));
    $txResponse->assertOk();
    expect((string) $txResponse->headers->get('content-type'))->toContain('text/csv');
    $txCsv = $txResponse->streamedContent();
    expect($txCsv)->toContain('FINANCE TRANSACTIONS LEDGER REPORT')
        ->and($txCsv)->toContain('INV-2026-01')
        ->and($txCsv)->toContain('EXP-2026-01')
        ->and($txCsv)->toContain('TRF-2026-01')
        ->and($txCsv)->toContain('SUMMARY (COMPLETED ENTRIES)');

    $this->get(route('transactions.index'))->assertOk()->assertSee('Export CSV');

    // 2. Account Transfers CSV
    $trResponse = $this->get(route('account-transfers.export'));
    $trResponse->assertOk();
    $trCsv = $trResponse->streamedContent();
    expect($trCsv)->toContain('ACCOUNT TRANSFERS & REMITTANCES REPORT')
        ->and($trCsv)->toContain('TRF-2026-01')
        ->and($trCsv)->toContain('Main Cash Till')
        ->and($trCsv)->toContain('HQ Bank Account')
        ->and($trCsv)->toContain('8000.00');

    $this->get(route('account-transfers.index'))->assertOk()->assertSee('Export CSV');

    // 3. Day Closings CSV
    $dcResponse = $this->get(route('day-closings.export'));
    $dcResponse->assertOk();
    $dcCsv = $dcResponse->streamedContent();
    expect($dcCsv)->toContain('DAILY CASH CLOSING REPORT')
        ->and($dcCsv)->toContain('Main Warehouse')
        ->and($dcCsv)->toContain('17000.00')
        ->and($dcCsv)->toContain('GRAND TOTAL');

    $this->get(route('day-closings.index'))->assertOk()->assertSee('Export CSV');
});

it('exports Supplier Payments, Supplier Dues, and DSR Finance Ledger as professional CSVs', function () {
    $admin = actingAsSuperAdmin();

    $location = Location::factory()->create(['name' => 'Main Warehouse']);
    $supplier = Supplier::factory()->create(['name' => 'Realme BD', 'purchase_due' => 0]);
    $bank = Account::factory()->bank()->withBalance(100000)->create([
        'location_id' => $location->id,
        'name' => 'BRAC Bank HQ',
    ]);

    $order = PurchaseOrder::factory()->received()->create([
        'supplier_id' => $supplier->id,
        'location_id' => $location->id,
    ]);
    $line = PurchaseOrderItem::factory()->create([
        'purchase_order_id' => $order->id,
        'quantity' => 2,
        'unit_price' => 15000,
        'subtotal' => 30000,
    ]);
    $supplierInvoice = SupplierInvoiceService::generate(
        $supplier,
        $line->newCollection([$line]),
        now()->toDateString(),
        null,
        $admin->id
    );

    $payment = app(SupplierPaymentService::class)->record([
        'supplier_id' => $supplier->id,
        'payment_date' => now()->toDateString(),
        'account_id' => $bank->id,
        'method' => 'bank',
        'note' => 'First installment',
    ], [$supplierInvoice->id => 12000], $admin);

    $repUser = User::factory()->create(['name' => 'Kamal DSR']);
    DsrProfile::create([
        'user_id' => $repUser->id,
        'dsr_no' => 'DSR-0099',
        'representative_type' => 'dsr',
        'status' => 'active',
    ]);

    // 4. Supplier Payments CSV
    $spResponse = $this->get(route('supplier-payments.export'));
    $spResponse->assertOk();
    $spCsv = $spResponse->streamedContent();
    expect($spCsv)->toContain('SUPPLIER PAYMENTS REGISTER REPORT')
        ->and($spCsv)->toContain('SPAY-'.$payment->id)
        ->and($spCsv)->toContain('Realme BD')
        ->and($spCsv)->toContain($supplierInvoice->invoice_no)
        ->and($spCsv)->toContain('12000.00');

    $this->get(route('supplier-payments.index'))->assertOk()->assertSee('Export CSV');

    // 5. Supplier Dues CSV
    $sdResponse = $this->get(route('supplier-dues.export'));
    $sdResponse->assertOk();
    $sdCsv = $sdResponse->streamedContent();
    expect($sdCsv)->toContain('SUPPLIER DUE & INVOICES REPORT')
        ->and($sdCsv)->toContain($supplierInvoice->invoice_no)
        ->and($sdCsv)->toContain('Realme BD')
        ->and($sdCsv)->toContain('30000.00')
        ->and($sdCsv)->toContain('18000.00');

    $this->get(route('supplier-dues.index'))->assertOk()->assertSee('Export CSV');

    // 6. DSR Finance Ledger CSV
    $dsrResponse = $this->get(route('dsrs.finance.export'));
    $dsrResponse->assertOk();
    $dsrCsv = $dsrResponse->streamedContent();
    expect($dsrCsv)->toContain('FIELD REPRESENTATIVE (DSR / SR) FINANCE LEDGER REPORT')
        ->and($dsrCsv)->toContain('DSR-0099')
        ->and($dsrCsv)->toContain('Kamal DSR')
        ->and($dsrCsv)->toContain('GRAND TOTAL');

    $this->get(route('dsrs.finance.index'))->assertOk()->assertSee('Export CSV');
});
