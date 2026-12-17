<?php

declare(strict_types=1);

use App\Enums\ProductUnitStatus;
use App\Enums\SalesInvoiceStatus;
use App\Enums\StockTransferStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\SalesInvoice;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\InvoicePdfService;
use App\Services\InvoiceSequenceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\ShopSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
    $this->seed(ShopSeeder::class);
});

it('seeds 1 main warehouse and 5 brand shops idempotently with branding and templates', function () {
    $expected = [
        Location::MAIN_WAREHOUSE_NAME => ['prefix' => 'CMC', 'template' => 'cmc'],
        'Realme Store' => ['prefix' => 'RLM', 'template' => 'realme'],
        'Tecno Store' => ['prefix' => 'TCN', 'template' => 'tecno'],
        'OPPO Store' => ['prefix' => 'OPP', 'template' => 'oppo'],
        'S.A Mobile World' => ['prefix' => 'SAM', 'template' => 'classic'],
        'Bismillah Telecom' => ['prefix' => 'BSM', 'template' => 'classic'],
    ];

    // Re-running the seeder must not duplicate rows.
    $this->seed(ShopSeeder::class);

    foreach ($expected as $name => $meta) {
        $shops = Location::where('name', $name)->get();

        expect($shops)->toHaveCount(1);
        expect($shops->first()->invoice_prefix)->toBe($meta['prefix']);
        expect($shops->first()->invoice_template)->toBe($meta['template']);
        expect($shops->first()->primary_color)->not->toBeNull();
        expect($shops->first()->vat_no)->not->toBeNull();
        expect($shops->first()->logo)->not->toBeNull();
    }
});

it('generates independent unique sequential invoice numbers per shop', function () {
    $realme = Location::where('name', 'Realme Store')->firstOrFail();
    $tecno = Location::where('name', 'Tecno Store')->firstOrFail();
    $oppo = Location::where('name', 'OPPO Store')->firstOrFail();

    $r1 = SalesInvoice::factory()->create(['location_id' => $realme->id]);
    $r2 = SalesInvoice::factory()->create(['location_id' => $realme->id]);
    $t1 = SalesInvoice::factory()->create(['location_id' => $tecno->id]);
    $o1 = SalesInvoice::factory()->create(['location_id' => $oppo->id]);
    $r3 = SalesInvoice::factory()->create(['location_id' => $realme->id]);

    expect($r1->invoice_no)->toBe('RLM-000001')
        ->and($r2->invoice_no)->toBe('RLM-000002')
        ->and($r3->invoice_no)->toBe('RLM-000003')
        ->and($t1->invoice_no)->toBe('TCN-000001')
        ->and($o1->invoice_no)->toBe('OPP-000001');

    expect(DB::table('invoice_sequences')->where('shop_id', $realme->id)->value('last_number'))->toBe(3)
        ->and(DB::table('invoice_sequences')->where('shop_id', $tecno->id)->value('last_number'))->toBe(1)
        ->and(DB::table('invoice_sequences')->where('shop_id', $oppo->id)->value('last_number'))->toBe(1);
});

it('rejects sequence generation for a shop without an invoice prefix', function () {
    $shop = Location::factory()->create(['invoice_prefix' => null]);

    expect(fn () => app(InvoiceSequenceService::class)->next($shop))
        ->toThrow(InvalidArgumentException::class);
});

