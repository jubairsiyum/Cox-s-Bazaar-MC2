<?php

declare(strict_types=1);

use App\Enums\StockTransferStatus;
use App\Models\DsrProfile;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

it('shows incoming stock transfers in a dedicated dashboard section for a branch manager', function () {
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $branch = Location::factory()->brandShop()->create(['name' => 'Cox Flagship Outlet']);

    $manager = User::factory()->create([
        'branch_id' => $branch->id,
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
    $manager->assignRole('Outlet Manager');

    $product = Product::factory()->create(['name' => 'Galaxy A55']);
    $unit = Unit::factory()->create(['product_id' => $product->id, 'quantity' => 20]);

    $incoming = StockTransfer::factory()->inTransit()->create([
        'reference_no' => 'TRF-INC-001',
        'from_location_id' => $warehouse->id,
        'to_location_id' => $branch->id,
        'total_amount' => 180000,
    ]);

    StockTransferItem::factory()->create([
        'stock_transfer_id' => $incoming->id,
        'unit_id' => $unit->id,
        'quantity' => 6,
        'unit_price' => 30000,
        'subtotal' => 180000,
    ]);

    $this->actingAs($manager)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Incoming Stock Transfers')
        ->assertSee('TRF-INC-001')
        ->assertSee('Main Warehouse')
        ->assertSee('Galaxy A55')
        ->assertSee('6 pcs')
        ->assertSee('180,000')
        ->assertSee('Awaiting Approval')
        ->assertSee('Review &amp; Receive', false)
        ->assertSee(route('stock-transfers.show', $incoming), false);

    $this->actingAs($manager)
        ->getJson(route('dashboard.metrics'))
        ->assertOk()
        ->assertJsonPath('incoming_transfers_count', 1)
        ->assertJsonPath('incoming_transfers_units', 6);
});

it('strictly isolates incoming transfers by branch and filters out non-incoming statuses', function () {
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $ownBranch = Location::factory()->brandShop()->create(['name' => 'Teknaf Outlet']);
    $otherBranch = Location::factory()->brandShop()->create(['name' => 'Ukhiya Outlet']);

    $manager = User::factory()->create([
        'branch_id' => $ownBranch->id,
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
    $manager->assignRole('Outlet Manager');

    $unit = Unit::factory()->create(['quantity' => 50]);

    // 1. Incoming in-transit transfer -> MUST appear
    $incomingInTransit = StockTransfer::factory()->inTransit()->create([
        'reference_no' => 'TRF-OWN-INTRANSIT',
        'from_location_id' => $warehouse->id,
        'to_location_id' => $ownBranch->id,
    ]);
    StockTransferItem::factory()->create([
        'stock_transfer_id' => $incomingInTransit->id,
        'unit_id' => $unit->id,
        'quantity' => 4,
    ]);

    // 2. Incoming direct draft transfer (non-request) -> MUST appear
    $incomingDraft = StockTransfer::factory()->create([
        'reference_no' => 'TRF-OWN-DRAFT',
        'status' => StockTransferStatus::Draft->value,
        'is_request' => false,
        'from_location_id' => $warehouse->id,
        'to_location_id' => $ownBranch->id,
    ]);
    StockTransferItem::factory()->create([
        'stock_transfer_id' => $incomingDraft->id,
        'unit_id' => $unit->id,
        'quantity' => 2,
    ]);

    // 3. Another branch's incoming transfer -> MUST NOT appear
    StockTransfer::factory()->inTransit()->create([
        'reference_no' => 'TRF-OTHER-BRANCH',
        'from_location_id' => $warehouse->id,
        'to_location_id' => $otherBranch->id,
    ]);

    // 4. Outgoing transfer FROM ownBranch -> MUST NOT appear
    StockTransfer::factory()->inTransit()->create([
        'reference_no' => 'TRF-OUTGOING',
        'from_location_id' => $ownBranch->id,
        'to_location_id' => $otherBranch->id,
    ]);

    // 5. Already received, rejected, cancelled, and un-dispatched requested transfers -> MUST NOT appear
    StockTransfer::factory()->received()->create([
        'reference_no' => 'TRF-ALREADY-RECEIVED',
        'from_location_id' => $warehouse->id,
        'to_location_id' => $ownBranch->id,
    ]);
    StockTransfer::factory()->rejected()->create([
        'reference_no' => 'TRF-REJECTED',
        'from_location_id' => $warehouse->id,
        'to_location_id' => $ownBranch->id,
    ]);
    StockTransfer::factory()->cancelled()->create([
        'reference_no' => 'TRF-CANCELLED',
        'from_location_id' => $warehouse->id,
        'to_location_id' => $ownBranch->id,
    ]);
    StockTransfer::factory()->create([
        'reference_no' => 'TRF-UNAPPROVED-REQ',
        'status' => StockTransferStatus::Requested->value,
        'is_request' => true,
        'from_location_id' => $warehouse->id,
        'to_location_id' => $ownBranch->id,
    ]);

    // 6. Representative (DSR) transfer -> MUST NOT appear
    $dsrProfile = DsrProfile::factory()->create(['status' => 'active']);
    StockTransfer::factory()->inTransit()->create([
        'reference_no' => 'TRF-DSR-ONLY',
        'from_location_id' => $warehouse->id,
        'to_location_id' => null,
        'to_dsr_profile_id' => $dsrProfile->id,
    ]);

    $this->actingAs($manager)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('TRF-OWN-INTRANSIT')
        ->assertSee('TRF-OWN-DRAFT')
        ->assertSee('2 Incoming')
        ->assertSee('6 pcs')
        ->assertDontSee('TRF-OTHER-BRANCH')
        ->assertDontSee('TRF-OUTGOING')
        ->assertDontSee('TRF-ALREADY-RECEIVED')
        ->assertDontSee('TRF-REJECTED')
        ->assertDontSee('TRF-CANCELLED')
        ->assertDontSee('TRF-UNAPPROVED-REQ')
        ->assertDontSee('TRF-DSR-ONLY');
});

it('updates the branch manager dashboard immediately when an incoming transfer is received', function () {
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $branch = Location::factory()->brandShop()->create(['name' => 'Ramu Outlet']);

    $manager = User::factory()->create([
        'branch_id' => $branch->id,
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
    $manager->assignRole('Outlet Manager');

    $transfer = StockTransfer::factory()->inTransit()->create([
        'reference_no' => 'TRF-LIVE-CACHE',
        'from_location_id' => $warehouse->id,
        'to_location_id' => $branch->id,
    ]);

    // Warm cache: incoming transfer is visible
    $this->actingAs($manager)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('TRF-LIVE-CACHE');

    // Mark as received: cache invalidates automatically via StockTransfer::saved hook
    $transfer->update(['status' => StockTransferStatus::Received->value]);

    $this->actingAs($manager)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('TRF-LIVE-CACHE')
        ->assertSee('No incoming stock transfers awaiting receipt at Ramu Outlet.');
});

it('respects permissions and scope boundaries for the incoming transfers dashboard section', function () {
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $branch = Location::factory()->brandShop()->create(['name' => 'Chakaria Outlet']);

    StockTransfer::factory()->inTransit()->create([
        'reference_no' => 'TRF-PERM-CHECK',
        'from_location_id' => $warehouse->id,
        'to_location_id' => $branch->id,
    ]);

    // Sales Staff (no stock-transfers permissions) does not see the section
    $salesStaff = User::factory()->create([
        'branch_id' => $branch->id,
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
    $salesStaff->assignRole('Sales Staff');

    $this->actingAs($salesStaff)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Incoming Stock Transfers')
        ->assertDontSee('TRF-PERM-CHECK');

    // Storekeeper (stock-transfers.manage, no approve) sees the section with View Transfer
    $storekeeper = User::factory()->create([
        'branch_id' => $branch->id,
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
    $storekeeper->assignRole('Storekeeper');

    $this->actingAs($storekeeper)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Incoming Stock Transfers')
        ->assertSee('TRF-PERM-CHECK')
        ->assertSee('View Transfer')
        ->assertDontSee('Review &amp; Receive', false);

    // Super Admin on network view does not see branch-specific incoming section,
    // but sees it when scoped to the branch
    $admin = actingAsSuperAdmin();

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Incoming Stock Transfers');

    $this->actingAs($admin)
        ->get(route('dashboard', ['location_id' => $branch->id]))
        ->assertOk()
        ->assertSee('Incoming Stock Transfers')
        ->assertSee('TRF-PERM-CHECK')
        ->assertSee('Review &amp; Receive', false);
});

it('hides Field Distribution & SR widget on the branch manager portal and brand shop scope while keeping it on HQ views', function () {
    $warehouse = Location::factory()->warehouse()->create(['name' => 'Main Warehouse']);
    $brandShop = Location::factory()->brandShop()->create(['name' => 'Cox Flagship Outlet']);

    $manager = User::factory()->create([
        'branch_id' => $brandShop->id,
        'status' => 'active',
        'email_verified_at' => now(),
    ]);
    $manager->assignRole('Outlet Manager');

    // Branch Manager portal must NOT show Field Distribution & SR
    $this->actingAs($manager)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Field Distribution &amp; SR', false)
        ->assertDontSee('Active Field SRs');

    // Super Admin scoped to a brand shop must NOT show Field Distribution & SR
    $admin = actingAsSuperAdmin();

    $this->actingAs($admin)
        ->get(route('dashboard', ['location_id' => $brandShop->id]))
        ->assertOk()
        ->assertDontSee('Field Distribution &amp; SR', false)
        ->assertDontSee('Active Field SRs');

    // Super Admin on network view and Main Warehouse view STILL sees Field Distribution & SR
    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Field Distribution &amp; SR', false);

    $this->actingAs($admin)
        ->get(route('dashboard', ['location_id' => $warehouse->id]))
        ->assertOk()
        ->assertSee('Field Distribution &amp; SR', false);
});
