<?php

declare(strict_types=1);

use App\Enums\ApprovalStatus;
use App\Enums\LocationType;
use App\Enums\ProductRequestDeliveryStatus;
use App\Enums\ProductRequestStatus;
use App\Enums\PurchaseStatus;
use App\Enums\StockTransferStatus;
use App\Enums\SupplierOrderStatus;
use App\Enums\SupplierPaymentRequestStatus;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductRequest;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\Supplier;
use App\Models\SupplierPaymentRequest;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

it('shows tailored request CTAs for branch managers vs SA and Main Warehouse', function () {
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $branch = Location::factory()->create(['type' => LocationType::BrandShop]);
    $manager = User::factory()->create([
        'email_verified_at' => now(),
        'branch_id' => $branch->id,
    ]);
    $manager->assignRole('Outlet Manager');

    $warehouseManager = User::factory()->create([
        'email_verified_at' => now(),
        'branch_id' => $warehouse->id,
    ]);
    $warehouseManager->assignRole('Manager');

    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole('Super Admin');

    ProductRequest::factory()->create([
        'location_id' => $branch->id,
        'status' => ProductRequestStatus::Pending,
        'name' => 'Pixel 9 Pro',
    ]);

    $product = Product::factory()->create(['name' => 'Low Stock Accessory', 'status' => 'active']);
    $unit = Unit::factory()->create(['product_id' => $product->id, 'quantity' => 0]);
    StockService::restock($unit, 1, null, 'Opening stock', $branch->id);

    // Outlet Manager: branch stock/product requests only — never supplier orders
    $this->actingAs($manager)
        ->get(route('requests.index'))
        ->assertOk()
        ->assertSee('href="/requests"', false)
        ->assertSee('Requests')
        ->assertSee('Request Stock')
        ->assertSee('New Product Request')
        ->assertDontSee('Request Stock from Supplier')
        ->assertDontSee('New Product from Supplier')
        ->assertDontSee('Supplier Orders')
        ->assertSee('Low Stock Accessory')
        ->assertSee('1 left');

    // Super Admin: stock/product requests route to Supplier
    $this->actingAs($admin)
        ->get(route('requests.index'))
        ->assertOk()
        ->assertSee('href="/requests"', false)
        ->assertSee('Pixel 9 Pro')
        ->assertSee('Request Stock from Supplier')
        ->assertSee('New Product from Supplier')
        ->assertSee('Supplier Orders')
        ->assertSee(route('purchase-orders.create', ['location_id' => $warehouse->id]));

    // Non-Super-Admin Manager (even at Warehouse) does NOT order from suppliers on Inventory Requests
    $this->actingAs($warehouseManager)
        ->get(route('requests.index'))
        ->assertOk()
        ->assertSee('Request Stock')
        ->assertSee('New Product Request')
        ->assertDontSee('Request Stock from Supplier')
        ->assertDontSee('New Product from Supplier')
        ->assertDontSee('Supplier Orders');
});

