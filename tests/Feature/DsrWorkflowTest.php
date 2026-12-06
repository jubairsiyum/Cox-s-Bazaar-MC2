<?php

declare(strict_types=1);

use App\Enums\LocationType;
use App\Enums\ProductUnitStatus;
use App\Enums\StockTransferStatus;
use App\Models\Account;
use App\Models\Brand;
use App\Models\Customer;
use App\Models\CustomerCollection;
use App\Models\DsrBrandAssignment;
use App\Models\DsrCashDeposit;
use App\Models\DsrProfile;
use App\Models\DsrRetailer;
use App\Models\DsrStockMovement;
use App\Models\DsrStockReturn;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Retailer;
use App\Models\SalesInvoice;
use App\Models\StockTransfer;
use App\Models\Unit;
use App\Models\User;
use App\Services\DsrOperationsService;
use App\Services\ManagerLookup;
use App\Services\NotificationService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

function makeFieldRepresentative(string $type = 'dsr'): array
{
    $user = User::factory()->create(['status' => 'active']);
    $user->assignRole($type === 'dsr' ? 'DSR' : 'SR');

    $profile = DsrProfile::factory()->create([
        'user_id' => $user->id,
        'representative_type' => $type,
        'status' => 'active',
    ]);

    if ($type === 'sr') {
        expect($profile->dsr_no)->toStartWith('SR');
    }

    return [$user, $profile];
}

function makeAssignedRetailer(DsrProfile $profile): Customer
{
    $customer = Customer::factory()->create();
    $retailer = Retailer::factory()->create(['customer_id' => $customer->id]);
    DsrRetailer::factory()->create(['dsr_profile_id' => $profile->id, 'retailer_id' => $retailer->id]);

    return $customer;
}

it('shows only assigned retailers on DSR sales form and rejects unassigned retailer sales', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    $assigned = makeAssignedRetailer($profile);
    $unassigned = Customer::factory()->create();
    $location = Location::factory()->create();
    $unit = Unit::factory()->create(['quantity' => 10]);

    $this->actingAs($user)
        ->get(route('dsrs.sales', $profile))
        ->assertOk()
        ->assertSee($assigned->name)
        ->assertDontSee($unassigned->name);

    $this->actingAs($user)
        ->post(route('dsrs.sales.store', $profile), [
            'invoice_date' => now()->format('Y-m-d H:i'),
            'submission_key' => (string) Str::uuid(),
            'customer_id' => $unassigned->id,
            'location_id' => $location->id,
            'paid_amount' => 100,
            'items' => [['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 100, 'discount' => 0]],
        ])
        ->assertStatus(403);
});

it('moves stock into representative custody without recording revenue, then sells from assigned stock', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    $retailer = makeAssignedRetailer($profile);
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 10]);

    actingAsSuperAdmin();
    $this->post(route('dsrs.issues.store', $profile), [
        'submission_key' => (string) Str::uuid(),
        'unit_id' => $unit->id,
        'quantity' => 4,
        'location_id' => $warehouse->id,
    ])->assertRedirect();

    expect((int) $unit->fresh()->quantity)->toBe(6)
        ->and((int) DsrStockMovement::query()->where('dsr_profile_id', $profile->id)->sum('quantity'))->toBe(4)
        ->and(Account::query()->where('name', 'like', 'Representative Cash Custody%')->exists())->toBeFalse();

    $salePayload = [
        'invoice_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $retailer->id,
        'location_id' => $warehouse->id,
        'paid_amount' => 0,
        'items' => [['unit_id' => $unit->id, 'quantity' => 2, 'unit_price' => 50, 'discount' => 0]],
    ];
    $this->actingAs($user)->post(route('dsrs.sales.store', $profile), $salePayload)->assertRedirect();
    $this->post(route('dsrs.sales.store', $profile), $salePayload)->assertRedirect();

    $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
    expect($invoice->sale_channel)->toBe('dsr')
        ->and($invoice->status->value)->toBe('posted')
        ->and(SalesInvoice::query()->where('submission_key', $salePayload['submission_key'])->count())->toBe(1)
        ->and((int) DsrStockMovement::query()->where('dsr_profile_id', $profile->id)->sum('quantity'))->toBe(2)
        ->and((int) $unit->fresh()->quantity)->toBe(6);

    $this->actingAs($user)
        ->get(route('dsrs.index'))
        ->assertOk()
        ->assertSeeText('Stock accountability')
        ->assertSeeText('Received')
        ->assertSeeText('Sold')
        ->assertSeeText('Remaining')
        ->assertSeeText('4 units')
        ->assertSeeText('2 units');
});

it('lets an SR or DSR receive a stock transfer with actual quantities', function (): void {
    [$user, $profile] = makeFieldRepresentative('sr');
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $destination = Location::factory()->create();
    $unit = Unit::factory()->create(['quantity' => 10]);

    stockAtLocation($unit, 10, $warehouse->id);

    actingAsSuperAdmin();
    $this->post(route('stock-transfers.store'), [
        'transfer_date' => now()->format('Y-m-d\TH:i'),
        'status' => StockTransferStatus::Draft->value,
        'from_location_id' => $warehouse->id,
        'to_recipient' => 'dsr:'.$profile->id,
        'shipping_charges' => 0,
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => 10, 'unit_price' => 100],
        ],
    ])->assertRedirect();

    $transfer = StockTransfer::query()->latest('id')->firstOrFail();
    expect($transfer->to_dsr_profile_id)->toBe($profile->id);

    $this->patch(route('stock-transfers.dispatch', $transfer))
        ->assertRedirect(route('stock-transfers.index'));

    $this->actingAs($user)
        ->get(route('stock-transfers.show', $transfer))
        ->assertOk()
        ->assertSee('Confirm received stock')
        ->assertSee($profile->dsr_no);

    $this->actingAs($user)
        ->patch(route('stock-transfers.approve', $transfer->fresh()), [
            'received_quantities' => [$transfer->items()->firstOrFail()->id => 8],
        ])
        ->assertRedirect();

    expect($transfer->fresh()->status)->toBe(StockTransferStatus::Received)
        ->and((int) $unit->fresh()->quantity)->toBe(2)
        ->and((int) DsrStockMovement::query()->where('dsr_profile_id', $profile->id)->sum('quantity'))->toBe(8);

    $this->actingAs($user)
        ->get(route('dsrs.stock', $profile))
        ->assertOk()
        ->assertSee($unit->product->name)
        ->assertSee('8 units')
        ->assertSee('Recent stock movements');
});