it('freezes the shop snapshot at invoice creation and renders from the snapshot rather than live shop data', function () {
    $shop = Location::where('name', 'S.A Mobile World')->firstOrFail();
    $customer = Customer::factory()->create(['name' => 'মোহাম্মদ রফিকুল ইসলাম']);

    $invoice = SalesInvoice::factory()->create([
        'location_id' => $shop->id,
        'customer_id' => $customer->id,
        'subtotal' => 15000,
        'grand_total' => 15000,
    ]);

    expect($invoice->shop_snapshot)->toMatchArray([
        'name' => 'S.A Mobile World',
        'address' => "Main Road, Cox's Bazar.",
        'logo' => 'images/branding/sa-mobile-world.svg',
        'vat_no' => 'BIN-000000005',
        'template' => 'classic',
    ]);

    // Mutate live shop branding after invoice creation.
    $shop->update([
        'name' => 'Renamed Shop Name',
        'address' => '999 Completely New Road',
        'vat_no' => 'BIN-999999999',
        'invoice_template' => 'oppo',
        'settings' => ['display_name' => 'Renamed Shop Name'],
    ]);

    $invoice->refresh();
    $pdfService = app(InvoicePdfService::class);
    $html = $pdfService->html($invoice);

    expect($invoice->shop_snapshot['name'])->toBe('S.A Mobile World')
        ->and($invoice->shop_snapshot['vat_no'])->toBe('BIN-000000005')
        ->and($invoice->shop_snapshot['template'])->toBe('classic');

    expect($html)
        ->toContain('S.A Mobile World')
        ->toContain('BIN-000000005')
        ->toContain('মোহাম্মদ রফিকুল ইসলাম')
        ->not->toContain('Renamed Shop Name')
        ->not->toContain('BIN-999999999');

    // Direct overwrite of the stored snapshot is blocked.
    expect(fn () => $invoice->update(['shop_snapshot' => ['name' => 'Tampered']]))
        ->toThrow(LogicException::class, 'Invoice shop snapshot is immutable.');
});

it('selects the configured template per shop and falls back to classic for unknown templates', function () {
    $pdfService = app(InvoicePdfService::class);

    $cases = [
        Location::MAIN_WAREHOUSE_NAME => ['view' => 'invoices.cmc', 'marker' => 'Bazar Mobile Center-2'],
        'Realme Store' => ['view' => 'invoices.realme', 'marker' => 'REALME STORE'],
        'Tecno Store' => ['view' => 'invoices.tecno', 'marker' => 'TECNO STORE'],
        'OPPO Store' => ['view' => 'invoices.oppo', 'marker' => 'BRANDSHOP'],
        'S.A Mobile World' => ['view' => 'invoices.classic', 'marker' => 'S.A Mobile World'],
        'Bismillah Telecom' => ['view' => 'invoices.classic', 'marker' => 'Bismillah Telecom'],
    ];

    foreach ($cases as $shopName => $expected) {
        $shop = Location::where('name', $shopName)->firstOrFail();
        $invoice = SalesInvoice::factory()->create([
            'location_id' => $shop->id,
            'subtotal' => 5000,
            'grand_total' => 5000,
        ]);

        expect($pdfService->viewName($invoice->shop_snapshot['template']))->toBe($expected['view']);
        expect($pdfService->html($invoice))->toContain($expected['marker']);
    }

    expect($pdfService->viewName('non-existent-template'))->toBe('invoices.classic')
        ->and($pdfService->viewName(null))->toBe('invoices.classic')
        ->and($pdfService->viewName('../etc/passwd'))->toBe('invoices.classic');
});

it('renders the customized brand template on the sales invoice print route', function () {
    actingAsSuperAdmin();

    $realme = Location::where('name', 'Realme Store')->firstOrFail();
    $oppo = Location::where('name', 'OPPO Store')->firstOrFail();

    $realmeInvoice = SalesInvoice::factory()->create(['location_id' => $realme->id, 'grand_total' => 12000]);
    $oppoInvoice = SalesInvoice::factory()->create(['location_id' => $oppo->id, 'grand_total' => 18000]);

    $this->get(route('sales-invoices.print', $realmeInvoice))
        ->assertOk()
        ->assertSee('REALME STORE')
        ->assertSee($realmeInvoice->invoice_no)
        ->assertSee('Print / Save as PDF')
        ->assertSee(route('sales-invoices.pdf', $realmeInvoice), false);

    $this->get(route('sales-invoices.print', $oppoInvoice))
        ->assertOk()
        ->assertSee('BRANDSHOP')
        ->assertSee($oppoInvoice->invoice_no);
});