it('aggregates all inventory requests including supplier orders while excluding child dispatches and payment requests', function () {
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $branch = Location::factory()->create(['type' => LocationType::BrandShop, 'name' => 'Cox Outlet']);

    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole('Super Admin');

    $requester = User::factory()->create(['email_verified_at' => now(), 'branch_id' => $branch->id]);
    $requester->assignRole('Outlet Manager');

    $product = Product::factory()->create(['name' => 'iPhone 16 Pro']);
    $unit = Unit::factory()->create(['product_id' => $product->id]);

    $rootStockRequest = StockTransfer::factory()->create([
        'reference_no' => 'TRF-REQ-ROOT',
        'from_location_id' => $warehouse->id,
        'to_location_id' => $branch->id,
        'status' => StockTransferStatus::Requested,
        'is_request' => true,
        'parent_transfer_id' => null,
        'created_by' => $requester->id,
    ]);
    StockTransferItem::factory()->create([
        'stock_transfer_id' => $rootStockRequest->id,
        'unit_id' => $unit->id,
        'quantity' => 5,
        'requested_quantity' => 5,
        'dispatched_quantity' => 2,
        'received_quantity' => 0,
    ]);

    // Child dispatch linked to root request must not duplicate as its own root request row
    StockTransfer::factory()->create([
        'reference_no' => 'TRF-CHILD-DISPATCH',
        'from_location_id' => $warehouse->id,
        'to_location_id' => $branch->id,
        'status' => StockTransferStatus::InTransit,
        'is_request' => true,
        'parent_transfer_id' => $rootStockRequest->id,
        'created_by' => $admin->id,
    ]);

    ProductRequest::factory()->create([
        'location_id' => $branch->id,
        'status' => ProductRequestStatus::Pending,
        'name' => 'Galaxy Watch Ultra',
        'requested_by' => $requester->id,
    ]);

    $supplier = Supplier::factory()->create(['name' => 'Prime Telecom Distributors']);
    $supplierOrder = PurchaseOrder::factory()->create([
        'reference_no' => 'PO-INV-REQ-1',
        'supplier_id' => $supplier->id,
        'location_id' => $warehouse->id,
        'purchase_status' => PurchaseStatus::Ordered,
        'supplier_status' => SupplierOrderStatus::Accepted,
        'approval_status' => ApprovalStatus::Approved,
        'created_by' => $admin->id,
    ]);
    PurchaseOrderItem::factory()->create([
        'purchase_order_id' => $supplierOrder->id,
        'unit_id' => $unit->id,
        'quantity' => 10,
    ]);

    // Financial supplier payment requests do NOT belong in Inventory Requests
    SupplierPaymentRequest::factory()->create([
        'supplier_id' => $supplier->id,
        'location_id' => $branch->id,
        'status' => SupplierPaymentRequestStatus::Open,
        'amount' => 15000,
        'message' => 'Finance Settlement Only',
    ]);

    // Default All Requests view shows stock, product, and supplier orders — not child dispatch or finance payment request
    $this->actingAs($admin)
        ->get(route('requests.index'))
        ->assertOk()
        ->assertSee('TRF-REQ-ROOT')
        ->assertDontSee('TRF-CHILD-DISPATCH')
        ->assertSee('Delivery In Transit')
        ->assertSee('Galaxy Watch Ultra')
        ->assertSee('PO-INV-REQ-1')
        ->assertSee('Prime Telecom Distributors')
        ->assertDontSee('Finance Settlement Only');

    // Type filter: Stock only
    $this->actingAs($admin)
        ->get(route('requests.index', ['type' => 'stock']))
        ->assertOk()
        ->assertSee('TRF-REQ-ROOT')
        ->assertDontSee('Galaxy Watch Ultra')
        ->assertDontSee('PO-INV-REQ-1');

    // Type filter: New Product only
    $this->actingAs($admin)
        ->get(route('requests.index', ['type' => 'product']))
        ->assertOk()
        ->assertSee('Galaxy Watch Ultra')
        ->assertDontSee('TRF-REQ-ROOT')
        ->assertDontSee('PO-INV-REQ-1');

    // Type filter: Supplier Orders only
    $this->actingAs($admin)
        ->get(route('requests.index', ['type' => 'supplier']))
        ->assertOk()
        ->assertSee('PO-INV-REQ-1')
        ->assertSee('Mark Received')
        ->assertDontSee('TRF-REQ-ROOT')
        ->assertDontSee('Galaxy Watch Ultra');

    // Status filter: In Transit includes accepted supplier order & stock request with in-transit child dispatch
    $this->actingAs($admin)
        ->get(route('requests.index', ['status' => 'in_transit']))
        ->assertOk()
        ->assertSee('TRF-REQ-ROOT')
        ->assertSee('PO-INV-REQ-1')
        ->assertDontSee('Galaxy Watch Ultra');
});

