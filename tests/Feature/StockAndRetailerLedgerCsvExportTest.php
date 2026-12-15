<?php

declare(strict_types=1);

use App\Enums\SalesInvoiceStatus;
use App\Enums\StockMovementType;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerCollection;
use App\Models\Location;
use App\Models\Product;
use App\Models\Retailer;
use App\Models\SalesInvoice;
use App\Models\StockMovement;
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

it('renders a printable Stock Overview Sheet with brand grouping, variant, color, closing stock, and total value', function () {
    actingAsSuperAdmin();

    $realme = Brand::factory()->create(['name' => 'Realme']);
    $oppo = Brand::factory()->create(['name' => 'OPPO']);
    $category = Category::factory()->create(['name' => 'Smartphone']);

    $inStockRealme = Product::factory()->create([
        'name' => 'Realme C100i',
        'brand_id' => $realme->id,
        'category_id' => $category->id,
        'storage' => '4/128GB',
        'color' => 'Ocean Blue',
        'purchase_price' => 12000,
    ]);
    Unit::factory()->create(['product_id' => $inStockRealme->id, 'quantity' => 5, 'unit' => 'Pcs']);

    $zeroStockRealme = Product::factory()->create([
        'name' => 'Realme Note 60x',
        'brand_id' => $realme->id,
        'category_id' => $category->id,
        'storage' => '4/64GB',
        'color' => 'Marble Black',
        'purchase_price' => 10000,
    ]);
    Unit::factory()->create(['product_id' => $zeroStockRealme->id, 'quantity' => 0, 'unit' => 'Pcs']);

    $inStockOppo = Product::factory()->create([
        'name' => 'OPPO Reno 15F 5G',
        'brand_id' => $oppo->id,
        'category_id' => $category->id,
        'storage' => '8/256GB',
        'color' => 'Twilight Grey',
        'purchase_price' => 30000,
    ]);
    Unit::factory()->create(['product_id' => $inStockOppo->id, 'quantity' => 2, 'unit' => 'Pcs']);

    // Default view shows available inventory (qty > 0) only, excludes zero-stock.
    $this->get(route('stocks.overview-sheet'))
        ->assertOk()
        ->assertSee('Stock Overview Sheet')
        ->assertSee('Realme')
        ->assertSee('Realme C100i')
        ->assertSee('4/128GB')
        ->assertSee('Ocean Blue')
        ->assertSee('60,000.00')
        ->assertSee('OPPO')
        ->assertSee('OPPO Reno 15F 5G')
        ->assertSee('8/256GB')
        ->assertSee('Twilight Grey')
        ->assertSee('120,000.00')
        ->assertDontSee('Realme Note 60x');

    // Including zero-stock items brings Realme Note 60x onto the sheet.
    $this->get(route('stocks.overview-sheet', ['include_zero' => 1]))
        ->assertOk()
        ->assertSee('Realme Note 60x');

    // Brand filter scopes the sheet and updates its title.
    $this->get(route('stocks.overview-sheet', ['brand_id' => $realme->id]))
        ->assertOk()
        ->assertSee('Realme Stock Overview Sheet')
        ->assertSee('Realme C100i')
        ->assertDontSee('OPPO Reno 15F 5G');

    // Stocks index page exposes the Stock Overview Sheet button.
    $this->get(route('stocks.index'))
        ->assertOk()
        ->assertSee('Stock Overview Sheet')
        ->assertSee(route('stocks.overview-sheet'), false);
});