it('pre-fills the actual received quantity for a transfer created directly in transit', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 2]);
    stockAtLocation($unit, 2, $warehouse->id);

    actingAsSuperAdmin();
    $this->post(route('stock-transfers.store'), [
        'transfer_date' => now()->format('Y-m-d\\TH:i'),
        'status' => StockTransferStatus::InTransit->value,
        'from_location_id' => $warehouse->id,
        'to_recipient' => 'dsr:'.$profile->id,
        'shipping_charges' => 0,
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => 2, 'unit_price' => 100],
        ],
    ])->assertRedirect();

    $transfer = StockTransfer::query()->latest('id')->firstOrFail();

    $this->actingAs($user)
        ->get(route('stock-transfers.show', $transfer))
        ->assertOk()
        ->assertSee('value="2"', false)
        ->assertSee('max="2"', false);

    $this->actingAs($user)
        ->patch(route('stock-transfers.approve', $transfer), [
            'received_quantities' => [$transfer->items()->firstOrFail()->id => 2],
        ])
        ->assertRedirect(route('dsrs.stock-transfers', $profile));

    expect($transfer->fresh()->items()->firstOrFail()->dispatchedQty())->toBe(2)
        ->and($transfer->fresh()->items()->firstOrFail()->receivedQty())->toBe(2)
        ->and((int) DsrStockMovement::query()->where('dsr_profile_id', $profile->id)->sum('quantity'))->toBe(2);
});

it('does not create a DSR transfer when the selected branch has no source stock', function (): void {
    [, $profile] = makeFieldRepresentative('sr');
    $source = Location::factory()->create(['name' => 'Bandarban Branch']);
    $unit = Unit::factory()->create(['quantity' => 0]);

    actingAsSuperAdmin();

    $this->post(route('stock-transfers.store'), [
        'transfer_date' => now()->format('Y-m-d\\TH:i'),
        'status' => StockTransferStatus::InTransit->value,
        'from_location_id' => $source->id,
        'to_recipient' => 'dsr:'.$profile->id,
        'shipping_charges' => 0,
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => 5, 'unit_price' => 100],
        ],
    ])
        ->assertSessionHasErrors(['items.0.quantity' => "No stock available at {$source->name}."]);

    $this->assertDatabaseCount('stock_transfers', 0);
});

it('returns the DSR to its portal after accepting zero received quantity', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 10]);
    stockAtLocation($unit, 10, $warehouse->id);

    actingAsSuperAdmin();
    $this->post(route('stock-transfers.store'), [
        'transfer_date' => now()->format('Y-m-d\\TH:i'),
        'status' => StockTransferStatus::Draft->value,
        'from_location_id' => $warehouse->id,
        'to_recipient' => 'dsr:'.$profile->id,
        'shipping_charges' => 0,
        'items' => [
            ['unit_id' => $unit->id, 'quantity' => 10, 'unit_price' => 100],
        ],
    ])->assertRedirect();

    $transfer = StockTransfer::query()->latest('id')->firstOrFail();
    $this->patch(route('stock-transfers.dispatch', $transfer))->assertRedirect();

    $response = $this->actingAs($user)->patch(route('stock-transfers.approve', $transfer->fresh()), [
        'received_quantities' => [$transfer->items()->firstOrFail()->id => 0],
    ]);

    $response->assertRedirect(route('dsrs.stock-transfers', $profile));
    $response->assertSessionHas('success');

    expect($transfer->fresh()->status)->toBe(StockTransferStatus::Received)
        ->and((int) $unit->fresh()->quantity)->toBe(10)
        ->and((int) DsrStockMovement::query()->where('dsr_profile_id', $profile->id)->sum('quantity'))->toBe(0);
});

it('shows incoming stock transfers in the representative approval section', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    [, $otherProfile] = makeFieldRepresentative();
    $unit = Unit::factory()->create(['quantity' => 0]);
    $transfer = StockTransfer::factory()->inTransit()->create([
        'to_dsr_profile_id' => $profile->id,
        'reference_no' => 'TRF-DSR-INCOMING',
    ]);
    $transfer->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 5,
        'dispatched_quantity' => 5,
        'unit_price' => 100,
        'subtotal' => 500,
    ]);
    $otherTransfer = StockTransfer::factory()->inTransit()->create([
        'to_dsr_profile_id' => $otherProfile->id,
        'reference_no' => 'TRF-DSR-OTHER',
    ]);

    $this->actingAs($user)
        ->get(route('dsrs.stock-transfers', $profile))
        ->assertOk()
        ->assertSee('Incoming Stock Transfers')
        ->assertSee('TRF-DSR-INCOMING')
        ->assertSee('Review &amp; accept', false)
        ->assertSee($unit->product->name)
        ->assertDontSee($otherTransfer->reference_no);
});

it('limits the field representative portal to its own workspace', function (): void {
    [$user, $profile] = makeFieldRepresentative();

    $this->actingAs($user)
        ->get(route('dsrs.index'))
        ->assertOk()
        ->assertSee('Incoming stock')
        ->assertSee('Hand Stock')
        ->assertSee('Sales Today')
        ->assertSee('Cash Held')
        ->assertSee('Retailer Due')
        ->assertSee('Stock accountability')
        ->assertSee('Retailer Payments &amp; Due', false)
        ->assertSee('Recent stock movements')
        ->assertDontSee('Active Representatives')
        ->assertDontSee('Daily actions')
        ->assertDontSee('Field Representatives')
        ->assertSee(route('dsrs.stock-transfers', $profile))
        ->assertDontSee('href="/products"', false)
        ->assertDontSee('href="/stocks"', false)
        ->assertDontSee('href="/requests"', false)
        ->assertDontSee('href="/customers"', false);

    $this->get(route('products.index'))->assertForbidden();
    $this->get(route('stocks.index'))->assertForbidden();
    $this->get(route('requests.index'))->assertForbidden();
    $this->get(route('customers.index'))->assertForbidden();
});

it('does not expose another representative hand stock ledger', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    [, $otherProfile] = makeFieldRepresentative('sr');

    $this->actingAs($user)
        ->get(route('dsrs.stock', $otherProfile))
        ->assertForbidden();
});

it('supports SR sales through the Main Warehouse and tracks assigned SR stock', function (): void {
    [$user, $profile] = makeFieldRepresentative('sr');
    $customer = makeAssignedRetailer($profile);
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 8]);
    $operations = app(DsrOperationsService::class);
    $operations->issue($profile, $unit, 3, $warehouse->id);

    $this->actingAs($user)->post(route('dsrs.sales.store', $profile), [
        'invoice_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'location_id' => $warehouse->id,
        'paid_amount' => 0,
        'items' => [['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 100, 'discount' => 0]],
    ])->assertRedirect();

    $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
    expect($invoice->sale_channel)->toBe('sr')
        ->and((int) DsrStockMovement::query()->where('dsr_profile_id', $profile->id)->sum('quantity'))->toBe(2)
        ->and((int) $unit->fresh()->quantity)->toBe(5);
});

