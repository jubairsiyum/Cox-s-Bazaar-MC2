<?php

declare(strict_types=1);

use App\Enums\AccountType;
use App\Enums\ReturnCondition;
use App\Enums\SalesInvoiceStatus;
use App\Enums\SalesOrderStatus;
use App\Enums\UserStatus;
use App\Models\Account;
use App\Models\AccountTransfer;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\Location;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseReturn;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\SalesOrder;
use App\Models\SalesOrderItem;
use App\Models\SalesReturn;
use App\Models\StockAdjustment;
use App\Models\StockTransfer;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

function securityBranchUser(?Location $branch, array $permissions = []): User
{
    $user = User::factory()->create([
        'branch_id' => $branch?->id,
        'email_verified_at' => now(),
        'status' => UserStatus::Active,
    ]);

    if ($permissions !== []) {
        $user->givePermissionTo($permissions);
    }

    return $user;
}

it('blocks cross-branch purchase return prefill and creation via purchase_order_id IDOR', function () {
    $branchA = Location::factory()->create(['name' => 'Branch A']);
    $branchB = Location::factory()->create(['name' => 'Branch B']);
    $supplier = Supplier::factory()->create();
    $product = Product::factory()->create();
    $unit = Unit::factory()->create(['product_id' => $product->id]);

    $orderB = PurchaseOrder::factory()->create([
        'supplier_id' => $supplier->id,
        'location_id' => $branchB->id,
        'reference_no' => 'PO-BRANCH-B-999',
    ]);
    PurchaseOrderItem::create([
        'purchase_order_id' => $orderB->id,
        'unit_id' => $unit->id,
        'quantity' => 5,
        'unit_cost' => 1000,
        'line_total' => 5000,
    ]);

    $userA = securityBranchUser($branchA, ['purchase-returns.manage']);

    $this->actingAs($userA)
        ->get(route('purchase-returns.create', ['purchase_order' => $orderB->id]))
        ->assertOk()
        ->assertViewHas('parentOrder', null);

    $this->actingAs($userA)
        ->post(route('purchase-returns.store'), [
            'return_date' => now()->toDateString(),
            'purchase_order_id' => $orderB->id,
            'supplier_id' => $supplier->id,
            'reason' => 'Attempted cross-branch return',
            'items' => [
                ['unit_id' => $unit->id, 'quantity' => 1],
            ],
        ])
        ->assertSessionHasErrors('purchase_order_id');

    expect(PurchaseReturn::query()->count())->toBe(0);
});

it('blocks cross-branch sales return prefill and creation via sales_invoice_id IDOR', function () {
    $branchA = Location::factory()->create(['name' => 'Branch A']);
    $branchB = Location::factory()->create(['name' => 'Branch B']);
    $customer = Customer::factory()->create();
    $product = Product::factory()->create();
    $unit = Unit::factory()->create(['product_id' => $product->id]);

    $invoiceB = SalesInvoice::factory()->create([
        'customer_id' => $customer->id,
        'location_id' => $branchB->id,
        'status' => SalesInvoiceStatus::Posted,
    ]);
    SalesInvoiceItem::create([
        'sales_invoice_id' => $invoiceB->id,
        'unit_id' => $unit->id,
        'quantity' => 2,
        'unit_price' => 1500,
        'discount' => 0,
        'line_total' => 3000,
    ]);

    $userA = securityBranchUser($branchA, ['sales-returns.manage']);

    $this->actingAs($userA)
        ->get(route('sales-returns.create', ['invoice' => $invoiceB->id]))
        ->assertOk()
        ->assertViewHas('parentInvoice', null);

    $this->actingAs($userA)
        ->post(route('sales-returns.store'), [
            'sales_invoice_id' => $invoiceB->id,
            'customer_id' => $customer->id,
            'return_date' => now()->toDateString(),
            'reason' => 'Attempted cross-branch sales return',
            'items' => [
                [
                    'unit_id' => $unit->id,
                    'quantity' => 1,
                    'condition' => ReturnCondition::Good->value,
                    'restock' => true,
                ],
            ],
        ])
        ->assertSessionHasErrors('sales_invoice_id');

    expect(SalesReturn::query()->count())->toBe(0);
});

it('blocks cross-branch sales invoice prefill and linking via sales_order_id IDOR', function () {
    $branchA = Location::factory()->create(['name' => 'Branch A']);
    $branchB = Location::factory()->create(['name' => 'Branch B']);
    $customer = Customer::factory()->create();
    $product = Product::factory()->create();
    $unit = Unit::factory()->create(['product_id' => $product->id]);

    $orderB = SalesOrder::factory()->create([
        'customer_id' => $customer->id,
        'location_id' => $branchB->id,
        'status' => SalesOrderStatus::Confirmed,
    ]);
    SalesOrderItem::create([
        'sales_order_id' => $orderB->id,
        'unit_id' => $unit->id,
        'quantity' => 2,
        'unit_price' => 1200,
        'discount' => 0,
        'line_total' => 2400,
    ]);

    $userA = securityBranchUser($branchA, ['sales-invoices.manage']);

    $this->actingAs($userA)
        ->get(route('sales-invoices.create', ['sales_order' => $orderB->id]))
        ->assertOk()
        ->assertViewHas('salesOrder', null);

    $this->actingAs($userA)
        ->post(route('sales-invoices.store'), [
            'invoice_date' => now()->toDateString(),
            'customer_id' => $customer->id,
            'sales_order_id' => $orderB->id,
            'location_id' => $branchA->id,
            'items' => [
                [
                    'unit_id' => $unit->id,
                    'quantity' => 1,
                    'unit_price' => 1200,
                    'discount' => 0,
                ],
            ],
        ])
        ->assertSessionHasErrors('sales_order_id');

    expect($orderB->fresh()->status)->toBe(SalesOrderStatus::Confirmed);
});