it('reconciles Opening Stock, Received, Total, Issued/Sold, and Closing Stock on the Stock Overview Sheet', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create(['name' => 'Main Warehouse']);
    $realme = Brand::factory()->create(['name' => 'Realme']);
    $category = Category::factory()->create(['name' => 'Smartphone']);

    // Product with 10 opening -> +4 received today -> -3 sold today => 11 closing
    $product = Product::factory()->create([
        'name' => 'Realme 15 Pro',
        'brand_id' => $realme->id,
        'category_id' => $category->id,
        'storage' => '12/256GB',
        'color' => 'Titan Silver',
        'purchase_price' => 25000,
    ]);
    $unit = Unit::factory()->create(['product_id' => $product->id, 'quantity' => 11, 'unit' => 'Pcs']);

    StockMovement::create([
        'unit_id' => $unit->id,
        'location_id' => $location->id,
        'type' => StockMovementType::Restock,
        'quantity' => 4,
        'quantity_after' => 14,
        'note' => 'Purchase receipt',
    ]);
    StockMovement::create([
        'unit_id' => $unit->id,
        'location_id' => $location->id,
        'type' => StockMovementType::Sale,
        'quantity' => -3,
        'quantity_after' => 11,
        'note' => 'POS sale',
    ]);

    // Product that started at 0, received 2 today, sold 2 today => 0 closing (must still appear today!)
    $soldOutProduct = Product::factory()->create([
        'name' => 'Realme C55',
        'brand_id' => $realme->id,
        'category_id' => $category->id,
        'storage' => '6/128GB',
        'color' => 'Sunshower',
        'purchase_price' => 15000,
    ]);
    $soldOutUnit = Unit::factory()->create(['product_id' => $soldOutProduct->id, 'quantity' => 0, 'unit' => 'Pcs']);

    StockMovement::create([
        'unit_id' => $soldOutUnit->id,
        'location_id' => $location->id,
        'type' => StockMovementType::Restock,
        'quantity' => 2,
        'quantity_after' => 2,
    ]);
    StockMovement::create([
        'unit_id' => $soldOutUnit->id,
        'location_id' => $location->id,
        'type' => StockMovementType::Sale,
        'quantity' => -2,
        'quantity_after' => 0,
    ]);

    $response = $this->get(route('stocks.overview-sheet'));
    $response->assertOk()
        ->assertSee('Opening')
        ->assertSee('Received')
        ->assertSee('Issued')
        ->assertSee('Balance')
        ->assertSee('Realme 15 Pro')
        ->assertSee('12/256GB · Titan Silver')
        ->assertSee('Realme C55')
        ->assertSee('275,000.00')
        ->assertDontSee('>Note<', false);

    // Verify exact reconciled view data: Opening 10 + Received 6 = Total 16 - Issued 5 = Closing 11
    $response->assertViewHas('grandOpeningQty', 10);
    $response->assertViewHas('grandReceivedQty', 6);
    $response->assertViewHas('grandTotalAvailableQty', 16);
    $response->assertViewHas('grandIssuedQty', 5);
    $response->assertViewHas('grandClosingQty', 11);
    $response->assertViewHas('grandTotalValue', 275000.0);
});

it('defaults the Stock Overview Sheet to the logged-in user branch and scopes quantities accurately', function () {
    Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $branchA = Location::factory()->create(['name' => 'Coxs Bazar Outlet']);
    $branchB = Location::factory()->create(['name' => 'Teknaf Outlet']);

    $user = actingAsSuperAdmin();
    $user->update(['branch_id' => $branchA->id]);

    $brand = Brand::factory()->create(['name' => 'Samsung']);
    $category = Category::factory()->create(['name' => 'Smartphone']);
    $product = Product::factory()->create([
        'name' => 'Galaxy A55',
        'brand_id' => $brand->id,
        'category_id' => $category->id,
        'storage' => '8/256GB',
        'color' => 'Navy',
        'purchase_price' => 30000,
    ]);
    $unit = Unit::factory()->create(['product_id' => $product->id, 'quantity' => 0, 'unit' => 'Pcs']);

    // 4 opening - 1 sold => 3 balance at Branch A
    StockMovement::create([
        'unit_id' => $unit->id,
        'location_id' => $branchA->id,
        'type' => StockMovementType::Opening,
        'quantity' => 4,
        'quantity_after' => 4,
    ]);
    StockMovement::create([
        'unit_id' => $unit->id,
        'location_id' => $branchA->id,
        'type' => StockMovementType::Sale,
        'quantity' => -1,
        'quantity_after' => 3,
    ]);

    // 7 units at Branch B
    StockMovement::create([
        'unit_id' => $unit->id,
        'location_id' => $branchB->id,
        'type' => StockMovementType::Opening,
        'quantity' => 7,
        'quantity_after' => 7,
    ]);

    // Global combined stock across Branch A (3) + Branch B (7) = 10
    $unit->updateQuietly(['quantity' => 10]);

    // Default overview uses logged-in user's branch (Branch A: Opening 4, Issued 1, Balance 3)
    $defaultRes = $this->get(route('stocks.overview-sheet'));
    $defaultRes->assertOk()
        ->assertSee('Scope: Coxs Bazar Outlet')
        ->assertViewHas('selectedBranchId', $branchA->id)
        ->assertViewHas('grandOpeningQty', 4)
        ->assertViewHas('grandIssuedQty', 1)
        ->assertViewHas('grandClosingQty', 3)
        ->assertViewHas('grandTotalValue', 90000.0);

    // Switching explicitly to Branch B shows only Branch B's 7 units
    $branchBRes = $this->get(route('stocks.overview-sheet', ['branch' => $branchB->id]));
    $branchBRes->assertOk()
        ->assertSee('Scope: Teknaf Outlet')
        ->assertViewHas('grandClosingQty', 7)
        ->assertViewHas('grandTotalValue', 210000.0);

    // Switching to "all" shows combined global 10 units
    $allRes = $this->get(route('stocks.overview-sheet', ['branch' => 'all']));
    $allRes->assertOk()
        ->assertSee('Scope: All Branches')
        ->assertViewHas('grandClosingQty', 10);
});