it('rejects collection allocations to another retailer and above current outstanding due', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    $assigned = makeAssignedRetailer($profile);
    $unassigned = Customer::factory()->create();
    $location = Location::factory()->create();
    $unit = Unit::factory()->create();
    $invoice = SalesInvoice::factory()->create(['customer_id' => $unassigned->id, 'dsr_profile_id' => DsrProfile::factory()->create(['representative_type' => 'dsr'])->id, 'location_id' => $location->id, 'status' => 'posted', 'grand_total' => 100, 'paid_amount' => 0, 'due_amount' => 100]);
    $invoice->items()->create(['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 100, 'discount' => 0, 'subtotal' => 100]);

    $payload = [
        'collection_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $assigned->id,
        'amount' => 50,
        'method' => 'cash',
        'location_id' => $location->id,
        'allocations' => [['sales_invoice_id' => $invoice->id, 'amount' => 50]],
    ];
    $this->actingAs($user)->post(route('dsrs.collections.store', $profile), $payload)->assertStatus(422);

    $assignedInvoice = SalesInvoice::factory()->create(['customer_id' => $assigned->id, 'dsr_profile_id' => $profile->id, 'location_id' => $location->id, 'status' => 'posted', 'grand_total' => 40, 'paid_amount' => 0, 'due_amount' => 40]);
    $assignedInvoice->items()->create(['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 40, 'discount' => 0, 'subtotal' => 40]);
    $payload['submission_key'] = (string) Str::uuid();
    $payload['allocations'] = [['sales_invoice_id' => $assignedInvoice->id, 'amount' => 50]];
    $this->post(route('dsrs.collections.store', $profile), $payload)->assertStatus(422);
});

it('submits a settlement before an administrator can approve it', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    $settlement = $profile->settlements()->create(['period_from' => today(), 'period_to' => today(), 'status' => 'draft']);

    $this->actingAs($user)->post(route('dsrs.settlement.submit', [$profile, $settlement]))->assertRedirect();
    expect($settlement->fresh()->status)->toBe('submitted');

    actingAsSuperAdmin();
    $this->post(route('dsrs.settlements.approve', $settlement))->assertRedirect();
    expect($settlement->fresh()->status)->toBe('approved');
});

it('prevents the representative from approving their own settlement', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    $settlement = $profile->settlements()->create(['period_from' => today(), 'period_to' => today(), 'status' => 'submitted']);

    $this->actingAs($user)->post(route('dsrs.settlements.approve', $settlement))->assertStatus(403);
});

it('allows authorized reopening of an approved settlement and requires resubmission', function (): void {
    [$representative, $profile] = makeFieldRepresentative();
    $settlement = $profile->settlements()->create(['period_from' => today(), 'period_to' => today(), 'status' => 'approved']);
    actingAsSuperAdmin();
    $this->post(route('dsrs.settlements.reopen', $settlement), ['note' => 'Recheck returned stock count'])->assertRedirect();
    expect($settlement->fresh()->status)->toBe('reopened');

    $this->actingAs($representative)->get(route('dsrs.settlement', $profile))->assertOk();
    expect($settlement->fresh()->status)->toBe('reopened');
    $this->post(route('dsrs.settlement.submit', [$profile, $settlement]))->assertRedirect();
    expect($settlement->fresh()->status)->toBe('submitted');
});

it('provides representative-scoped field reports with CSV export', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    $customer = makeAssignedRetailer($profile);
    $location = Location::factory()->create();
    $invoice = SalesInvoice::factory()->create([
        'customer_id' => $customer->id,
        'dsr_profile_id' => $profile->id,
        'location_id' => $location->id,
        'sale_channel' => 'dsr',
        'status' => 'posted',
        'grand_total' => 100,
        'paid_amount' => 0,
        'due_amount' => 100,
    ]);

    $this->actingAs($user)
        ->get(route('field-reports.index', ['report' => 'sales']))
        ->assertOk()
        ->assertSee($invoice->invoice_no);

    $this->get(route('field-reports.index', ['report' => 'sales', 'export' => 'csv']))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8');
});

it('shows field operation and approval routes in the Super Admin sidebar', function (): void {
    actingAsSuperAdmin();

    $this->get(route('dsrs.index'))
        ->assertOk()
        ->assertSee('Field Sales Operations')
        ->assertSee('DSR Operations')
        ->assertSee('Settlement Approvals')
        ->assertSee('Deposit Approvals')
        ->assertSee('Stock Return Approvals')
        ->assertSee('/dsr-settlements')
        ->assertSee('/dsr-deposits')
        ->assertSee('/dsr-stock-returns')
        ->assertSee('/retailers/create')
        ->assertSee('/field-reports')
        ->assertSee('/users/create');

    $this->get(route('retailers.index'))
        ->assertOk()
        ->assertSee('Retailer Directory')
        ->assertSee(route('retailers.create'));
});

it('shows the assigned retailer due ledger from posted invoices and collections', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    $customer = makeAssignedRetailer($profile);
    $unit = Unit::factory()->create();
    $location = Location::factory()->create();
    $invoice = SalesInvoice::factory()->create([
        'customer_id' => $customer->id,
        'dsr_profile_id' => $profile->id,
        'location_id' => $location->id,
        'status' => 'posted',
        'grand_total' => 100,
        'paid_amount' => 0,
        'due_amount' => 100,
    ]);
    $invoice->items()->create(['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 100, 'discount' => 0, 'subtotal' => 100]);

    $this->actingAs($user)
        ->get(route('retailers.ledger', $customer->retailer))
        ->assertOk()
        ->assertSee($invoice->invoice_no)
        ->assertSee('100.00');
});

it('returns unsold stock to the main warehouse without recording a sale', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 10]);
    $operations = app(DsrOperationsService::class);
    $operations->issue($profile, $unit, 4, $warehouse->id);
    $operations->returnToWarehouse($profile, $unit, 2, $warehouse->id);

    expect((int) $unit->fresh()->quantity)->toBe(8)
        ->and((int) DsrStockMovement::query()->where('dsr_profile_id', $profile->id)->sum('quantity'))->toBe(2)
        ->and(DsrStockMovement::query()->where('dsr_profile_id', $profile->id)->where('type', 'return')->exists())->toBeTrue();
});

it('issues multiple products under one warehouse stock issue reference and deduplicates resubmission', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $firstUnit = Unit::factory()->create(['quantity' => 10]);
    $secondUnit = Unit::factory()->create(['quantity' => 8]);
    $payload = [
        'submission_key' => (string) Str::uuid(),
        'movement' => 'issue',
        'location_id' => $warehouse->id,
        'items' => [
            ['unit_id' => $firstUnit->id, 'quantity' => 2],
            ['unit_id' => $secondUnit->id, 'quantity' => 3],
        ],
    ];

    actingAsSuperAdmin();
    $this->post(route('dsrs.issues.store', $profile), $payload)->assertRedirect();
    $this->post(route('dsrs.issues.store', $profile), $payload)->assertRedirect();

    $movements = DsrStockMovement::query()->where('dsr_profile_id', $profile->id)->where('type', 'issue')->get();
    expect($movements)->toHaveCount(2)
        ->and($movements->pluck('issue_reference')->unique())->toHaveCount(1)
        ->and($movements->first()->issue_reference)->toStartWith('DSI')
        ->and((int) $firstUnit->fresh()->quantity)->toBe(8)
        ->and((int) $secondUnit->fresh()->quantity)->toBe(5);
});

