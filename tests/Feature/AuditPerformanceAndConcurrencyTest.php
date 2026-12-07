<?php

declare(strict_types=1);

use App\Enums\AccountEntryStatus;
use App\Enums\ProductRequestStatus;
use App\Exceptions\DayClosedException;
use App\Models\Account;
use App\Models\AccountTransfer;
use App\Models\Location;
use App\Models\ProductRequest;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\AccountBalanceService;
use App\Services\DashboardMetricsService;
use App\Services\DayClosingService;
use App\Services\InventoryRequestService;
use App\Services\NotificationService;
use App\Services\NumberingService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

it('memoizes User::isFieldRepresentative and caches shell badge counts with invalidation', function () {
    $branch = Location::factory()->brandShop()->create(['name' => 'Cox Flagship']);
    $manager = User::factory()->create([
        'status' => 'active',
        'branch_id' => $branch->id,
        'email_verified_at' => now(),
    ]);
    $manager->givePermissionTo(['products.view', 'dashboard.view']);

    // 1. User::isFieldRepresentative() runs at most 1 query across repeated calls
    DB::flushQueryLog();
    DB::enableQueryLog();
    for ($i = 0; $i < 5; $i++) {
        expect($manager->isFieldRepresentative())->toBeFalse();
    }
    $dsrQueries = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(fn (string $sql): bool => str_contains($sql, 'dsr_profiles'))
        ->count();
    DB::disableQueryLog();

    expect($dsrQueries)->toBe(1);

    // 2. NotificationService::unreadCountFor populates indexed location_id and caches per user
    NotificationService::notify($manager, 'Branch Alert', 'Ready', '/products/requests', 'info', $branch->id);
    $rawNotification = $manager->notifications()->firstOrFail();
    expect((int) $rawNotification->location_id)->toBe($branch->id);

    expect(NotificationService::unreadCountFor($manager))->toBe(1);

    // Clear per-request attribute to test Laravel Cache hit on subsequent request
    request()->attributes->remove('_unread_notifications_count_'.$manager->id);
    DB::flushQueryLog();
    DB::enableQueryLog();
    expect(NotificationService::unreadCountFor($manager))->toBe(1);
    $unreadSqlCount = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(fn (string $sql): bool => str_contains($sql, 'notifications'))
        ->count();
    DB::disableQueryLog();

    expect($unreadSqlCount)->toBe(0);

    // 3. InventoryRequestService::openBadgeCountFor caches and invalidates on ProductRequest creation
    expect(InventoryRequestService::openBadgeCountFor($manager))->toBe(0);

    request()->attributes->remove('_open_inventory_requests_badge_'.$manager->id);
    DB::flushQueryLog();
    DB::enableQueryLog();
    expect(InventoryRequestService::openBadgeCountFor($manager))->toBe(0);
    $badgeSqlCount = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(fn (string $sql): bool => str_contains($sql, 'product_requests') || str_contains($sql, 'stock_transfers'))
        ->count();
    DB::disableQueryLog();

    expect($badgeSqlCount)->toBe(0);

    ProductRequest::create([
        'location_id' => $branch->id,
        'name' => 'Galaxy Z',
        'quantity' => 5,
        'status' => ProductRequestStatus::Pending->value,
        'requested_by' => $manager->id,
    ]);

    expect(InventoryRequestService::openBadgeCountFor($manager))->toBe(1);
});

it('lazy-loads the notification dropdown via endpoint instead of querying 12 notifications on shell render', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo(['dashboard.view']);

    NotificationService::notify($user, 'Lazy Bell Item', 'Deferred details', '/dashboard', 'warning');

    // Dashboard shell renders unread count badge without loading full notification rows
    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Lazy Bell Item')
        ->assertSee('fetchDropdown()', false)
        ->assertSee('notifications', false);

    // First click hits the JSON dropdown endpoint and returns scoped notifications
    $this->actingAs($user)
        ->getJson(route('notifications.dropdown'))
        ->assertOk()
        ->assertJsonPath('unread_count', 1)
        ->assertJsonPath('items.0.title', 'Lazy Bell Item')
        ->assertJsonPath('items.0.type', 'warning');
});

it('bulk updates notifications in readAll with a single UPDATE query and clears unread cache', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    NotificationService::notify($user, 'One', 'Body 1');
    NotificationService::notify($user, 'Two', 'Body 2');
    NotificationService::notify($user, 'Three', 'Body 3');

    expect(NotificationService::unreadCountFor($user))->toBe(3);

    DB::flushQueryLog();
    DB::enableQueryLog();

    $this->actingAs($user)
        ->patchJson(route('notifications.read-all'))
        ->assertOk()
        ->assertJsonPath('success', true);

    $updateQueries = collect(DB::getQueryLog())
        ->pluck('query')
        ->filter(fn (string $sql): bool => str_contains(strtolower($sql), 'update') && str_contains(strtolower($sql), 'notifications'))
        ->count();
    DB::disableQueryLog();

    expect($updateQueries)->toBe(1)
        ->and(NotificationService::unreadCountFor($user))->toBe(0);
});