it('serves admin invoice previews for all templates and rejects unknown templates or unauthorized users', function () {
    $this->get('/admin/invoices/preview/classic')->assertRedirect(route('login'));

    $regularUser = User::factory()->create();
    $this->actingAs($regularUser)
        ->get('/admin/invoices/preview/classic')
        ->assertForbidden();

    actingAsSuperAdmin();

    foreach (['cmc', 'walton', 'realme', 'tecno', 'oppo', 'classic', 'delivery-challan'] as $template) {
        $this->get("/admin/invoices/preview/{$template}")
            ->assertOk()
            ->assertSee('Noto Sans Bengali');
    }

    $this->get('/admin/invoices/preview/unknown-template')->assertNotFound();
});

it('shows all invoice templates on branch creation and auto-replaces shop details on live preview and created invoices', function () {
    actingAsSuperAdmin();

    $this->get(route('branches.create'))
        ->assertOk()
        ->assertSee('Select Invoice Template')
        ->assertSee('Live Template Preview')
        ->assertSee('data-template-card="classic"', false)
        ->assertSee('data-template-card="cmc"', false)
        ->assertSee('data-template-card="walton"', false)
        ->assertSee('data-template-card="realme"', false)
        ->assertSee('data-template-card="tecno"', false)
        ->assertSee('data-template-card="oppo"', false);

    // Live preview overrides replace shop name, address, phone, and prefix across templates.
    foreach (['classic', 'cmc', 'walton', 'realme', 'tecno', 'oppo'] as $template) {
        $response = $this->get(route('admin.invoices.preview', [
            'template' => $template,
            'name' => 'Coxs Gadget Point',
            'address' => 'Kolatoli Marine Drive, Coxs Bazar',
            'phone' => '01799-887766',
            'invoice_prefix' => 'CGP',
        ]))
            ->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertSee('Kolatoli Marine Drive, Coxs Bazar')
            ->assertSee('01799-887766')
            ->assertSee('CGP-000001');

        expect(stripos($response->getContent(), 'Coxs Gadget Point'))->not->toBeFalse();
    }

    // Creating a new branch with an assigned template persists branding and auto-populates invoices.
    $this->post(route('branches.store'), [
        'name' => 'Marine Gadget House',
        'code' => 'MGH01',
        'type' => 'brand_shop',
        'status' => 'active',
        'address' => 'Sugandha Point, Coxs Bazar',
        'phone' => '01855-443322',
        'email' => 'marine@example.com',
        'vat_no' => 'BIN-88776655',
        'invoice_prefix' => 'MGH',
        'invoice_template' => 'realme',
        'primary_color' => '#1e3a8a',
        'secondary_color' => '#b45309',
        'invoice_tagline' => 'Authorized Mobile Hub',
    ])->assertRedirect(route('branches.index'));

    $branch = Location::where('code', 'MGH01')->firstOrFail();
    expect($branch->invoice_template)->toBe('realme')
        ->and($branch->invoice_prefix)->toBe('MGH');

    $invoice = SalesInvoice::factory()->create([
        'location_id' => $branch->id,
        'grand_total' => 25000,
    ]);

    expect($invoice->invoice_no)->toBe('MGH-000001');

    $this->get(route('sales-invoices.print', $invoice))
        ->assertOk()
        ->assertSee('Marine Gadget House')
        ->assertSee('Sugandha Point, Coxs Bazar')
        ->assertSee('01855-443322')
        ->assertSee('Authorized Mobile Hub')
        ->assertSee('MGH-000001');
});

it('omits internal POS sale markers from printed invoices', function () {
    actingAsSuperAdmin();

    $realme = Location::where('name', 'Realme Store')->firstOrFail();
    $unit = Unit::factory()->create(['quantity' => 10]);

    $invoice = SalesInvoice::factory()->posted()->create([
        'location_id' => $realme->id,
        'note' => 'POS sale',
        'grand_total' => 25000,
        'paid_amount' => 25000,
    ]);
    $invoice->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 1,
        'unit_price' => 25000,
        'discount' => 0,
        'subtotal' => 25000,
    ]);

    $this->get(route('sales-invoices.print', $invoice))
        ->assertOk()
        ->assertDontSee('POS sale');
});