it('holds representative returns pending until warehouse confirmation restores warehouse stock', function (): void {
    [$representative, $profile] = makeFieldRepresentative();
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 10]);

    actingAsSuperAdmin();
    $this->post(route('dsrs.issues.store', $profile), [
        'submission_key' => (string) Str::uuid(),
        'movement' => 'issue',
        'location_id' => $warehouse->id,
        'items' => [['unit_id' => $unit->id, 'quantity' => 4]],
    ])->assertRedirect();
    $warehouseStockBeforeReturn = (int) $unit->fresh()->quantity;

    $returnPayload = [
        'submission_key' => (string) Str::uuid(),
        'items' => [['unit_id' => $unit->id, 'quantity' => 2]],
        'note' => 'Unsold stock returned at weekly visit',
    ];
    $this->actingAs($representative)->post(route('dsrs.stock-returns.store', $profile), $returnPayload)->assertRedirect();
    $stockReturn = DsrStockReturn::query()->firstOrFail();
    expect($stockReturn->status)->toBe('pending')
        ->and((int) $unit->fresh()->quantity)->toBe($warehouseStockBeforeReturn)
        ->and((int) DsrStockMovement::query()->where('dsr_profile_id', $profile->id)->sum('quantity'))->toBe(4);

    actingAsSuperAdmin();
    $this->post(route('dsrs.stock-returns.approve', $stockReturn))->assertRedirect();

    expect($stockReturn->fresh()->status)->toBe('approved')
        ->and((int) $unit->fresh()->quantity)->toBe($warehouseStockBeforeReturn + 2)
        ->and((int) DsrStockMovement::query()->where('dsr_profile_id', $profile->id)->sum('quantity'))->toBe(2)
        ->and(DsrStockMovement::query()->where('reference_type', $stockReturn->getMorphClass())->where('reference_id', $stockReturn->id)->exists())->toBeTrue();
});

it('allows authorized administrators to initiate returns but keeps approval separate', function (): void {
    [, $profile] = makeFieldRepresentative();
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 6]);
    $initiator = actingAsSuperAdmin();
    $this->post(route('dsrs.issues.store', $profile), [
        'submission_key' => (string) Str::uuid(),
        'movement' => 'issue',
        'location_id' => $warehouse->id,
        'items' => [['unit_id' => $unit->id, 'quantity' => 3]],
    ])->assertRedirect();

    $this->post(route('dsrs.stock-returns.store', $profile), [
        'submission_key' => (string) Str::uuid(),
        'items' => [['unit_id' => $unit->id, 'quantity' => 1]],
        'note' => 'Admin initiated on behalf of the DSR',
    ])->assertRedirect();
    $stockReturn = DsrStockReturn::query()->firstOrFail();
    expect($stockReturn->requested_by)->toBe($initiator->id)
        ->and($stockReturn->status)->toBe('pending');

    $this->post(route('dsrs.stock-returns.approve', $stockReturn))->assertForbidden();
    actingAsSuperAdmin();
    $this->post(route('dsrs.stock-returns.approve', $stockReturn))->assertRedirect();
    expect($stockReturn->fresh()->status)->toBe('approved');
});

it('restricts representative sales to currently assigned brands when brand responsibilities are configured', function (): void {
    [$representative, $profile] = makeFieldRepresentative('sr');
    $customer = makeAssignedRetailer($profile);
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $assignedBrand = Brand::factory()->create(['name' => 'Realme']);
    $otherBrand = Brand::factory()->create(['name' => 'Walton']);
    $assignedUnit = Unit::factory()->for(Product::factory()->create(['brand_id' => $assignedBrand->id]))->create(['quantity' => 5]);
    $restrictedUnit = Unit::factory()->for(Product::factory()->create(['brand_id' => $otherBrand->id]))->create(['quantity' => 5]);

    actingAsSuperAdmin();
    $this->post(route('dsrs.issues.store', $profile), ['submission_key' => (string) Str::uuid(), 'unit_id' => $assignedUnit->id, 'quantity' => 2])->assertRedirect();
    $this->post(route('dsrs.issues.store', $profile), ['submission_key' => (string) Str::uuid(), 'unit_id' => $restrictedUnit->id, 'quantity' => 2])->assertRedirect();
    DsrBrandAssignment::query()->create(['dsr_profile_id' => $profile->id, 'brand_id' => $assignedBrand->id, 'assigned_from' => today(), 'active' => true]);

    $salePayload = [
        'invoice_date' => now()->format('Y-m-d H:i'),
        'customer_id' => $customer->id,
        'location_id' => $warehouse->id,
        'paid_amount' => 0,
        'items' => [['unit_id' => $restrictedUnit->id, 'quantity' => 1, 'unit_price' => 100, 'discount' => 0]],
    ];

    $this->actingAs($representative)->post(route('dsrs.sales.store', $profile), [...$salePayload, 'submission_key' => (string) Str::uuid()])
        ->assertStatus(403);
    expect(SalesInvoice::query()->where('dsr_profile_id', $profile->id)->count())->toBe(0);

    $this->post(route('dsrs.sales.store', $profile), [...$salePayload, 'submission_key' => (string) Str::uuid(), 'items' => [['unit_id' => $assignedUnit->id, 'quantity' => 1, 'unit_price' => 100, 'discount' => 0]]])
        ->assertRedirect();
    expect(SalesInvoice::query()->where('dsr_profile_id', $profile->id)->count())->toBe(1);
});

it('tracks cash collections in representative custody and records office deposit as an account transfer', function (): void {
    [$representative, $profile] = makeFieldRepresentative();
    $customer = makeAssignedRetailer($profile);
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 5]);

    actingAsSuperAdmin();
    $this->post(route('dsrs.issues.store', $profile), ['submission_key' => (string) Str::uuid(), 'unit_id' => $unit->id, 'quantity' => 2, 'location_id' => $warehouse->id])->assertRedirect();

    $salePayload = [
        'invoice_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'location_id' => $warehouse->id,
        'paid_amount' => 30,
        'initial_payment_method' => 'cash',
        'items' => [['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 100, 'discount' => 0]],
    ];
    $this->actingAs($representative)->post(route('dsrs.sales.store', $profile), $salePayload)->assertRedirect();

    $custody = Account::query()->where('name', "Representative Cash Custody — {$profile->dsr_no}")->firstOrFail();
    expect((float) $custody->current_balance)->toBe(30.0)
        ->and($profile->cashMovements()->where('type', 'collection')->count())->toBe(1);

    $invoice = SalesInvoice::query()->where('submission_key', $salePayload['submission_key'])->firstOrFail();
    $collectionPayload = [
        'collection_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'amount' => 20,
        'method' => 'cash',
        'location_id' => $warehouse->id,
        'allocations' => [['sales_invoice_id' => $invoice->id, 'amount' => 20]],
    ];
    $this->post(route('dsrs.collections.store', $profile), $collectionPayload)->assertRedirect();
    $this->post(route('dsrs.collections.store', $profile), $collectionPayload)->assertRedirect();
    expect(CustomerCollection::query()->where('submission_key', $collectionPayload['submission_key'])->count())->toBe(1)
        ->and((float) $custody->fresh()->current_balance)->toBe(50.0);

    $officeAccount = Account::factory()->cash()->create(['current_balance' => 0]);
    $deposit = DsrCashDeposit::query()->create([
        'dsr_profile_id' => $profile->id,
        'account_id' => $officeAccount->id,
        'amount' => 50,
        'reference_no' => 'DPT-TEST-10001',
        'deposit_date' => now(),
        'status' => 'pending',
        'created_by' => $representative->id,
    ]);

    actingAsSuperAdmin();
    $this->post(route('dsrs.deposits.approve', $deposit))->assertRedirect();
    $deposit->refresh();
    $custody->refresh();

    expect($deposit->status)->toBe('approved')
        ->and((float) $custody->current_balance)->toBe(0.0)
        ->and((float) $officeAccount->fresh()->current_balance)->toBe(50.0)
        ->and($deposit->account_transfer_id)->not->toBeNull()
        ->and((float) $profile->cashMovements()->sum('amount'))->toBe(0.0);
});

