<?php

declare(strict_types=1);

use App\Enums\SalesInvoiceStatus;
use App\Models\Location;
use App\Models\SalesInvoice;
use App\Models\Unit;
use App\Models\User;
use App\Services\DashboardMetricsService;
use App\Services\SalesInvoiceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

it('redirects unauthenticated requests to dashboard metrics', function () {
    $this->get(route('dashboard.metrics'))
        ->assertRedirect(route('login'));
});

it('returns scoped JSON metrics with no-store cache headers for super admin', function () {
    $admin = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
    $admin->assignRole('Super Admin');

    $branch = Location::factory()->brandShop()->create(['name' => 'Marine Drive Shop']);

    $response = $this->actingAs($admin)
        ->getJson(route('dashboard.metrics', ['location_id' => $branch->id]))
        ->assertOk()
        ->assertJsonStructure([
            'scoped_location_id',
            'is_outlet_scope',
            'today_sales',
            'today_collection',
            'total_stock_value',
            'payable_summary',
            'network_payable',
            'as_of',
            'as_of_formatted',
        ])
        ->assertJsonPath('scoped_location_id', $branch->id)
        ->assertJsonPath('is_outlet_scope', true);

    $cacheControl = strtolower((string) $response->headers->get('Cache-Control'));
    expect($cacheControl)
        ->toContain('no-store')
        ->toContain('private');
});

it('forbids outlet managers from querying another branch metrics', function () {
    $ownBranch = Location::factory()->create(['name' => 'Teknaf Branch']);
    $otherBranch = Location::factory()->create(['name' => 'Ukhiya Branch']);

    $manager = User::factory()->create([
        'status' => 'active',
        'email_verified_at' => now(),
        'branch_id' => $ownBranch->id,
    ]);
    $manager->assignRole('Outlet Manager');

    $this->actingAs($manager)
        ->getJson(route('dashboard.metrics'))
        ->assertOk()
        ->assertJsonPath('scoped_location_id', $ownBranch->id);

    $this->actingAs($manager)
        ->getJson(route('dashboard.metrics', ['location_id' => $otherBranch->id]))
        ->assertForbidden();
});