it('renders the delivery challan for warehouse to shop transfers with IMEIs and total quantity', function () {
    $warehouse = Location::where('name', Location::MAIN_WAREHOUSE_NAME)->firstOrFail();
    $realme = Location::where('name', 'Realme Store')->firstOrFail();
    $product = Product::factory()->create(['name' => 'Realme C67 4G']);
    $unit = Unit::factory()->create(['product_id' => $product->id, 'quantity' => 10]);

    $transfer = StockTransfer::create([
        'transfer_date' => now(),
        'status' => StockTransferStatus::InTransit,
        'from_location_id' => $warehouse->id,
        'to_location_id' => $realme->id,
        'total_amount' => 35980,
        'additional_notes' => 'পণ্য বুঝে নেওয়ার সময় গণনা করে দেখুন।',
    ]);

    $item = $transfer->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 2,
        'requested_quantity' => 2,
        'dispatched_quantity' => 2,
        'received_quantity' => 0,
        'unit_price' => 17990,
        'subtotal' => 35980,
    ]);

    $pu1 = ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => $warehouse->id,
        'imei_1' => '867530912345678',
    ]);
    $pu2 = ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => $warehouse->id,
        'imei_1' => '867530912345686',
    ]);
    $item->productUnits()->attach([$pu1->id, $pu2->id]);

    $html = app(InvoicePdfService::class)->challanHtml($transfer);

    expect($html)
        ->toContain('Delivery')
        ->toContain('Challan')
        ->toContain($transfer->reference_no)
        ->toContain('Main Warehouse')
        ->toContain('Realme Store')
        ->toContain('Realme C67 4G')
        ->toContain('867530912345678')
        ->toContain('867530912345686')
        ->toContain('পণ্য বুঝে নেওয়ার সময় গণনা করে দেখুন।');
});

it('shows the PAID seal on fully paid posted e-Invoices across all templates', function () {
    $pdfService = app(InvoicePdfService::class);
    $shopNames = [
        'S.A Mobile World',
        Location::MAIN_WAREHOUSE_NAME,
        'Realme Store',
        'Tecno Store',
        'OPPO Store',
    ];

    foreach ($shopNames as $shopName) {
        $shop = Location::where('name', $shopName)->firstOrFail();

        $paidInvoice = SalesInvoice::factory()->posted()->create([
            'location_id' => $shop->id,
            'subtotal' => 15000,
            'grand_total' => 15000,
            'paid_amount' => 15000,
        ]);

        $html = $pdfService->html($paidInvoice);

        expect($html)
            ->toContain('data-paid-seal="true"')
            ->toContain('PAID')
            ->toContain('SETTLED');
    }

    // Also verify via the browser print endpoint
    actingAsSuperAdmin();
    $realme = Location::where('name', 'Realme Store')->firstOrFail();
    $paidInvoice = SalesInvoice::factory()->posted()->create([
        'location_id' => $realme->id,
        'subtotal' => 20000,
        'grand_total' => 20000,
        'paid_amount' => 20000,
    ]);

    $this->get(route('sales-invoices.print', $paidInvoice))
        ->assertOk()
        ->assertSee('data-paid-seal="true"', false)
        ->assertSee('SETTLED');
});