it('reconciles issued, sold, and remaining hand stock in the daily closing flow', function (): void {
    [$representative, $profile] = makeFieldRepresentative('sr');
    $customer = makeAssignedRetailer($profile);
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 10]);

    actingAsSuperAdmin();
    $this->get(route('dsrs.ledger', $profile))
        ->assertOk()
        ->assertSee($unit->product->name);

    $this->post(route('dsrs.issues.store', $profile), [
        'submission_key' => (string) Str::uuid(),
        'unit_id' => $unit->id,
        'quantity' => 10,
        'location_id' => $warehouse->id,
    ])->assertRedirect();

    $this->actingAs($representative)->post(route('dsrs.sales.store', $profile), [
        'invoice_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'location_id' => $warehouse->id,
        'paid_amount' => 0,
        'items' => [['unit_id' => $unit->id, 'quantity' => 8, 'unit_price' => 100, 'discount' => 0]],
    ])->assertRedirect();

    expect(app(DsrOperationsService::class)->quantity($profile->id, $unit->id))->toBe(2);

    $this->get(route('dsrs.settlement', $profile))
        ->assertOk()
        ->assertSee('Day closing')
        ->assertSee('Expected closing')
        ->assertSee('>2<', false);
});

it('scopes DSR notifications strictly to the representative and fires alerts across all DSR operations', function (): void {
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $otherBranch = Location::factory()->create(['name' => 'Teknaf Branch']);

    $dsrUser = User::factory()->create(['status' => 'active', 'branch_id' => $warehouse->id]);
    $dsrUser->assignRole('DSR');
    $profile = DsrProfile::factory()->create(['user_id' => $dsrUser->id, 'representative_type' => 'dsr', 'status' => 'active']);

    [$otherRep, $otherProfile] = makeFieldRepresentative('dsr');
    $customer = makeAssignedRetailer($profile);
    $unit = Unit::factory()->create(['quantity' => 10]);
    stockAtLocation($unit, 10, $warehouse->id);

    // Branch-tagged alerts must not be routed to DSR via ManagerLookup or surfaced in DSR's feed.
    expect(ManagerLookup::managersFor($warehouse->id)->contains('id', $dsrUser->id))->toBeFalse();
    NotificationService::notify($dsrUser, 'Unrelated Warehouse Alert', 'Branch only', '/stocks', 'info', $warehouse->id);
    NotificationService::notify($dsrUser, 'Other Branch Alert', 'Teknaf only', '/stocks', 'info', $otherBranch->id);

    // 1. Stock transfer dispatched to DSR & accepted by DSR
    actingAsSuperAdmin();
    $this->post(route('stock-transfers.store'), [
        'transfer_date' => now()->format('Y-m-d\TH:i'),
        'status' => StockTransferStatus::Draft->value,
        'from_location_id' => $warehouse->id,
        'to_recipient' => 'dsr:'.$profile->id,
        'shipping_charges' => 0,
        'items' => [['unit_id' => $unit->id, 'quantity' => 4, 'unit_price' => 100]],
    ])->assertRedirect();
    $transfer = StockTransfer::query()->latest('id')->firstOrFail();
    $this->patch(route('stock-transfers.dispatch', $transfer))->assertRedirect();
    $this->actingAs($dsrUser)->patch(route('stock-transfers.approve', $transfer->fresh()), [
        'received_quantities' => [$transfer->items()->firstOrFail()->id => 4],
    ])->assertRedirect();

    // 2. Field sale + collection + provisional retailer + deposit + stock return + settlement
    $this->actingAs($dsrUser)->post(route('dsrs.sales.store', $profile), [
        'invoice_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'location_id' => $warehouse->id,
        'paid_amount' => 50,
        'initial_payment_method' => 'cash',
        'items' => [['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 100, 'discount' => 0]],
    ])->assertRedirect();

    $invoice = SalesInvoice::query()->where('dsr_profile_id', $profile->id)->latest('id')->firstOrFail();
    $this->actingAs($dsrUser)->post(route('dsrs.collections.store', $profile), [
        'collection_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'amount' => 20,
        'method' => 'cash',
        'location_id' => $warehouse->id,
        'allocations' => [['sales_invoice_id' => $invoice->id, 'amount' => 20]],
    ])->assertRedirect();

    $officeAccount = Account::factory()->cash()->create(['current_balance' => 0]);
    $this->actingAs($dsrUser)->post(route('dsrs.deposits.store', $profile), [
        'account_id' => $officeAccount->id,
        'amount' => 30,
        'deposit_date' => now()->format('Y-m-d H:i'),
        'reference_no' => 'DEP-NOTIF-01',
    ])->assertRedirect();

    $this->actingAs($dsrUser)->post(route('dsrs.stock-returns.store', $profile), [
        'submission_key' => (string) Str::uuid(),
        'items' => [['unit_id' => $unit->id, 'quantity' => 1]],
    ])->assertRedirect();

    $this->actingAs($dsrUser)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertDontSee('Unrelated Warehouse Alert')
        ->assertDontSee('Other Branch Alert')
        ->assertSee("Stock transfer '{$transfer->reference_no}'")
        ->assertSee("Incoming stock '{$transfer->reference_no}' received.")
        ->assertSee("Field sale '{$invoice->invoice_no}' posted.")
        ->assertSee("Cash deposit 'DEP-NOTIF-01' submitted.")
        ->assertSee('submitted.');

    $this->actingAs($otherRep)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertDontSee($invoice->invoice_no)
        ->assertDontSee('DEP-NOTIF-01');
});

it('highlights active DSR sidebar items and shows Hand Stock, retailers, and dynamic movement tracking in My Workspace', function (): void {
    [$user, $profile] = makeFieldRepresentative('dsr');
    $retailerCustomer = makeAssignedRetailer($profile);
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 10]);
    stockAtLocation($unit, 10, $warehouse->id);

    actingAsSuperAdmin();
    $this->post(route('stock-transfers.store'), [
        'transfer_date' => now()->format('Y-m-d\TH:i'),
        'status' => StockTransferStatus::Draft->value,
        'from_location_id' => $warehouse->id,
        'to_recipient' => 'dsr:'.$profile->id,
        'shipping_charges' => 0,
        'items' => [['unit_id' => $unit->id, 'quantity' => 5, 'unit_price' => 100]],
    ])->assertRedirect();
    $transfer = StockTransfer::query()->latest('id')->firstOrFail();
    $this->patch(route('stock-transfers.dispatch', $transfer))->assertRedirect();

    // While transfer is In Transit, Hand Stock shows Awaiting Approval & From -> To route dynamically.
    $this->actingAs($user)
        ->get(route('dsrs.stock', $profile))
        ->assertOk()
        ->assertSee('Main Warehouse')
        ->assertSee('Awaiting Approval')
        ->assertSee($transfer->reference_no)
        ->assertSee('bg-brand-500/10 text-brand-500 font-semibold ring-1 ring-brand-500/20', false);

    // Accept incoming stock and record a sale.
    $this->actingAs($user)->patch(route('stock-transfers.approve', $transfer->fresh()), [
        'received_quantities' => [$transfer->items()->firstOrFail()->id => 5],
    ])->assertRedirect();

    $this->actingAs($user)->post(route('dsrs.sales.store', $profile), [
        'invoice_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $retailerCustomer->id,
        'location_id' => $warehouse->id,
        'paid_amount' => 100,
        'initial_payment_method' => 'cash',
        'items' => [['unit_id' => $unit->id, 'quantity' => 2, 'unit_price' => 100, 'discount' => 0]],
    ])->assertRedirect();

    // My Workspace shows Hand Stock button in tab bar, assigned retailer in Record Sale dropdown,
    // and dynamic Received / Delivered statuses + From -> To routes in Stock movement history.
    $this->actingAs($user)
        ->get(route('dsrs.ledger', $profile))
        ->assertOk()
        ->assertSee('Hand Stock')
        ->assertSee($retailerCustomer->name)
        ->assertSee('Main Warehouse')
        ->assertSee('Received')
        ->assertSee('Delivered')
        ->assertSee("href=\"/dsrs/{$profile->id}/ledger\"", false)
        ->assertSee("href=\"/dsrs/{$profile->id}/stock\"", false);

    // Any active retailer from the Retailer Directory appears in the DSR dropdown even without route assignment.
    $directoryCustomer = Customer::factory()->create(['name' => 'Shop Directory Test', 'status' => 'active']);
    Retailer::factory()->create(['customer_id' => $directoryCustomer->id, 'status' => 'active']);

    $this->actingAs($user)
        ->get(route('dsrs.ledger', $profile))
        ->assertOk()
        ->assertSee('Shop Directory Test');
});

