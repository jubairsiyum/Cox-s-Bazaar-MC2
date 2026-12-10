<?php

declare(strict_types=1);

use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerCollection;
use App\Models\DsrCashDeposit;
use App\Models\DsrDueMovement;
use App\Models\DsrProfile;
use App\Models\DsrRetailer;
use App\Models\DsrStockMovement;
use App\Models\Retailer;
use App\Models\SalesInvoice;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * @return array{0: User, 1: DsrProfile}
 */
function makeFinanceLedgerRepresentative(string $type = 'dsr'): array
{
    $user = User::factory()->create(['status' => 'active']);
    $user->assignRole($type === 'dsr' ? 'DSR' : 'SR');

    $profile = DsrProfile::factory()->create([
        'user_id' => $user->id,
        'representative_type' => $type,
        'status' => 'active',
        'territory' => 'Cox\'s Bazar Sadar',
    ]);

    return [$user, $profile];
}

function makeFinanceLedgerRetailer(DsrProfile $profile): Customer
{
    $customer = Customer::factory()->create();
    $retailer = Retailer::factory()->create(['customer_id' => $customer->id]);
    DsrRetailer::factory()->create([
        'dsr_profile_id' => $profile->id,
        'retailer_id' => $retailer->id,
    ]);

    return $customer;
}

it('shows the superadmin finance overview for representatives', function (): void {
    [$user, $profile] = makeFinanceLedgerRepresentative();
    $profile->user()->associate($user)->save();

    actingAsSuperAdmin();

    $this->get(route('dsrs.finance.index'))
        ->assertOk()
        ->assertSee('DSR Finance Ledger')
        ->assertSee($user->name)
        ->assertSee($profile->dsr_no)
        ->assertSee('Total Collected')
        ->assertSee('Cash in Hand')
        ->assertSee('DSR Due')
        ->assertSee('Retailer Due');
});

it('shows a full money and activity ledger for one representative', function (): void {
    [$representative, $profile] = makeFinanceLedgerRepresentative();
    $customer = makeFinanceLedgerRetailer($profile);
    $unit = Unit::factory()->create(['quantity' => 10]);
    $account = Account::factory()->cash()->create();

    CustomerCollection::factory()->create([
        'collection_no' => 'COL-FIN-0001',
        'customer_id' => $customer->id,
        'dsr_profile_id' => $profile->id,
        'collection_date' => now(),
        'amount' => 125,
        'method' => 'cash',
        'created_by' => $representative->id,
    ]);

    DsrCashDeposit::query()->create([
        'dsr_profile_id' => $profile->id,
        'account_id' => $account->id,
        'amount' => 50,
        'deposit_date' => now(),
        'reference_no' => 'DPT-FIN-0001',
        'status' => 'approved',
        'created_by' => $representative->id,
        'approved_by' => $representative->id,
        'approved_at' => now(),
    ]);

    $invoice = SalesInvoice::factory()->posted()->create([
        'invoice_no' => 'INV-FIN-0001',
        'customer_id' => $customer->id,
        'dsr_profile_id' => $profile->id,
        'sale_channel' => 'dsr',
        'grand_total' => 500,
        'paid_amount' => 300,
    ]);
    $invoice->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 2,
        'unit_price' => 250,
        'discount' => 0,
        'subtotal' => 500,
    ]);

    DsrStockMovement::query()->create([
        'dsr_profile_id' => $profile->id,
        'unit_id' => $unit->id,
        'type' => 'issue',
        'quantity' => 4,
        'unit_value' => 100,
        'issue_reference' => 'DSI-FIN-0001',
        'movement_date' => now(),
        'created_by' => $representative->id,
    ]);

    actingAsSuperAdmin();

    $this->get(route('dsrs.finance.show', $profile))
        ->assertOk()
        ->assertSee($representative->name)
        ->assertSee($profile->dsr_no)
        ->assertSee('Money &amp; Activity Ledger', false)
        ->assertSee('Collected')
        ->assertSee('Cash Deposited')
        ->assertSee('Cash in Hand')
        ->assertSee('DSR Due')
        ->assertSee('Retailer Due')
        ->assertSee('COL-FIN-0001')
        ->assertSee('125.00')
        ->assertSee('DPT-FIN-0001')
        ->assertSee('50.00')
        ->assertSee('INV-FIN-0001')
        ->assertSee('DSI-FIN-0001');
});