it('omits the PAID seal on unpaid, partial, draft, and voided e-Invoices', function () {
    $pdfService = app(InvoicePdfService::class);
    $shop = Location::where('name', 'S.A Mobile World')->firstOrFail();

    // 1. Posted + Unpaid (Due)
    $dueInvoice = SalesInvoice::factory()->posted()->create([
        'location_id' => $shop->id,
        'subtotal' => 15000,
        'grand_total' => 15000,
        'paid_amount' => 0,
    ]);

    expect($pdfService->html($dueInvoice))
        ->not->toContain('data-paid-seal="true"')
        ->toContain('<span class="status DUE">DUE</span>');

    // 2. Posted + Partial
    $partialInvoice = SalesInvoice::factory()->posted()->create([
        'location_id' => $shop->id,
        'subtotal' => 15000,
        'grand_total' => 15000,
        'paid_amount' => 5000,
    ]);

    expect($pdfService->html($partialInvoice))
        ->not->toContain('data-paid-seal="true"')
        ->toContain('<span class="status PARTIAL">PARTIAL</span>');

    // 3. Draft (even with 0 due)
    $draftInvoice = SalesInvoice::factory()->create([
        'location_id' => $shop->id,
        'status' => SalesInvoiceStatus::Draft,
        'subtotal' => 15000,
        'grand_total' => 15000,
        'paid_amount' => 15000,
    ]);

    expect($pdfService->html($draftInvoice))
        ->not->toContain('data-paid-seal="true"')
        ->toContain('<span class="status DRAFT">DRAFT</span>');

    // 4. Voided (due_amount is 0, payment_status is Cancelled)
    $voidedInvoice = SalesInvoice::factory()->create([
        'location_id' => $shop->id,
        'status' => SalesInvoiceStatus::Voided,
        'subtotal' => 15000,
        'grand_total' => 15000,
        'paid_amount' => 0,
    ]);

    expect($pdfService->html($voidedInvoice))
        ->not->toContain('data-paid-seal="true"')
        ->toContain('<span class="status CANCELLED">CANCELLED</span>');
});

it('displays IMEI 1, IMEI 2, and available product parameters on e-Invoice line items', function () {
    $shop = Location::where('name', 'OPPO Store')->firstOrFail();
    $brand = Brand::factory()->create(['name' => 'OPPO']);
    $category = Category::factory()->create(['name' => 'Smartphone']);
    $product = Product::factory()->create([
        'name' => 'OPPO Reno 12',
        'brand_id' => $brand->id,
        'category_id' => $category->id,
        'model' => 'CPH2625',
        'storage' => '12GB/256GB',
        'color' => 'Astro Silver',
        'product_id' => 'PRD-9012',
        'barcode' => '6932169390123',
    ]);
    $unit = Unit::factory()->for($product)->create(['quantity' => 5]);

    ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => $shop->id,
        'status' => ProductUnitStatus::Sold,
        'imei_1' => '867530911112222',
        'imei_2' => '867530933334444',
    ]);

    $invoice = SalesInvoice::factory()->posted()->create([
        'location_id' => $shop->id,
        'subtotal' => 45000,
        'grand_total' => 45000,
        'paid_amount' => 45000,
        'note' => 'Gift box included | IMEI: 867530911112222',
    ]);

    $invoice->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 1,
        'unit_price' => 45000,
        'discount' => 0,
        'subtotal' => 45000,
    ]);

    $html = app(InvoicePdfService::class)->html($invoice);

    expect($html)
        ->toContain('OPPO Reno 12')
        ->toContain('Brand: OPPO')
        ->toContain('Model: CPH2625')
        ->toContain('Storage: 12GB/256GB')
        ->toContain('Color: Astro Silver')
        ->toContain('Category: Smartphone')
        ->toContain('SKU: PRD-9012')
        ->toContain('Barcode: 6932169390123')
        ->toContain('IMEI: 867530911112222 / 867530933334444')
        ->toContain('Gift box included')
        ->toContain('data-paid-seal="true"');
});

it('auto-allocates and displays IMEI on e-Invoices even when sold without scanning IMEI on POS or via fallback', function () {
    actingAsSuperAdmin();

    $shop = Location::where('name', 'Realme Store')->firstOrFail();
    $product = Product::factory()->create(['name' => 'Realme 12 Pro', 'sale_price' => 32000]);
    $unit = Unit::factory()->for($product)->create(['quantity' => 5]);
    stockAtLocation($unit, 5, $shop->id);

    $device = ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => $shop->id,
        'status' => ProductUnitStatus::InStock,
        'imei_1' => '358888111122223',
        'imei_2' => '358888111122224',
    ]);

    // POS checkout WITHOUT product_unit_ids (tapping product card directly)
    $this->post(route('pos.store'), [
        'location_id' => $shop->id,
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 32000, 'discount' => 0],
        ],
    ])->assertRedirect(route('pos.index'));

    $invoice = SalesInvoice::latest('id')->firstOrFail();
    expect($device->fresh()->status)->toBe(ProductUnitStatus::Sold);

    $html = app(InvoicePdfService::class)->html($invoice);
    expect($html)
        ->toContain('Realme 12 Pro')
        ->toContain('IMEI: 358888111122223 / 358888111122224');

    // Historical invoice with null note also falls back to product IMEI
    $invoice->update(['note' => null]);
    $fallbackHtml = app(InvoicePdfService::class)->html($invoice->fresh());
    expect($fallbackHtml)->toContain('IMEI: 358888111122223 / 358888111122224');
});