it('credits draft representative transfers on approval and displays accepted IMEIs on incoming and hand stock pages', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $product = Product::factory()->create(['name' => 'Galaxy A55']);
    $unit = Unit::factory()->create(['product_id' => $product->id, 'quantity' => 2]);
    stockAtLocation($unit, 2, $warehouse->id);
    $pu1 = ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => $warehouse->id,
        'status' => ProductUnitStatus::InStock->value,
        'imei_1' => '351111111111111',
    ]);
    $pu2 = ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => $warehouse->id,
        'status' => ProductUnitStatus::InStock->value,
        'imei_1' => '352222222222222',
    ]);

    actingAsSuperAdmin();
    $this->post(route('stock-transfers.store'), [
        'transfer_date' => now()->format('Y-m-d\TH:i'),
        'status' => StockTransferStatus::Draft->value,
        'from_location_id' => $warehouse->id,
        'to_recipient' => 'dsr:'.$profile->id,
        'shipping_charges' => 0,
        'items' => [
            [
                'unit_id' => $unit->id,
                'quantity' => 2,
                'unit_price' => 500,
                'product_unit_ids' => [$pu1->id, $pu2->id],
            ],
        ],
    ])->assertRedirect();

    $transfer = StockTransfer::query()->latest('id')->firstOrFail();

    $this->actingAs($user)
        ->get(route('stock-transfers.show', $transfer))
        ->assertOk()
        ->assertSee('Approve')
        ->assertSee('Confirm received stock')
        ->assertSee('351111111111111')
        ->assertSee('value="2"', false);

    // Approving without explicit received_quantities must still receive full transfer quantity.
    $this->actingAs($user)
        ->patch(route('stock-transfers.approve', $transfer))
        ->assertRedirect(route('dsrs.stock-transfers', $profile));

    expect($transfer->fresh()->status)->toBe(StockTransferStatus::Received)
        ->and((int) DsrStockMovement::query()->where('dsr_profile_id', $profile->id)->sum('quantity'))->toBe(2)
        ->and($pu1->fresh()->location_id)->toBeNull()
        ->and($pu2->fresh()->location_id)->toBeNull();

    $this->actingAs($user)
        ->get(route('dsrs.stock-transfers', $profile))
        ->assertOk()
        ->assertSee('Current Hand Stock')
        ->assertSee('Recently Accepted Transfers')
        ->assertSee($transfer->reference_no)
        ->assertSee('Galaxy A55')
        ->assertSee('351111111111111')
        ->assertSee(route('dsrs.stock', $profile));

    $this->actingAs($user)
        ->get(route('dsrs.stock', $profile))
        ->assertOk()
        ->assertSee('Galaxy A55')
        ->assertSee('351111111111111')
        ->assertSee('352222222222222')
        ->assertSee('2 units');
});

it('hides global product search for DSR, routes transfer invoice Back without 403, and prints individual product rows with IMEIs', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    [$otherUser, $otherProfile] = makeFieldRepresentative('sr');
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);

    $iphone = Product::factory()->create(['name' => 'Galaxy S24 Ultra']);
    $iphoneUnit = Unit::factory()->create(['product_id' => $iphone->id, 'quantity' => 1]);
    stockAtLocation($iphoneUnit, 1, $warehouse->id);
    $pu = ProductUnit::create([
        'product_id' => $iphone->id,
        'location_id' => $warehouse->id,
        'status' => ProductUnitStatus::InStock->value,
        'imei_1' => '359999999999991',
        'imei_2' => '359999999999992',
    ]);

    $otherProduct = Product::factory()->create(['name' => 'Other Pocket Phone']);
    $otherUnit = Unit::factory()->create(['product_id' => $otherProduct->id, 'quantity' => 5]);
    stockAtLocation($otherUnit, 5, $warehouse->id);

    actingAsSuperAdmin();
    $this->get(route('dsrs.index'))
        ->assertOk()
        ->assertSee('Search products, IMEIs... (Enter)', false);

    $this->post(route('stock-transfers.store'), [
        'transfer_date' => now()->format('Y-m-d\TH:i'),
        'status' => StockTransferStatus::InTransit->value,
        'from_location_id' => $warehouse->id,
        'to_recipient' => 'dsr:'.$profile->id,
        'shipping_charges' => 0,
        'items' => [
            [
                'unit_id' => $iphoneUnit->id,
                'quantity' => 1,
                'unit_price' => 1000,
                'product_unit_ids' => [$pu->id],
            ],
            [
                'unit_id' => $otherUnit->id,
                'quantity' => 5,
                'unit_price' => 200,
            ],
        ],
    ])->assertRedirect();

    $transfer = StockTransfer::query()->latest('id')->firstOrFail();

    // DSR transfer invoice hides global search and links Back to Incoming Stock instead of 403 index.
    $this->actingAs($user)
        ->get(route('stock-transfers.show', $transfer))
        ->assertOk()
        ->assertDontSee('Search products, IMEIs... (Enter)', false)
        ->assertSee('href="'.route('dsrs.stock-transfers', $profile).'"', false)
        ->assertDontSee('href="'.route('stock-transfers.index').'"', false);

    $this->actingAs($user)
        ->patch(route('stock-transfers.approve', $transfer))
        ->assertRedirect(route('dsrs.stock-transfers', $profile));

    $iphoneMovement = DsrStockMovement::query()
        ->where('dsr_profile_id', $profile->id)
        ->where('unit_id', $iphoneUnit->id)
        ->firstOrFail();

    $printUrl = route('dsrs.stock-movements.print', [
        'dsr' => $profile,
        'kind' => 'movement',
        'entry' => $iphoneMovement->id,
    ]);

    // Hand Stock table renders Action column + individual Print link.
    $this->actingAs($user)
        ->get(route('dsrs.stock', $profile))
        ->assertOk()
        ->assertDontSee('Search products, IMEIs... (Enter)', false)
        ->assertSee('Action')
        ->assertSee('Print')
        ->assertSee($printUrl);

    // Clicking Print on that row shows only that product and its IMEIs.
    $this->actingAs($user)
        ->get($printUrl)
        ->assertOk()
        ->assertSee('Galaxy S24 Ultra')
        ->assertSee('359999999999991')
        ->assertSee('359999999999992')
        ->assertDontSee('Other Pocket Phone');

    // Another DSR cannot print this movement.
    $this->actingAs($otherUser)
        ->get($printUrl)
        ->assertForbidden();
});