it('lets Super Admin save a new product whose IMEI units become its stock at the Main Warehouse', function () {
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $brand = Brand::factory()->create();
    $category = Category::factory()->create();

    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole('Super Admin');

    $response = $this->actingAs($admin)
        ->post(route('products.store'), [
            'name' => 'Samsung S26 Ultra',
            'brand_id' => $brand->id,
            'model' => 'SM-S948B',
            'category_id' => $category->id,
            'purchase_price' => '110000',
            'sale_price' => '135000',
            'unit' => 'Pcs',
            'status' => 'active',
            'variants' => [
                ['storage' => null, 'color' => null, 'imei_1' => '350111222333444', 'imei_2' => '350111222333445'],
                ['storage' => null, 'color' => null, 'imei_1' => '350111222333446', 'imei_2' => ''],
            ],
        ]);

    $product = Product::query()->where('name', 'Samsung S26 Ultra')->firstOrFail();

    expect((int) $product->stockRow->quantity)->toBe(2)
        ->and($product->location_id)->toBe($warehouse->id)
        ->and(StockService::quantityAt($product->stockRow, $warehouse->id))->toBe(2);

    $response->assertRedirect(route('products.index'));
});

it('isolates requests to the outlet manager branch and blocks URL branch tampering', function () {
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $branchA = Location::factory()->create(['type' => LocationType::BrandShop, 'name' => 'Branch Alpha']);
    $branchB = Location::factory()->create(['type' => LocationType::BrandShop, 'name' => 'Branch Beta']);

    $managerA = User::factory()->create(['email_verified_at' => now(), 'branch_id' => $branchA->id]);
    $managerA->assignRole('Outlet Manager');

    $managerB = User::factory()->create(['email_verified_at' => now(), 'branch_id' => $branchB->id]);
    $managerB->assignRole('Outlet Manager');

    StockTransfer::factory()->create([
        'reference_no' => 'TRF-BRANCH-A',
        'from_location_id' => $warehouse->id,
        'to_location_id' => $branchA->id,
        'status' => StockTransferStatus::Requested,
        'is_request' => true,
        'parent_transfer_id' => null,
        'created_by' => $managerA->id,
    ]);

    StockTransfer::factory()->create([
        'reference_no' => 'TRF-BRANCH-B',
        'from_location_id' => $warehouse->id,
        'to_location_id' => $branchB->id,
        'status' => StockTransferStatus::Requested,
        'is_request' => true,
        'parent_transfer_id' => null,
        'created_by' => $managerB->id,
    ]);

    ProductRequest::factory()->create([
        'location_id' => $branchA->id,
        'name' => 'Alpha Only Phone',
        'requested_by' => $managerA->id,
    ]);

    ProductRequest::factory()->create([
        'location_id' => $branchB->id,
        'name' => 'Beta Secret Phone',
        'requested_by' => $managerB->id,
    ]);

    $this->actingAs($managerA)
        ->get(route('requests.index', ['branch' => $branchB->id]))
        ->assertOk()
        ->assertSee('TRF-BRANCH-A')
        ->assertSee('Alpha Only Phone')
        ->assertDontSee('TRF-BRANCH-B')
        ->assertDontSee('Beta Secret Phone');
});

it('supports in_transit and search filters on the dedicated product requests page', function () {
    $branch = Location::factory()->create(['type' => LocationType::BrandShop]);
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole('Super Admin');

    ProductRequest::factory()->create([
        'location_id' => $branch->id,
        'status' => ProductRequestStatus::Pending,
        'name' => 'Sony Xperia 1 VI',
    ]);

    ProductRequest::factory()->create([
        'location_id' => $branch->id,
        'status' => ProductRequestStatus::Approved,
        'delivery_status' => ProductRequestDeliveryStatus::InTransit,
        'name' => 'OnePlus 13 Pro',
    ]);

    $this->actingAs($admin)
        ->get(route('products.requests.index', ['status' => 'in_transit']))
        ->assertOk()
        ->assertSee('OnePlus 13 Pro')
        ->assertDontSee('Sony Xperia 1 VI');

    $this->actingAs($admin)
        ->get(route('products.requests.index', ['search' => 'Xperia']))
        ->assertOk()
        ->assertSee('Sony Xperia 1 VI')
        ->assertDontSee('OnePlus 13 Pro');
});

it('denies access to users without request permissions', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo('dashboard.view');

    $this->actingAs($user)
        ->get(route('requests.index'))
        ->assertForbidden();
});
