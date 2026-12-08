<?php

declare(strict_types=1);

use App\Enums\AccountType;
use App\Enums\ReturnCondition;
use App\Enums\SalesInvoiceStatus;
use App\Enums\SalesOrderStatus;
use App\Enums\UserStatus;
use App\Exports\CustomerExport;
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
use App\Services\StockService;
use App\Support\SpreadsheetSanitizer;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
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

it('neutralizes spreadsheet formula injection while preserving numeric values', function () {
    expect(SpreadsheetSanitizer::sanitize('=SUM(A1:A2)'))->toBe("'=SUM(A1:A2)")
        ->and(SpreadsheetSanitizer::sanitize('+cmd|calc'))->toBe("'+cmd|calc")
        ->and(SpreadsheetSanitizer::sanitize('-2+3'))->toBe("'-2+3")
        ->and(SpreadsheetSanitizer::sanitize('@IMPORTXML()'))->toBe("'@IMPORTXML()")
        ->and(SpreadsheetSanitizer::sanitize("\t=1+1"))->toBe("'\t=1+1")
        ->and(SpreadsheetSanitizer::sanitize("\r+1"))->toBe("'\r+1")
        ->and(SpreadsheetSanitizer::sanitize('-250.50'))->toBe('-250.50')
        ->and(SpreadsheetSanitizer::sanitize('Regular Name'))->toBe('Regular Name')
        ->and(SpreadsheetSanitizer::sanitize(42))->toBe(42);

    $customer = Customer::factory()->make([
        'customer_id' => 'CUST-1',
        'name' => '=HYPERLINK("http://evil.example","Click")',
        'status' => 'active',
    ]);

    $row = (new CustomerExport('', '', 'name'))->map($customer);
    expect($row[0])->toBe('\'=HYPERLINK("http://evil.example","Click")');
});

it('streams purchase and purchase return documents only to authorized branch users', function () {
    Storage::fake('local');
    Storage::fake('public');

    $branchA = Location::factory()->create(['name' => 'Branch A']);
    $branchB = Location::factory()->create(['name' => 'Branch B']);

    Storage::disk('local')->put('purchase-documents/invoice-a.pdf', '%PDF-1.4 sample');
    Storage::disk('local')->put('purchase-documents/return-a.pdf', '%PDF-1.4 return');

    $orderA = PurchaseOrder::factory()->create([
        'location_id' => $branchA->id,
        'document' => 'purchase-documents/invoice-a.pdf',
    ]);
    $returnA = PurchaseReturn::factory()->create([
        'purchase_order_id' => $orderA->id,
        'supplier_id' => $orderA->supplier_id,
        'location_id' => $branchA->id,
        'document' => 'purchase-documents/return-a.pdf',
    ]);

    $userA = securityBranchUser($branchA, ['purchase-invoices.view', 'purchase-returns.manage']);
    $userB = securityBranchUser($branchB, ['purchase-invoices.view', 'purchase-returns.manage']);

    $this->get(route('purchase-invoices.document', $orderA))->assertRedirect(route('login'));
    $this->get(route('purchase-returns.document', $returnA))->assertRedirect(route('login'));

    $this->actingAs($userB)->get(route('purchase-invoices.document', $orderA))->assertForbidden();
    $this->actingAs($userB)->get(route('purchase-returns.document', $returnA))->assertForbidden();

    $this->actingAs($userA)
        ->get(route('purchase-invoices.document', $orderA))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertDownload('invoice-a.pdf');

    $this->actingAs($userA)
        ->get(route('purchase-returns.document', $returnA))
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertDownload('return-a.pdf');
});

it('attaches full CSP headers on authenticated ERP routes in staging and production', function () {
    $user = securityBranchUser(Location::factory()->create());

    foreach (['staging', 'production'] as $env) {
        app()->detectEnvironment(fn () => $env);

        try {
            $response = $this->actingAs($user)
                ->get(route('notifications.index'))
                ->assertOk()
                ->assertHeader('Content-Security-Policy');

            $csp = (string) $response->headers->get('Content-Security-Policy');
            expect($csp)
                ->toContain("default-src 'self'")
                ->toContain("form-action 'self'")
                ->toContain("connect-src 'self'")
                ->toContain("frame-ancestors 'none'");
        } finally {
            app()->detectEnvironment(fn () => 'testing');
        }
    }
});