it('renders the Main Warehouse A4 Purchase Invoice e-Invoice with product specs and IMEI 1', function () {
    $admin = actingAsSuperAdmin();
    $warehouse = Location::where('name', Location::MAIN_WAREHOUSE_NAME)->firstOrFail();
    $supplier = Supplier::factory()->create(['name' => 'Global Mobile Distributors', 'mobile' => '01711-000999']);

    $this->actingAs($admin)->post(route('purchase-orders.store'), [
        'order_date' => now()->format('Y-m-d\TH:i'),
        'supplier_id' => $supplier->id,
        'location_id' => $warehouse->id,
        'tax_rate' => 0,
        'items' => [
            [
                'brand_name' => 'Xiaomi',
                'model' => 'Redmi Note 14',
                'storage' => '8GB/256GB',
                'color' => 'Midnight Black',
                'quantity' => 2,
                'unit_price' => 24500,
                'imeis' => ['354321098765431', '354321098765432'],
            ],
        ],
    ])->assertRedirect(route('purchase-invoices.index'));

    $order = PurchaseOrder::latest('id')->firstOrFail();

    $this->actingAs($admin)
        ->get(route('purchase-invoices.show', $order))
        ->assertOk()
        ->assertSee(route('purchase-invoices.print', $order), false);

    $this->actingAs($admin)
        ->get(route('purchase-invoices.print', $order))
        ->assertOk()
        ->assertSee('Purchase Invoice')
        ->assertSee("Cox's Bazar Mobile Center-2")
        ->assertSee('Global Mobile Distributors')
        ->assertSee('Xiaomi Redmi Note 14')
        ->assertSee('Storage: 8GB/256GB')
        ->assertSee('Color: Midnight Black')
        ->assertSee('IMEI 1: 354321098765431, 354321098765432');
});

it('shows branch products with IMEIs and specs on sales-orders/create for super admin and generates the real e-Invoice', function () {
    $admin = actingAsSuperAdmin();
    $warehouse = Location::where('name', Location::MAIN_WAREHOUSE_NAME)->firstOrFail();
    $brand = Brand::factory()->create(['name' => 'Samsung']);
    $product = Product::factory()->create([
        'name' => 'Samsung Galaxy A35',
        'brand_id' => $brand->id,
        'model' => 'SM-A356E',
        'storage' => '8GB/128GB',
        'color' => 'Awesome Navy',
        'sale_price' => 36000,
        'location_id' => $warehouse->id,
    ]);
    $unit = Unit::factory()->for($product)->create(['quantity' => 3]);
    stockAtLocation($unit, 3, $warehouse->id);

    $device = ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => $warehouse->id,
        'status' => ProductUnitStatus::InStock,
        'imei_1' => '356666777788881',
    ]);

    // 1. /sales-orders/create preloads products with IMEI & specs for Super Admin
    $this->actingAs($admin)
        ->get(route('sales-orders.create'))
        ->assertOk()
        ->assertSee('Samsung Galaxy A35')
        ->assertSee('356666777788881')
        ->assertDontSee('No branch is assigned to your account.');

    // 2. Search by IMEI returns the matching product with specs & IMEIs
    $this->actingAs($admin)
        ->getJson(route('sales-orders.search-units', ['search' => '356666777788881']))
        ->assertOk()
        ->assertJsonCount(1, 'units')
        ->assertJsonPath('units.0.brand_name', 'Samsung')
        ->assertJsonPath('units.0.model', 'SM-A356E')
        ->assertJsonPath('units.0.storage', '8GB/128GB')
        ->assertJsonPath('units.0.color', 'Awesome Navy')
        ->assertJsonPath('units.0.imeis.0', '356666777788881');

    // 3. Create & confirm payment -> generates real e-Invoice with PAID seal + IMEI
    $this->actingAs($admin)->post(route('sales-orders.store'), [
        'order_date' => now()->format('Y-m-d\TH:i'),
        'customer_name' => 'Hasan Mahmud',
        'mobile_no' => '01811223344',
        'tax_rate' => 0,
        'confirm_and_invoice' => 1,
        'payment_method' => 'cash',
        'amount_received' => 36000,
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 36000, 'discount' => 0],
        ],
    ])->assertRedirect();

    $invoice = SalesInvoice::latest('id')->firstOrFail();
    expect($device->fresh()->status)->toBe(ProductUnitStatus::Sold);

    $this->actingAs($admin)
        ->get(route('sales-invoices.print', $invoice))
        ->assertOk()
        ->assertSee('Samsung Galaxy A35')
        ->assertSee('356666777788881')
        ->assertSee('data-paid-seal="true"', false);
});