it('validates location_id existence on dashboard metrics', function () {
    $admin = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
    $admin->assignRole('Super Admin');

    $this->actingAs($admin)
        ->getJson(route('dashboard.metrics', ['location_id' => 999999]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['location_id']);
});

it('rate limits excessive dashboard metrics polling', function () {
    $admin = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
    $admin->assignRole('Super Admin');

    for ($i = 0; $i < 60; $i++) {
        $this->actingAs($admin)
            ->getJson(route('dashboard.metrics'))
            ->assertOk();
    }

    $this->actingAs($admin)
        ->getJson(route('dashboard.metrics'))
        ->assertStatus(429);
});

it('renders expanded active sidebar group and immediate dashboard KPIs in SSR HTML', function () {
    $admin = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
    $admin->assignRole('Super Admin');

    $brandsResponse = $this->actingAs($admin)
        ->get(route('brands.index'))
        ->assertOk();

    $brandsHtml = $brandsResponse->getContent();
    $aside = Str::between($brandsHtml, '<aside', '</aside>');

    expect($brandsHtml)->toContain('lg:w-64');
    expect($aside)
        ->toContain('Master Data')
        ->toContain('bg-soft text-brand-500')
        ->not->toContain('enter mv-left');

    $dashboardResponse = $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk();

    $dashboardHtml = $dashboardResponse->getContent();
    expect($dashboardHtml)
        ->toContain('id="nav-progress"')
        ->toContain('As of')
        ->toContain('gauge')
        ->toContain('x-count')
        ->toContain('rv mv-blur');
});

it('highlights only the active sidebar section, collapses inactive sections, and does not restore stale expanded groups', function () {
    $admin = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
    $admin->assignRole('Super Admin');

    $brandsAside = Str::between(
        $this->actingAs($admin)->get(route('brands.index'))->assertOk()->getContent(),
        '<aside',
        '</aside>'
    );

    // Only one parent section (Master Data) is highlighted and expanded on /brands
    expect(preg_match_all('/cursor-pointer bg-brand-500\/10 text-brand-500 font-semibold/', $brandsAside))
        ->toBe(1)
        ->and($brandsAside)
        ->toContain('isParentActive(')
        ->not->toContain("sessionStorage.getItem('cmc2_sidebar_state')");

    // All non-active submenu containers start collapsed (display: none)
    $totalSubmenus = preg_match_all('/data-submenu-key="/', $brandsAside);
    $collapsedSubmenus = preg_match_all('/data-submenu-key="[^"]+"[^>]*style="display: none;"/', str_replace(["\n", "\r"], ' ', $brandsAside));
    expect($totalSubmenus)->toBeGreaterThan(1)
        ->and($collapsedSubmenus)->toBe($totalSubmenus - 1);

    // Switching to another route (/sales-invoices) collapses Master Data and keeps only one parent submenu open
    $salesAside = Str::between(
        $this->actingAs($admin)->get(route('sales-invoices.index'))->assertOk()->getContent(),
        '<aside',
        '</aside>'
    );
    $totalSalesSubmenus = preg_match_all('/data-submenu-key="/', $salesAside);
    $collapsedSalesSubmenus = preg_match_all('/data-submenu-key="[^"]+"[^>]*style="display: none;"/', str_replace(["\n", "\r"], ' ', $salesAside));
    expect($collapsedSalesSubmenus)->toBe($totalSalesSubmenus - 1);
});

it('excludes voided sales from branch today sales, today collection, warehouse collection, and trend chart', function () {
    $admin = User::factory()->create(['status' => 'active', 'email_verified_at' => now()]);
    $admin->assignRole('Super Admin');

    $branch = Location::factory()->brandShop()->create(['name' => 'Marine Drive Shop']);
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $unit = Unit::factory()->create(['quantity' => 20]);
    stockAtLocation($unit, 10, $branch->id);
    stockAtLocation($unit, 10, $warehouse->id);

    $keptInvoice = SalesInvoice::factory()->create([
        'location_id' => $branch->id,
        'status' => SalesInvoiceStatus::Draft,
        'invoice_date' => now(),
        'grand_total' => 2000,
        'paid_amount' => 2000,
    ]);
    $keptInvoice->items()->create(['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 2000, 'discount' => 0, 'subtotal' => 2000]);
    SalesInvoiceService::post($keptInvoice);

    $voidedBranchInvoice = SalesInvoice::factory()->create([
        'location_id' => $branch->id,
        'status' => SalesInvoiceStatus::Draft,
        'invoice_date' => now(),
        'grand_total' => 5000,
        'paid_amount' => 5000,
    ]);
    $voidedBranchInvoice->items()->create(['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 5000, 'discount' => 0, 'subtotal' => 5000]);
    SalesInvoiceService::post($voidedBranchInvoice);
    SalesInvoiceService::void($voidedBranchInvoice, 'Customer cancelled');

    $voidedWarehouseInvoice = SalesInvoice::factory()->create([
        'location_id' => $warehouse->id,
        'status' => SalesInvoiceStatus::Draft,
        'invoice_date' => now(),
        'grand_total' => 9000,
        'paid_amount' => 9000,
    ]);
    $voidedWarehouseInvoice->items()->create(['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 9000, 'discount' => 0, 'subtotal' => 9000]);
    SalesInvoiceService::post($voidedWarehouseInvoice);
    SalesInvoiceService::void($voidedWarehouseInvoice, 'Entered in error');

    $this->actingAs($admin)
        ->getJson(route('dashboard.metrics', ['location_id' => $branch->id]))
        ->assertOk()
        ->assertJsonPath('today_sales', 2000)
        ->assertJsonPath('today_collection', 2000);

    $branchViewData = app(DashboardMetricsService::class)->forUser($admin, $branch->id);
    $chart7d = $branchViewData['dynamicChartPeriods']['7d'];
    $chartYear = $branchViewData['dynamicChartPeriods']['year'];

    expect((float) end($chart7d['sales']))->toBe(2000.0)
        ->and((float) end($chart7d['collections']))->toBe(2000.0)
        ->and((float) $chartYear['sales'][now()->month - 1])->toBe(2000.0)
        ->and((float) $chartYear['collections'][now()->month - 1])->toBe(2000.0);

    $networkData = app(DashboardMetricsService::class)->forUser($admin, null);
    expect((float) $networkData['todayWarehouseCollection'])->toBe(0.0)
        ->and((float) $networkData['todaySales'])->toBe(2000.0)
        ->and((float) $networkData['todayCollection'])->toBe(2000.0);
});