it('records a DSR collection without a location field in the form or payload', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    $customer = makeAssignedRetailer($profile);
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create();
    $invoice = SalesInvoice::factory()->create([
        'customer_id' => $customer->id,
        'dsr_profile_id' => $profile->id,
        'location_id' => $warehouse->id,
        'status' => 'posted',
        'grand_total' => 500,
        'paid_amount' => 0,
        'due_amount' => 500,
    ]);
    $invoice->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 1,
        'unit_price' => 500,
        'discount' => 0,
        'subtotal' => 500,
    ]);

    $this->actingAs($user)
        ->get(route('dsrs.collections', $profile))
        ->assertOk()
        ->assertDontSee('name="location_id"', false)
        ->assertDontSee('Collection Location')
        ->assertSee('filteredInvoices()', false)
        ->assertSee(':disabled="!selectedCustomerId"', false);

    $this->actingAs($user)->post(route('dsrs.collections.store', $profile), [
        'collection_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'amount' => 250,
        'method' => 'cash',
        'allocations' => [['sales_invoice_id' => $invoice->id, 'amount' => 250]],
    ])->assertRedirect();

    $collection = CustomerCollection::query()->latest('id')->firstOrFail();
    expect((int) $collection->location_id)->toBe($warehouse->id)
        ->and((float) $invoice->fresh()->due_amount)->toBe(250.0);

    $this->actingAs($user)
        ->get(route('dsrs.index'))
        ->assertOk()
        ->assertSee('Retailer Payments &amp; Due', false)
        ->assertSee($customer->name)
        ->assertSee('500.00')
        ->assertSee('250.00')
        ->assertSee('Recent stock movements');
});

it('records a DSR sale without exposing the fixed sale location field', function (): void {
    [$user, $profile] = makeFieldRepresentative();
    $customer = makeAssignedRetailer($profile);
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 10]);
    app(DsrOperationsService::class)->issue($profile, $unit, 5, $warehouse->id);

    $this->actingAs($user)
        ->get(route('dsrs.sales', $profile))
        ->assertOk()
        ->assertDontSee('name="location_id"', false)
        ->assertDontSee('Sale location');

    $this->actingAs($user)->post(route('dsrs.sales.store', $profile), [
        'invoice_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'paid_amount' => 100,
        'items' => [['unit_id' => $unit->id, 'quantity' => 2, 'unit_price' => 100, 'discount' => 0]],
    ])->assertRedirect();

    $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
    expect((int) $invoice->location_id)->toBe($warehouse->id)
        ->and((float) $invoice->grand_total)->toBe(200.0);
});

it('allows a DSR to post a field sale to any active directory retailer without explicit route assignment', function (): void {
    [$user, $profile] = makeFieldRepresentative('dsr');
    $directoryCustomer = Customer::factory()->create(['name' => 'Walk-in Active Shop', 'status' => 'active']);
    Retailer::factory()->create(['customer_id' => $directoryCustomer->id, 'status' => 'active']);
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 10]);
    app(DsrOperationsService::class)->issue($profile, $unit, 5, $warehouse->id);

    $this->actingAs($user)->post(route('dsrs.sales.store', $profile), [
        'invoice_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $directoryCustomer->id,
        'paid_amount' => 150,
        'items' => [['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 150, 'discount' => 0]],
    ])->assertRedirect();

    $invoice = SalesInvoice::query()->latest('id')->firstOrFail();
    expect($invoice->status->value)->toBe('posted')
        ->and((int) $invoice->customer_id)->toBe($directoryCustomer->id)
        ->and((float) $invoice->grand_total)->toBe(150.0);
});

it('notifies Super Admin when a DSR clears a due and tracks cleared invoices across DSR views', function (): void {
    [$dsrUser, $profile] = makeFieldRepresentative('dsr');
    [$otherUser] = makeFieldRepresentative('sr');
    $superAdmin = User::factory()->create(['status' => 'active']);
    $superAdmin->assignRole('Super Admin');

    $customer = makeAssignedRetailer($profile);
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 10]);

    $invoice = SalesInvoice::factory()->create([
        'customer_id' => $customer->id,
        'dsr_profile_id' => $profile->id,
        'location_id' => $warehouse->id,
        'status' => 'posted',
        'grand_total' => 400,
        'paid_amount' => 0,
        'due_amount' => 400,
    ]);
    $invoice->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 1,
        'unit_price' => 400,
        'discount' => 0,
        'subtotal' => 400,
    ]);

    $this->actingAs($dsrUser)->post(route('dsrs.collections.store', $profile), [
        'collection_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'amount' => 400,
        'method' => 'cash',
        'allocations' => [['sales_invoice_id' => $invoice->id, 'amount' => 400]],
    ])->assertRedirect();

    $collection = CustomerCollection::query()->latest('id')->firstOrFail();

    $this->actingAs($superAdmin)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertSee("Due collected by {$profile->dsr_no}: {$collection->collection_no}")
        ->assertSee($invoice->invoice_no)
        ->assertSee('Cleared');

    $this->actingAs($otherUser)
        ->get(route('notifications.index'))
        ->assertOk()
        ->assertDontSee($collection->collection_no);

    $this->actingAs($dsrUser)
        ->get(route('dsrs.collections', $profile))
        ->assertOk()
        ->assertSee('Recent Due Collections')
        ->assertSee($collection->collection_no)
        ->assertSee($invoice->invoice_no)
        ->assertSee('Cleared');

    $this->actingAs($dsrUser)
        ->get(route('dsrs.index'))
        ->assertOk()
        ->assertSee('Due Collections (1)')
        ->assertSee($collection->collection_no)
        ->assertSee($invoice->invoice_no);

    $this->actingAs($dsrUser)
        ->get(route('dsrs.ledger', ['dsr' => $profile, 'tab' => 'collections']))
        ->assertOk()
        ->assertSee('Cleared Invoices')
        ->assertSee($collection->collection_no)
        ->assertSee($invoice->invoice_no);
});