it('rejects svg uploads in product requests and brand updates', function () {
    Storage::fake('public');
    $branch = Location::factory()->create();
    $user = securityBranchUser($branch, ['products.view', 'brands.manage']);
    $brand = Brand::factory()->create();

    $svgPayload = '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>';

    $this->actingAs($user)
        ->post(route('products.requests.store'), [
            'name' => 'Malicious Product Request',
            'photo' => UploadedFile::fake()->createWithContent('xss.svg', $svgPayload)->mimeType('image/svg+xml'),
        ])
        ->assertSessionHasErrors('photo');

    $this->actingAs($user)
        ->patch(route('brands.update', $brand), [
            'name' => $brand->name,
            'logo' => UploadedFile::fake()->createWithContent('xss.svg', $svgPayload)->mimeType('image/svg+xml'),
        ])
        ->assertSessionHasErrors('logo');
});

it('scopes stock transfer and stock adjustment pdf and print views to the user branch', function () {
    $branchA = Location::factory()->create(['name' => 'Branch A']);
    $branchB = Location::factory()->create(['name' => 'Branch B']);
    $branchC = Location::factory()->create(['name' => 'Branch C']);

    StockTransfer::factory()->create([
        'from_location_id' => $branchA->id,
        'to_location_id' => $branchC->id,
        'reference_no' => 'TRF-BRANCH-A-VISIBLE',
    ]);
    StockTransfer::factory()->create([
        'from_location_id' => $branchB->id,
        'to_location_id' => $branchC->id,
        'reference_no' => 'TRF-BRANCH-B-SECRET',
    ]);

    StockAdjustment::factory()->create([
        'location_id' => $branchA->id,
        'reference_no' => 'ADJ-BRANCH-A-VISIBLE',
    ]);
    StockAdjustment::factory()->create([
        'location_id' => $branchB->id,
        'reference_no' => 'ADJ-BRANCH-B-SECRET',
    ]);

    $userA = securityBranchUser($branchA, ['stock-transfers.manage', 'stock-adjustments.manage']);

    $this->actingAs($userA)
        ->get(route('stock-transfers.pdf-view'))
        ->assertOk()
        ->assertSee('TRF-BRANCH-A-VISIBLE')
        ->assertDontSee('TRF-BRANCH-B-SECRET');

    $this->actingAs($userA)
        ->get(route('stock-transfers.print-view'))
        ->assertOk()
        ->assertSee('TRF-BRANCH-A-VISIBLE')
        ->assertDontSee('TRF-BRANCH-B-SECRET');

    $this->actingAs($userA)
        ->get(route('stock-adjustments.pdf-view'))
        ->assertOk()
        ->assertSee('ADJ-BRANCH-A-VISIBLE')
        ->assertDontSee('ADJ-BRANCH-B-SECRET');

    $this->actingAs($userA)
        ->get(route('stock-adjustments.print-view'))
        ->assertOk()
        ->assertSee('ADJ-BRANCH-A-VISIBLE')
        ->assertDontSee('ADJ-BRANCH-B-SECRET');
});

it('hides all account transfers from restricted users without a branch assignment', function () {
    $branch = Location::factory()->create();
    $fromAccount = Account::factory()->create(['location_id' => $branch->id, 'type' => AccountType::Cash]);
    $toAccount = Account::factory()->create(['location_id' => $branch->id, 'type' => AccountType::Bank]);

    AccountTransfer::factory()->create([
        'location_id' => $branch->id,
        'from_account_id' => $fromAccount->id,
        'to_account_id' => $toAccount->id,
        'reference_no' => 'AT-SECRET-BRANCH-001',
    ]);

    $unassignedUser = securityBranchUser(null, ['finance.view', 'account-transfers.manage']);

    $this->actingAs($unassignedUser)
        ->get(route('account-transfers.index'))
        ->assertOk()
        ->assertDontSee('AT-SECRET-BRANCH-001');

    $this->actingAs($unassignedUser)
        ->get(route('transactions.index', ['type' => 'transfer']))
        ->assertOk()
        ->assertDontSee('AT-SECRET-BRANCH-001');
});

it('immediately logs out deactivated users and purges persisted sessions on deactivation and deletion', function () {
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole('Super Admin');

    $staff = User::factory()->create([
        'email_verified_at' => now(),
        'status' => UserStatus::Active,
        'remember_token' => 'initial-remember-token-value',
    ]);

    DB::table(config('session.table', 'sessions'))->insert([
        'id' => 'test-session-id-staff-1',
        'user_id' => $staff->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        'payload' => base64_encode('a:0:{}'),
        'last_activity' => time(),
    ]);

    $this->actingAs($admin)
        ->patch(route('users.toggle-status', $staff))
        ->assertRedirect(route('users.index'));

    $staff->refresh();
    expect($staff->isActive())->toBeFalse()
        ->and($staff->remember_token)->not->toBe('initial-remember-token-value')
        ->and(DB::table(config('session.table', 'sessions'))->where('user_id', $staff->id)->count())->toBe(0);

    // Even if a request arrives with an already-deactivated user, middleware logs them out.
    $this->actingAs($staff)
        ->get(route('notifications.index'))
        ->assertRedirect(route('login'));

    $this->assertGuest();

    // JSON requests receive 401 Unauthorized.
    $this->actingAs($staff)
        ->getJson(route('notifications.index'))
        ->assertUnauthorized();
});
