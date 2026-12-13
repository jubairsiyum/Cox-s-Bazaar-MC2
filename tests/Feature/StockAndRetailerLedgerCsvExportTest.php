<?php

declare(strict_types=1);

use App\Enums\SalesInvoiceStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerCollection;
use App\Models\Location;
use App\Models\Product;
use App\Models\Retailer;
use App\Models\SalesInvoice;
use App\Models\Unit;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

it('exports full stock inventory and filtered stock inventory as a professional CSV', function () {
    actingAsSuperAdmin();

    $samsung = Brand::factory()->create(['name' => 'Samsung']);
    $vivo = Brand::factory()->create(['name' => 'Vivo']);
    $category = Category::factory()->create(['name' => 'Smartphone']);

    $samsungProduct = Product::factory()->create([
        'name' => 'Galaxy A55 5G',
        'brand_id' => $samsung->id,
        'category_id' => $category->id,
        'model' => 'A55',
        'storage' => '256GB',
        'color' => 'Iceblue',
        'purchase_price' => 35000,
        'sale_price' => 42000,
    ]);
    Unit::factory()->create([
        'product_id' => $samsungProduct->id,
        'quantity' => 10,
        'unit' => 'Pcs',
    ]);

    $vivoProduct = Product::factory()->create([
        'name' => 'Vivo Y28',
        'brand_id' => $vivo->id,
        'category_id' => $category->id,
        'model' => 'Y28',
        'storage' => '128GB',
        'color' => 'Agate Green',
        'purchase_price' => 16000,
        'sale_price' => 19500,
    ]);
    Unit::factory()->create([
        'product_id' => $vivoProduct->id,
        'quantity' => 2,
        'unit' => 'Pcs',
    ]);

    // Unfiltered export includes both products and summary totals.
    $allResponse = $this->get(route('stocks.export'));
    $allResponse->assertOk();
    expect((string) $allResponse->headers->get('content-type'))->toContain('text/csv');

    $allCsv = $allResponse->streamedContent();
    expect($allCsv)->toContain('STOCK INVENTORY REPORT')
        ->and($allCsv)->toContain('None (Full Stock Inventory)')
        ->and($allCsv)->toContain('Galaxy A55 5G')
        ->and($allCsv)->toContain('Vivo Y28')
        ->and($allCsv)->toContain('TOTAL')
        ->and($allCsv)->toContain('382000.00');

    // Filtered export (by brand & low stock) includes only matching rows.
    $filteredResponse = $this->get(route('stocks.export', [
        'brand_id' => $vivo->id,
        'stock_status' => 'low',
    ]));
    $filteredResponse->assertOk();

    $filteredCsv = $filteredResponse->streamedContent();
    expect($filteredCsv)->toContain('Brand: Vivo')
        ->and($filteredCsv)->toContain('Status: Low Stock')
        ->and($filteredCsv)->toContain('Vivo Y28')
        ->and($filteredCsv)->not->toContain('Galaxy A55 5G');

    // Stock index page displays Export CSV / Export Filtered CSV links.
    $this->get(route('stocks.index'))
        ->assertOk()
        ->assertSee('Export CSV')
        ->assertSee(route('stocks.export'), false);

    $this->get(route('stocks.index', ['brand_id' => $vivo->id]))
        ->assertOk()
        ->assertSee('Export Filtered CSV');
});

it('exports all retailers consolidated due ledger and single retailer ledger as professional CSVs', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create(['name' => 'Main Warehouse']);

    $customerOne = Customer::factory()->create(['name' => 'Cox Telecom', 'mobile' => '01711000111']);
    $retailerOne = Retailer::create([
        'customer_id' => $customerOne->id,
        'retailer_code' => 'RTL-000101',
        'status' => 'active',
    ]);

    $customerTwo = Customer::factory()->create(['name' => 'Teknaf Mobile Hub', 'mobile' => '01822000222']);
    $retailerTwo = Retailer::create([
        'customer_id' => $customerTwo->id,
        'retailer_code' => 'RTL-000102',
        'status' => 'active',
    ]);

    $invoiceOne = SalesInvoice::factory()->create([
        'customer_id' => $customerOne->id,
        'location_id' => $location->id,
        'invoice_date' => now()->subDays(2),
        'status' => SalesInvoiceStatus::Posted,
        'grand_total' => 50000,
        'paid_amount' => 20000,
    ]);

    $collectionOne = CustomerCollection::create([
        'customer_id' => $customerOne->id,
        'location_id' => $location->id,
        'collection_date' => now()->subDay(),
        'amount' => 20000,
        'method' => 'cash',
    ]);
    $collectionOne->allocations()->create([
        'sales_invoice_id' => $invoiceOne->id,
        'amount' => 20000,
    ]);

    $invoiceTwo = SalesInvoice::factory()->create([
        'customer_id' => $customerTwo->id,
        'location_id' => $location->id,
        'invoice_date' => now()->subDay(),
        'status' => SalesInvoiceStatus::Posted,
        'grand_total' => 30000,
        'paid_amount' => 0,
    ]);

    // Consolidated All Retailers Ledger CSV
    $allLedgerResponse = $this->get(route('retailers.ledger.export'));
    $allLedgerResponse->assertOk();
    expect((string) $allLedgerResponse->headers->get('content-type'))->toContain('text/csv');

    $allLedgerCsv = $allLedgerResponse->streamedContent();
    expect($allLedgerCsv)->toContain('ALL RETAILERS CONSOLIDATED DUE LEDGER REPORT')
        ->and($allLedgerCsv)->toContain('SECTION 1: RETAILER SUMMARY OVERVIEW')
        ->and($allLedgerCsv)->toContain('SECTION 2: DETAILED LEDGER ENTRIES (ALL RETAILERS)')
        ->and($allLedgerCsv)->toContain('RTL-000101')
        ->and($allLedgerCsv)->toContain('Cox Telecom')
        ->and($allLedgerCsv)->toContain('RTL-000102')
        ->and($allLedgerCsv)->toContain('Teknaf Mobile Hub')
        ->and($allLedgerCsv)->toContain($invoiceOne->invoice_no)
        ->and($allLedgerCsv)->toContain($collectionOne->collection_no)
        ->and($allLedgerCsv)->toContain($invoiceTwo->invoice_no)
        ->and($allLedgerCsv)->toContain('GRAND TOTAL')
        ->and($allLedgerCsv)->toContain('60000.00');

    // Single Retailer Ledger CSV
    $singleResponse = $this->get(route('retailers.ledger.single-export', $retailerOne));
    $singleResponse->assertOk();

    $singleCsv = $singleResponse->streamedContent();
    expect($singleCsv)->toContain('RETAILER DUE LEDGER STATEMENT')
        ->and($singleCsv)->toContain('RTL-000101')
        ->and($singleCsv)->toContain('Cox Telecom')
        ->and($singleCsv)->toContain($invoiceOne->invoice_no)
        ->and($singleCsv)->toContain('30000.00');

    // UI pages render Export CSV buttons.
    $this->get(route('retailers.index'))
        ->assertOk()
        ->assertSee('Export All Ledgers CSV');

    $this->get(route('retailers.ledger', $retailerOne))
        ->assertOk()
        ->assertSee('Export CSV')
        ->assertSee('All Retailers Ledger CSV');
});