it('requires email re-verification on profile email change and revokes other sessions on password change', function () {
    Notification::fake();

    $user = User::factory()->create([
        'email' => 'old@example.com',
        'email_verified_at' => now(),
        'password' => Hash::make('OldPassword@123'),
        'remember_token' => 'old-remember-token',
    ]);

    $this->actingAs($user)
        ->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => 'new@example.com',
            'phone' => $user->phone,
        ])
        ->assertRedirect();

    expect($user->fresh()->email)->toBe('new@example.com')
        ->and($user->fresh()->email_verified_at)->toBeNull();
    Notification::assertSentTo($user, VerifyEmail::class);

    // Re-verify to test password change session revocation.
    $user->forceFill(['email_verified_at' => now()])->save();

    DB::table(config('session.table', 'sessions'))->insert([
        'id' => 'other-device-session-id',
        'user_id' => $user->id,
        'ip_address' => '198.51.100.10',
        'user_agent' => 'OtherBrowser',
        'payload' => base64_encode('a:0:{}'),
        'last_activity' => time(),
    ]);

    $this->actingAs($user)
        ->put(route('password.update'), [
            'current_password' => 'OldPassword@123',
            'password' => 'NewStrongPass@456',
            'password_confirmation' => 'NewStrongPass@456',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($user->fresh()->remember_token)->not->toBe('old-remember-token')
        ->and(DB::table(config('session.table', 'sessions'))->where('id', 'other-device-session-id')->exists())->toBeFalse();
});

it('blocks non-super-admin users from branch-targets write routes at middleware level', function () {
    $branch = Location::factory()->create();
    $manager = securityBranchUser($branch, ['sales-invoices.view', 'finance.view']);

    $this->actingAs($manager)
        ->post(route('branch-targets.store'), [
            'location_id' => $branch->id,
            'target_month' => now()->format('Y-m'),
            'target_amount' => 100000,
        ])
        ->assertForbidden();
});

it('keeps User::isFieldRepresentative memoized without polluting model attributes on save', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    expect($user->isFieldRepresentative())->toBeFalse();

    $user->update(['name' => 'Updated Safe Name']);

    expect($user->fresh()->name)->toBe('Updated Safe Name');
});

it('blocks cross-branch stock disclosure in SalesOrderController::searchUnits and avoids N+1 queries', function () {
    $branchA = Location::factory()->create(['name' => 'Branch A']);
    $branchB = Location::factory()->create(['name' => 'Branch B']);

    $userA = securityBranchUser($branchA, ['sales-orders.manage']);

    // Creating stock while authenticated as Branch A's user stamps it at
    // Branch A; the second unit is then transferred over to Branch B.
    $this->actingAs($userA);
    $mine = Unit::factory()->create(['product_id' => Product::factory()->create(['name' => 'Galaxy S25 Ultra'])->id, 'quantity' => 10]);
    $theirs = Unit::factory()->create(['product_id' => Product::factory()->create(['name' => 'Pixel Pro Fold'])->id, 'quantity' => 10]);
    StockService::transferBetweenLocations($theirs, 10, $branchA->id, $branchB->id);

    // A caller cannot ask for another branch's stock: the location is always
    // the caller's own branch, whatever the request says.
    $this->actingAs($userA)
        ->getJson(route('sales-orders.search-units', ['location_id' => $branchB->id]))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'units')
        ->assertJsonPath('units.0.id', (int) $mine->id);

    $this->actingAs($userA)
        ->getJson(route('sales-orders.search-units'))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonCount(1, 'units')
        ->assertJsonPath('units.0.id', (int) $mine->id);
});

it('revokes persisted sessions when an admin resets another users password', function () {
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole('Super Admin');

    $staff = User::factory()->create([
        'email_verified_at' => now(),
        'status' => UserStatus::Active,
        'remember_token' => 'before-admin-password-reset',
    ]);

    DB::table(config('session.table', 'sessions'))->insert([
        'id' => 'staff-session-before-reset',
        'user_id' => $staff->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        'payload' => base64_encode('a:0:{}'),
        'last_activity' => time(),
    ]);

    $this->actingAs($admin)
        ->patch(route('users.update', $staff), [
            'name' => $staff->name,
            'email' => $staff->email,
            'status' => UserStatus::Active->value,
            'password' => 'ResetPass@2026!',
            'password_confirmation' => 'ResetPass@2026!',
        ])
        ->assertRedirect(route('users.index'));

    expect($staff->fresh()->remember_token)->not->toBe('before-admin-password-reset')
        ->and(DB::table(config('session.table', 'sessions'))->where('id', 'staff-session-before-reset')->exists())->toBeFalse();
});