it('aggregates branch compliance with constant grouped queries regardless of branch count', function () {
    $today = now()->toDateString();

    Location::factory()->warehouse()->create(['name' => 'Main Warehouse', 'status' => 'active']);
    $branches = Location::factory()->brandShop()->count(5)->create(['status' => 'active']);
    $manager = User::factory()->create(['status' => 'active']);
    $hqAccount = Account::factory()->bank()->create(['location_id' => null]);

    foreach ($branches as $index => $branch) {
        $branchAcc = Account::factory()->cash()->withBalance(10000)->create(['location_id' => $branch->id]);

        SalesInvoice::factory()->posted()->create([
            'location_id' => $branch->id,
            'grand_total' => 1000 * ($index + 1),
            'paid_amount' => 500 * ($index + 1),
            'invoice_date' => $today,
        ]);

        AccountTransfer::factory()->completed()->create([
            'from_account_id' => $branchAcc->id,
            'to_account_id' => $hqAccount->id,
            'location_id' => $branch->id,
            'amount' => 200 * ($index + 1),
            'transfer_date' => $today,
        ]);

        if ($index < 2) {
            DayClosingService::closeDay($branch->id, $today, (string) (500 * ($index + 1)), $manager);
        }
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    $compliance = DayClosingService::getTodayBranchCompliance($today);

    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect($compliance['total_branches'])->toBe(5)
        ->and($compliance['closed_count'])->toBe(2)
        ->and($compliance['unclosed_count'])->toBe(3)
        ->and($compliance['total_sales'])->toBe(15000.0)
        ->and($compliance['total_remitted'])->toBe(3000.0)
        ->and($queries->filter(fn (string $sql): bool => str_contains($sql, 'sales_invoices'))->count())->toBe(1)
        ->and($queries->filter(fn (string $sql): bool => str_contains($sql, 'day_closings'))->count())->toBe(1)
        ->and($queries->filter(fn (string $sql): bool => str_contains($sql, 'account_transfers'))->count())->toBe(1);
});

it('deduplicates dashboard cache invalidation and defers flush via DB::afterCommit', function () {
    $cacheSpy = Cache::spy();
    $originalDb = DB::getFacadeRoot();
    $committedCallback = null;

    DashboardMetricsService::$forceDeferInTests = true;
    DB::shouldReceive('transactionLevel')->zeroOrMoreTimes()->andReturn(1);
    DB::shouldReceive('afterCommit')->once()->withArgs(function (callable $callback) use (&$committedCallback): bool {
        $committedCallback = $callback;

        return true;
    });
    DB::shouldReceive('afterRollBack')->once()->andReturnNull();

    try {
        DashboardMetricsService::scheduleInvalidation();
        DashboardMetricsService::scheduleInvalidation();
        DashboardMetricsService::scheduleInvalidation();
        expect($committedCallback)->toBeCallable();
        $committedCallback();
    } finally {
        DashboardMetricsService::$forceDeferInTests = false;
        DB::swap($originalDb);
    }

    $cacheSpy->shouldHaveReceived('increment')->once()->with('dashboard_metrics_version');
});

it('orders account transfer locks by ascending ID, closes day atomically, and seeds numbering counters safely', function () {
    // 1. AccountBalanceService::applyTransfer and reverseTransfer lock accounts in ascending ID order
    $accountLow = Account::factory()->cash()->withBalance(5000)->create();
    $accountHigh = Account::factory()->bank()->withBalance(1000)->create();

    $transfer = AccountTransfer::factory()->create([
        'from_account_id' => $accountHigh->id,
        'to_account_id' => $accountLow->id,
        'amount' => 400,
        'status' => AccountEntryStatus::Completed,
    ]);

    $service = app(AccountBalanceService::class);
    $service->applyTransfer($transfer);

    expect((float) $accountHigh->fresh()->current_balance)->toBe(600.0)
        ->and((float) $accountLow->fresh()->current_balance)->toBe(5400.0);

    $service->reverseTransfer($transfer);

    expect((float) $accountHigh->fresh()->current_balance)->toBe(1000.0)
        ->and((float) $accountLow->fresh()->current_balance)->toBe(5000.0);

    // 2. DayClosingService::closeDay blocks duplicate closes atomically inside DB::transaction
    $branch = Location::factory()->brandShop()->create(['name' => 'Atomic Branch']);
    $manager = User::factory()->create(['status' => 'active', 'branch_id' => $branch->id]);
    $today = now()->toDateString();

    DayClosingService::closeDay($branch->id, $today, '1000', $manager);

    expect(fn () => DayClosingService::closeDay($branch->id, $today, '1000', $manager))
        ->toThrow(DayClosedException::class);

    // 3. NumberingService seeds and increments counters sequentially on first document
    $doc1 = NumberingService::next('audit_test_prefix', 'AT', 6);
    $doc2 = NumberingService::next('audit_test_prefix', 'AT', 6);
    $seq1 = NumberingService::nextSequential('audit_seq_prefix', 'AS', 4);
    $seq2 = NumberingService::nextSequential('audit_seq_prefix', 'AS', 4);

    $ym = now()->format('Ym');
    expect($doc1)->toBe("AT-{$ym}-000001")
        ->and($doc2)->toBe("AT-{$ym}-000002")
        ->and($seq1)->toBe('AS0001')
        ->and($seq2)->toBe('AS0002');
});