it('carries forward a retailer previous outstanding due onto subsequent sales invoices without double counting', function () {
    $admin = User::factory()->create();
    $admin->assignRole('Super Admin');

    $warehouse = Location::where('name', Location::MAIN_WAREHOUSE_NAME)->firstOrFail();
    $retailer = Customer::factory()->create(['name' => 'Teknaf Mobile Point', 'mobile' => '01819000111']);
    $sameDay = now();

    // First due invoice on the same day: 25,000 total, 0 paid => 25,000 due
    $first = SalesInvoice::factory()->create([
        'location_id' => $warehouse->id,
        'customer_id' => $retailer->id,
        'invoice_date' => $sameDay,
        'status' => SalesInvoiceStatus::Posted,
        'subtotal' => 25000,
        'grand_total' => 25000,
        'paid_amount' => 0,
        'due_amount' => 25000,
    ]);

    // Second due invoice on the exact same day: 15,000 total, 5,000 paid => 10,000 current due
    $second = SalesInvoice::factory()->create([
        'location_id' => $warehouse->id,
        'customer_id' => $retailer->id,
        'invoice_date' => $sameDay,
        'status' => SalesInvoiceStatus::Posted,
        'subtotal' => 15000,
        'grand_total' => 15000,
        'paid_amount' => 5000,
        'due_amount' => 10000,
    ]);

    // Database figures stay independent (zero double-counting).
    expect((float) $second->fresh()->grand_total)->toBe(15000.0)
        ->and((float) $second->fresh()->due_amount)->toBe(10000.0);

    // First invoice has no previous due.
    $this->actingAs($admin)
        ->get(route('sales-invoices.print', $first))
        ->assertOk()
        ->assertDontSee('Previous Due');

    // Second invoice carries forward 25,000 previous due + 10,000 current due = 35,000 total outstanding.
    $this->actingAs($admin)
        ->get(route('sales-invoices.show', $second))
        ->assertOk()
        ->assertSee('Previous Due')
        ->assertSee('25,000.00')
        ->assertSee('Total Outstanding')
        ->assertSee('35,000.00');

    $this->actingAs($admin)
        ->get(route('sales-invoices.print', $second))
        ->assertOk()
        ->assertSee('Previous Due')
        ->assertSee('25,000.00')
        ->assertSee('Total Outstanding')
        ->assertSee('35,000.00');

    // Create screen preloads the retailer's combined 35,000 outstanding due for any 3rd invoice.
    $this->actingAs($admin)
        ->get(route('sales-invoices.create'))
        ->assertOk()
        ->assertViewHas('customerDues', fn (array $dues): bool => ($dues[$retailer->id] ?? 0.0) === 35000.0);
});