it('lets a representative view only their own finance ledger', function (): void {
    [$representative, $profile] = makeFinanceLedgerRepresentative();
    [, $otherProfile] = makeFinanceLedgerRepresentative('sr');

    $this->actingAs($representative)
        ->get(route('dsrs.finance.show', $profile))
        ->assertOk()
        ->assertSee($profile->dsr_no);

    $this->actingAs($representative)
        ->get(route('dsrs.finance.show', $otherProfile))
        ->assertForbidden();
});

it('narrows the ledger and summary with date filters', function (): void {
    [$representative, $profile] = makeFinanceLedgerRepresentative();

    CustomerCollection::factory()->create([
        'collection_no' => 'COL-OLD-FIN',
        'dsr_profile_id' => $profile->id,
        'collection_date' => now()->subDays(20),
        'amount' => 111.11,
        'method' => 'cash',
        'created_by' => $representative->id,
    ]);

    CustomerCollection::factory()->create([
        'collection_no' => 'COL-NEW-FIN',
        'dsr_profile_id' => $profile->id,
        'collection_date' => now(),
        'amount' => 222.22,
        'method' => 'cash',
        'created_by' => $representative->id,
    ]);

    actingAsSuperAdmin();

    $this->get(route('dsrs.finance.show', [
        'dsr' => $profile,
        'from' => now()->subDays(2)->toDateString(),
        'to' => now()->toDateString(),
    ]))
        ->assertOk()
        ->assertSee('COL-NEW-FIN')
        ->assertSee('222.22')
        ->assertDontSee('COL-OLD-FIN')
        ->assertDontSee('111.11');
});

it('shows representative due carried forward in the ledger', function (): void {
    [$representative, $profile] = makeFinanceLedgerRepresentative();

    DsrDueMovement::query()->create([
        'dsr_profile_id' => $profile->id,
        'type' => 'carry_forward',
        'amount' => 100,
        'movement_date' => now(),
        'note' => 'Undeposited cash carried forward after a partial deposit.',
        'created_by' => $representative->id,
    ]);

    actingAsSuperAdmin();

    $this->get(route('dsrs.finance.show', $profile))
        ->assertOk()
        ->assertSee('DSR Due')
        ->assertSee('100.00');
});

it('lists multiple representatives with sold and held product units on the overview', function (): void {
    [$firstUser, $firstProfile] = makeFinanceLedgerRepresentative();
    [$secondUser, $secondProfile] = makeFinanceLedgerRepresentative('sr');
    $firstUnit = Unit::factory()->create();
    $secondUnit = Unit::factory()->create();

    DsrStockMovement::query()->create([
        'dsr_profile_id' => $firstProfile->id,
        'unit_id' => $firstUnit->id,
        'type' => 'issue',
        'quantity' => 5,
        'unit_value' => 100,
        'issue_reference' => 'DSI-OVERVIEW-1',
        'movement_date' => now(),
    ]);
    DsrStockMovement::query()->create([
        'dsr_profile_id' => $firstProfile->id,
        'unit_id' => $firstUnit->id,
        'type' => 'sale',
        'quantity' => -2,
        'unit_value' => 100,
        'movement_date' => now(),
    ]);
    DsrStockMovement::query()->create([
        'dsr_profile_id' => $secondProfile->id,
        'unit_id' => $secondUnit->id,
        'type' => 'issue',
        'quantity' => 3,
        'unit_value' => 100,
        'issue_reference' => 'DSI-OVERVIEW-2',
        'movement_date' => now(),
    ]);

    actingAsSuperAdmin();

    $this->get(route('dsrs.finance.index'))
        ->assertOk()
        ->assertSee($firstUser->name)
        ->assertSee($secondUser->name)
        ->assertSee('Products Sold')
        ->assertSee('Products Held')
        ->assertSee('2')
        ->assertSee('3');
});
