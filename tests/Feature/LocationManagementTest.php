<?php

declare(strict_types=1);

use App\Models\Location;
use App\Models\User;
use App\Services\DayClosingService;
use Database\Seeders\BranchSeeder;
use Database\Seeders\DemoUsersSeeder;
use Database\Seeders\LocationSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('lists locations for an authorized user', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create(['name' => 'Main Warehouse']);

    $this->get(route('branches.index'))
        ->assertOk()
        ->assertSee('Main Warehouse')
        ->assertSee($location->code);
});

it('shows the create location form', function () {
    actingAsSuperAdmin();

    $this->get(route('branches.create'))
        ->assertOk()
        ->assertSee('Branch Name')
        ->assertSee('Branch Code');
});

it('creates a location', function () {
    actingAsSuperAdmin();

    $response = $this->post(route('branches.store'), [
        'name' => 'Brand Shop - Cox\'s Bazar',
        'code' => 'BS01',
        'type' => 'brand_shop',
        'status' => 'active',
        'address' => 'Hotel Motel Zone',
        'phone' => '01700000000',
        'note' => 'Company outlet',
    ]);

    $response->assertRedirect(route('branches.index'));

    $this->assertDatabaseHas('locations', [
        'name' => 'Brand Shop - Cox\'s Bazar',
        'code' => 'BS01',
        'type' => 'brand_shop',
        'status' => 'active',
    ]);

    $this->assertDatabaseHas('audit_logs', [
        'event' => 'created',
        'auditable_type' => Location::class,
    ]);
});

it('validates required fields when creating a location', function () {
    actingAsSuperAdmin();

    $this->post(route('branches.store'), [])
        ->assertSessionHasErrors(['name', 'type']);
});

it('rejects a duplicate location code', function () {
    actingAsSuperAdmin();

    Location::factory()->create(['code' => 'WH01']);

    $this->post(route('branches.store'), [
        'name' => 'Second Warehouse',
        'code' => 'WH01',
        'type' => 'warehouse',
    ])->assertSessionHasErrors('code');
});

it('restores an archived location when the same code is used again', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create(['code' => 'WH-01']);
    $location->delete();

    $this->post(route('branches.store'), [
        'name' => 'Main Warehouse',
        'code' => 'WH-01',
        'type' => 'warehouse',
    ])->assertRedirect(route('branches.index'));

    $restored = Location::where('code', 'WH-01')->first();

    expect($restored)->not->toBeNull()
        ->and($restored->id)->toBe($location->id)
        ->and($restored->trashed())->toBeFalse()
        ->and(Location::withTrashed()->where('code', 'WH-01')->count())->toBe(1);
});

it('updates a location', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();

    $this->patch(route('branches.update', $location), [
        'name' => 'Updated Location',
        'code' => $location->code,
        'type' => 'sr_placement',
        'status' => 'inactive',
    ])->assertRedirect(route('branches.index'));

    $this->assertDatabaseHas('locations', [
        'id' => $location->id,
        'name' => 'Updated Location',
        'type' => 'sr_placement',
        'status' => 'inactive',
    ]);
});

it('deletes a location', function () {
    actingAsSuperAdmin();

    $location = Location::factory()->create();

    $this->delete(route('branches.destroy', $location))
        ->assertRedirect(route('branches.index'));

    $this->assertSoftDeleted('locations', ['id' => $location->id]);
});

it('denies access without the branches.manage permission', function () {
    $user = User::factory()->create();
    $user->assignRole('Sales Staff');

    $this->actingAs($user)->get(route('branches.index'))->assertForbidden();
});

it('seeds the six client branches and links outlet managers to updated branch names', function () {
    $this->seed([
        SettingsSeeder::class,
        BranchSeeder::class,
        LocationSeeder::class,
        DemoUsersSeeder::class,
    ]);

    $expectedBranches = [
        "Cox's Bazar Mobile Center -2 (Main Warehouse)",
        'Realme Store',
        'Tecno Store',
        'OPPO Store',
        'S.A Mobile World',
        'Bismillah Telecom',
    ];

    expect(Location::query()->pluck('name')->all())->toEqualCanonicalizing($expectedBranches)
        ->and(Location::mainWarehouse()?->name)->toBe("Cox's Bazar Mobile Center -2 (Main Warehouse)");

    $compliance = DayClosingService::getTodayBranchCompliance();
    expect($compliance['total_branches'])->toBe(5)
        ->and(collect($compliance['branches'])->pluck('name')->all())->not->toContain("Cox's Bazar Mobile Center -2 (Main Warehouse)");

    $outletExpectations = [
        'outletmanager1@cberp.local' => 'Realme Store',
        'outletmanager2@cberp.local' => 'Tecno Store',
        'outletmanager4@cberp.local' => 'OPPO Store',
        'outletmanager3@cberp.local' => 'S.A Mobile World',
        'outletmanager5@cberp.local' => 'Bismillah Telecom',
    ];

    foreach ($outletExpectations as $email => $branchName) {
        $outletManager = User::query()->where('email', $email)->firstOrFail();

        expect($outletManager->branch?->name)->toBe($branchName);

        $this->actingAs($outletManager)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee($branchName);

        $this->actingAs($outletManager)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee($branchName);

        $this->actingAs($outletManager)
            ->get(route('pos.index'))
            ->assertOk()
            ->assertSee($branchName);
    }

    $demoManager = User::query()->where('email', 'manager@cberp.local')->firstOrFail();
    expect($demoManager->branch?->name)->toBe('Realme Store');

    $this->actingAs($demoManager)
        ->get(route('branches.show', $demoManager->branch))
        ->assertOk()
        ->assertSee('Realme Store')
        ->assertSee('Current Branch');

    actingAsSuperAdmin();

    $this->get(route('branches.index'))
        ->assertOk()
        ->assertSee('Current Branch')
        ->assertSee('Active Branch:');

    foreach (['branches.index', 'stocks.index', 'sales-invoices.index', 'day-closings.index'] as $routeName) {
        $response = $this->get(route($routeName))->assertOk();
        foreach ($expectedBranches as $name) {
            if ($routeName === 'day-closings.index' && $name === Location::MAIN_WAREHOUSE_NAME) {
                continue;
            }
            $response->assertSee($name);
        }
    }
});