it('lets a DSR open clickable invoice details and print views across DSR pages without accessing other DSR invoices', function (): void {
    [$dsrUser, $profile] = makeFieldRepresentative('dsr');
    [$otherUser, $otherProfile] = makeFieldRepresentative('sr');

    $customer = makeAssignedRetailer($profile);
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 10]);

    $invoice = SalesInvoice::factory()->create([
        'customer_id' => $customer->id,
        'dsr_profile_id' => $profile->id,
        'location_id' => $warehouse->id,
        'status' => 'posted',
        'subtotal' => 600,
        'grand_total' => 600,
        'paid_amount' => 0,
        'due_amount' => 600,
    ]);
    $invoice->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 1,
        'unit_price' => 600,
        'discount' => 0,
        'subtotal' => 600,
    ]);

    $this->actingAs($dsrUser)->post(route('dsrs.collections.store', $profile), [
        'collection_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'amount' => 600,
        'method' => 'cash',
        'allocations' => [['sales_invoice_id' => $invoice->id, 'amount' => 600]],
    ])->assertRedirect();

    $collection = CustomerCollection::query()->latest('id')->firstOrFail();
    $showUrl = route('dsrs.invoices.show', [$profile, $invoice]);
    $printUrl = route('dsrs.invoices.print', [$profile, $invoice]);

    $this->actingAs($dsrUser)
        ->get(route('dsrs.collections', $profile))
        ->assertOk()
        ->assertSee($showUrl, false)
        ->assertSee($printUrl, false);

    $this->actingAs($dsrUser)
        ->get(route('dsrs.index'))
        ->assertOk()
        ->assertSee($showUrl, false)
        ->assertSee($printUrl, false);

    $this->actingAs($dsrUser)
        ->get(route('dsrs.ledger', $profile))
        ->assertOk()
        ->assertSee($showUrl, false)
        ->assertSee($printUrl, false);

    $this->actingAs($dsrUser)
        ->get($showUrl)
        ->assertOk()
        ->assertSee($invoice->invoice_no)
        ->assertSee($unit->displayName())
        ->assertSee(route('dsrs.ledger', $profile), false)
        ->assertSee($printUrl, false)
        ->assertSee('Payments &amp; Collections', false)
        ->assertSee($collection->collection_no);

    $this->actingAs($dsrUser)
        ->get($printUrl)
        ->assertOk()
        ->assertSee($invoice->invoice_no)
        ->assertSee($showUrl, false)
        ->assertSee('Print / Save as PDF');

    $this->actingAs($otherUser)
        ->get(route('dsrs.invoices.show', [$otherProfile, $invoice]))
        ->assertForbidden();

    $this->actingAs($otherUser)
        ->get(route('dsrs.invoices.print', [$otherProfile, $invoice]))
        ->assertForbidden();
});

it('auto-calculates readonly total collection across multiple retailer invoices and displays cleared invoice totals', function (): void {
    [$dsrUser, $profile] = makeFieldRepresentative('dsr');
    $customer = makeAssignedRetailer($profile);
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 10]);

    $invoiceA = SalesInvoice::factory()->create([
        'customer_id' => $customer->id,
        'dsr_profile_id' => $profile->id,
        'location_id' => $warehouse->id,
        'status' => 'posted',
        'subtotal' => 1000,
        'grand_total' => 1000,
        'paid_amount' => 200,
        'due_amount' => 800,
    ]);
    $invoiceB = SalesInvoice::factory()->create([
        'customer_id' => $customer->id,
        'dsr_profile_id' => $profile->id,
        'location_id' => $warehouse->id,
        'status' => 'posted',
        'subtotal' => 500,
        'grand_total' => 500,
        'paid_amount' => 0,
        'due_amount' => 500,
    ]);
    $invoiceA->items()->create(['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 1000, 'discount' => 0, 'subtotal' => 1000]);
    $invoiceB->items()->create(['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 500, 'discount' => 0, 'subtotal' => 500]);

    $this->actingAs($dsrUser)
        ->get(route('dsrs.collections', $profile))
        ->assertOk()
        ->assertSee('totalCollectionValue()', false)
        ->assertSee('readonly', false)
        ->assertSee('rowClearedTotal(allocation)', false)
        ->assertSee('\u0022grand_total\u0022:1000', false)
        ->assertSee('\u0022paid_amount\u0022:200', false);

    $this->actingAs($dsrUser)
        ->get(route('dsrs.ledger', $profile))
        ->assertOk()
        ->assertSee('totalCollectionValue()', false)
        ->assertSee('rowClearedTotal(allocation)', false);

    $this->actingAs($dsrUser)->post(route('dsrs.collections.store', $profile), [
        'collection_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'amount' => 550,
        'method' => 'cash',
        'allocations' => [
            ['sales_invoice_id' => $invoiceA->id, 'amount' => 300],
            ['sales_invoice_id' => $invoiceB->id, 'amount' => 250],
        ],
    ])->assertRedirect();

    expect((float) $invoiceA->fresh()->paid_amount)->toBe(500.0)
        ->and((float) $invoiceA->fresh()->due_amount)->toBe(500.0)
        ->and((float) $invoiceB->fresh()->paid_amount)->toBe(250.0)
        ->and((float) $invoiceB->fresh()->due_amount)->toBe(250.0);
});

it('preserves active workspace tab and bottom ledger tab in URL routes on refresh and submit', function (): void {
    [$dsrUser, $profile] = makeFieldRepresentative('dsr');
    $customer = makeAssignedRetailer($profile);
    $warehouse = Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $unit = Unit::factory()->create(['quantity' => 10]);

    $invoice = SalesInvoice::factory()->create([
        'customer_id' => $customer->id,
        'dsr_profile_id' => $profile->id,
        'location_id' => $warehouse->id,
        'status' => 'posted',
        'subtotal' => 300,
        'grand_total' => 300,
        'paid_amount' => 0,
        'due_amount' => 300,
    ]);
    $invoice->items()->create(['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => 300, 'discount' => 0, 'subtotal' => 300]);

    $collectionRoute = route('dsrs.ledger', ['dsr' => $profile, 'section' => 'collection']);
    expect($collectionRoute)->toEndWith("/dsrs/{$profile->id}/ledger/collection");

    $this->actingAs($dsrUser)
        ->get($collectionRoute)
        ->assertOk()
        ->assertSee("activeTab: 'collection'", false)
        ->assertSee('setActiveTab(', false)
        ->assertSee('setLedgerTab(', false)
        ->assertSee('sectionRoutes: JSON.parse', false);

    $this->actingAs($dsrUser)
        ->get(route('dsrs.ledger', ['dsr' => $profile, 'section' => 'hand-stock', 'tab' => 'movements']))
        ->assertOk()
        ->assertSee("activeTab: 'hand_stock'", false)
        ->assertSee("ledgerTab: 'movements'", false);

    $this->actingAs($dsrUser)
        ->from($collectionRoute)
        ->post(route('dsrs.collections.store', $profile), [
            'collection_date' => now()->format('Y-m-d H:i'),
            'submission_key' => (string) Str::uuid(),
            'customer_id' => $customer->id,
            'amount' => 150,
            'method' => 'cash',
            'allocations' => [['sales_invoice_id' => $invoice->id, 'amount' => 150]],
        ])
        ->assertRedirect($collectionRoute);
});
