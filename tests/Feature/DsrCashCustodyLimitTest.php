<?php

declare(strict_types=1);

use App\Enums\LocationType;
use App\Models\Account;
use App\Models\Customer;
use App\Models\DsrCashDeposit;
use App\Models\DsrCashMovement;
use App\Models\DsrDueMovement;
use App\Models\DsrProfile;
use App\Models\DsrRetailer;
use App\Models\Location;
use App\Models\Retailer;
use App\Models\Unit;
use App\Models\User;
use App\Services\DsrOperationsService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * @return array{0: User, 1: DsrProfile}
 */
function makeCashCustodyRepresentative(): array
{
    $user = User::factory()->create(['status' => 'active']);
    $user->assignRole('DSR');

    $profile = DsrProfile::factory()->create([
        'user_id' => $user->id,
        'representative_type' => 'dsr',
        'status' => 'active',
    ]);

    return [$user, $profile];
}

function makeCashCustodyRetailer(DsrProfile $profile): Customer
{
    $customer = Customer::factory()->create();
    $retailer = Retailer::factory()->create(['customer_id' => $customer->id]);
    DsrRetailer::factory()->create(['dsr_profile_id' => $profile->id, 'retailer_id' => $retailer->id]);

    return $customer;
}

/**
 * Sell one fully paid unit for cash so the representative physically holds $amount.
 */
function seedRepresentativeCash(User $representative, DsrProfile $profile, string $amount): Location
{
    $warehouse = Location::query()->where('name', 'Main Warehouse')->first()
        ?? Location::factory()->create(['name' => 'Main Warehouse', 'type' => LocationType::Warehouse->value]);
    $customer = makeCashCustodyRetailer($profile);
    $unit = Unit::factory()->create(['quantity' => 1]);

    actingAsSuperAdmin();
    test()->post(route('dsrs.issues.store', $profile), [
        'submission_key' => (string) Str::uuid(),
        'unit_id' => $unit->id,
        'quantity' => 1,
        'location_id' => $warehouse->id,
    ])->assertRedirect();

    test()->actingAs($representative)->post(route('dsrs.sales.store', $profile), [
        'invoice_date' => now()->format('Y-m-d H:i'),
        'submission_key' => (string) Str::uuid(),
        'customer_id' => $customer->id,
        'location_id' => $warehouse->id,
        'paid_amount' => $amount,
        'initial_payment_method' => 'cash',
        'items' => [['unit_id' => $unit->id, 'quantity' => 1, 'unit_price' => $amount, 'discount' => 0]],
    ])->assertRedirect();

    return $warehouse;
}

function submitCustodyDeposit(DsrProfile $profile, int $accountId, string $amount, string $reference): TestResponse
{
    return test()->post(route('dsrs.deposits.store', $profile), [
        'account_id' => $accountId,
        'amount' => $amount,
        'deposit_date' => now()->format('Y-m-d H:i'),
        'reference_no' => $reference,
    ]);
}

function custodyBalance(DsrProfile $profile): string
{
    return (string) Account::query()
        ->where('name', "Representative Cash Custody — {$profile->dsr_no}")
        ->value('current_balance');
}

it('rejects a deposit larger than the available cash accountability', function (): void {
    [$representative, $profile] = makeCashCustodyRepresentative();
    seedRepresentativeCash($representative, $profile, '1000');
    $officeAccount = Account::factory()->cash()->create(['current_balance' => 0]);

    $operations = app(DsrOperationsService::class);
    expect((float) $operations->cashHeld($profile))->toBe(1000.0)
        ->and((float) $operations->dueBalance($profile))->toBe(0.0)
        ->and((float) $operations->availableCash($profile))->toBe(1000.0);

    $this->actingAs($representative);
    submitCustodyDeposit($profile, $officeAccount->id, '1200', 'DEP-OVER-01')
        ->assertSessionHasErrors('amount');

    expect(DsrCashDeposit::query()->where('dsr_profile_id', $profile->id)->count())->toBe(0)
        ->and(DsrDueMovement::query()->where('dsr_profile_id', $profile->id)->count())->toBe(0)
        ->and((float) $operations->cashHeld($profile))->toBe(1000.0);
});

it('carries leftover cash forward to due when a partial deposit is submitted', function (): void {
    [$representative, $profile] = makeCashCustodyRepresentative();
    seedRepresentativeCash($representative, $profile, '1000');
    $officeAccount = Account::factory()->cash()->create(['current_balance' => 0]);

    $this->actingAs($representative);
    submitCustodyDeposit($profile, $officeAccount->id, '600', 'DEP-PARTIAL-01')
        ->assertSessionHasNoErrors();

    $deposit = DsrCashDeposit::query()->where('dsr_profile_id', $profile->id)->sole();
    $operations = app(DsrOperationsService::class);

    expect($deposit->status)->toBe('pending')
        ->and((float) $deposit->cash_portion)->toBe(600.0)
        ->and((float) $deposit->due_portion)->toBe(0.0)
        ->and((float) $operations->cashHeld($profile))->toBe(600.0)
        ->and((float) $operations->dueBalance($profile))->toBe(400.0)
        // 600 pending cash is reserved; the 400 due is still depositable.
        ->and((float) $operations->availableCash($profile))->toBe(400.0);

    $carryForward = DsrDueMovement::query()
        ->where('dsr_profile_id', $profile->id)
        ->where('type', 'carry_forward')
        ->sole();
    $cashCarryForward = DsrCashMovement::query()
        ->where('dsr_profile_id', $profile->id)
        ->where('type', 'due_carry_forward')
        ->sole();

    expect((float) $carryForward->amount)->toBe(400.0)
        ->and($carryForward->dsr_cash_deposit_id)->toBe($deposit->id)
        ->and((float) $cashCarryForward->amount)->toBe(-400.0)
        ->and($cashCarryForward->dsr_cash_deposit_id)->toBe($deposit->id);

    // Custody account is only touched on approval, not on submission.
    expect((float) custodyBalance($profile))->toBe(1000.0);

    $this->actingAs($representative)->get(route('dsrs.deposits', $profile))
        ->assertOk()
        ->assertSee('Outstanding due')
        ->assertSee('Available to deposit');

    $this->actingAs($representative)->get(route('dsrs.ledger', $profile))
        ->assertOk()
        ->assertSee('Recent due movements')
        ->assertSee('Cash carried forward to due');
});

it('approves a partial deposit, moving only the deposited cash out of custody', function (): void {
    [$representative, $profile] = makeCashCustodyRepresentative();
    seedRepresentativeCash($representative, $profile, '1000');
    $officeAccount = Account::factory()->cash()->create(['current_balance' => 0]);

    $this->actingAs($representative);
    submitCustodyDeposit($profile, $officeAccount->id, '600', 'DEP-PARTIAL-02');
    $deposit = DsrCashDeposit::query()->where('dsr_profile_id', $profile->id)->sole();

    actingAsSuperAdmin();
    $this->post(route('dsrs.deposits.approve', $deposit))->assertRedirect()->assertSessionHasNoErrors();

    $deposit->refresh();
    $operations = app(DsrOperationsService::class);

    expect($deposit->status)->toBe('approved')
        ->and($deposit->account_transfer_id)->not->toBeNull()
        ->and((float) $operations->cashHeld($profile))->toBe(0.0)
        ->and((float) $operations->dueBalance($profile))->toBe(400.0)
        ->and((float) $officeAccount->fresh()->current_balance)->toBe(600.0)
        ->and((float) custodyBalance($profile))->toBe(400.0);

    $cashMovements = DsrCashMovement::query()
        ->where('dsr_profile_id', $profile->id)
        ->where('type', 'deposit')
        ->get();

    expect($cashMovements)->toHaveCount(1)
        ->and((float) $cashMovements->first()->amount)->toBe(-600.0)
        ->and(DsrDueMovement::query()->where('dsr_profile_id', $profile->id)->where('type', 'deposit_settlement')->count())->toBe(0);
});

it('settles outstanding due with a later deposit that has no cash portion', function (): void {
    [$representative, $profile] = makeCashCustodyRepresentative();
    seedRepresentativeCash($representative, $profile, '1000');
    $officeAccount = Account::factory()->cash()->create(['current_balance' => 0]);

    $this->actingAs($representative);
    submitCustodyDeposit($profile, $officeAccount->id, '600', 'DEP-SETTLE-01');
    $firstDeposit = DsrCashDeposit::query()->where('dsr_profile_id', $profile->id)->sole();

    actingAsSuperAdmin();
    $this->post(route('dsrs.deposits.approve', $firstDeposit))->assertRedirect();

    $operations = app(DsrOperationsService::class);
    expect((float) $operations->dueBalance($profile))->toBe(400.0)
        ->and((float) $operations->availableCash($profile))->toBe(400.0);

    $this->actingAs($representative);
    submitCustodyDeposit($profile, $officeAccount->id, '400', 'DEP-SETTLE-02')
        ->assertSessionHasNoErrors();

    $secondDeposit = DsrCashDeposit::query()
        ->where('dsr_profile_id', $profile->id)
        ->where('reference_no', 'DEP-SETTLE-02')
        ->sole();

    expect((float) $secondDeposit->cash_portion)->toBe(0.0)
        ->and((float) $secondDeposit->due_portion)->toBe(400.0)
        ->and(DsrDueMovement::query()->where('dsr_profile_id', $profile->id)->where('type', 'carry_forward')->count())->toBe(1);

    actingAsSuperAdmin();
    $this->post(route('dsrs.deposits.approve', $secondDeposit))->assertRedirect()->assertSessionHasNoErrors();

    $secondDeposit->refresh();

    expect($secondDeposit->status)->toBe('approved')
        ->and((float) $operations->cashHeld($profile))->toBe(0.0)
        ->and((float) $operations->dueBalance($profile))->toBe(0.0)
        ->and((float) $officeAccount->fresh()->current_balance)->toBe(1000.0)
        ->and((float) custodyBalance($profile))->toBe(0.0)
        // Only the first deposit produced a cash movement; the due-only
        // settlement must never create a zero-amount cash movement.
        ->and(DsrCashMovement::query()->where('dsr_profile_id', $profile->id)->where('type', 'deposit')->count())->toBe(1);

    $dueSettlement = DsrDueMovement::query()
        ->where('dsr_profile_id', $profile->id)
        ->where('type', 'deposit_settlement')
        ->sole();

    expect((float) $dueSettlement->amount)->toBe(-400.0)
        ->and($dueSettlement->dsr_cash_deposit_id)->toBe($secondDeposit->id);
});

it('keeps a full deposit working without creating any due balance', function (): void {
    [$representative, $profile] = makeCashCustodyRepresentative();
    seedRepresentativeCash($representative, $profile, '1000');
    $officeAccount = Account::factory()->cash()->create(['current_balance' => 0]);

    $this->actingAs($representative);
    submitCustodyDeposit($profile, $officeAccount->id, '1000', 'DEP-FULL-01')
        ->assertSessionHasNoErrors();

    $deposit = DsrCashDeposit::query()->where('dsr_profile_id', $profile->id)->sole();
    expect((float) $deposit->cash_portion)->toBe(1000.0)
        ->and((float) $deposit->due_portion)->toBe(0.0)
        ->and(DsrDueMovement::query()->where('dsr_profile_id', $profile->id)->count())->toBe(0);

    actingAsSuperAdmin();
    $this->post(route('dsrs.deposits.approve', $deposit))->assertRedirect()->assertSessionHasNoErrors();

    $operations = app(DsrOperationsService::class);

    expect((float) $operations->cashHeld($profile))->toBe(0.0)
        ->and((float) $operations->dueBalance($profile))->toBe(0.0)
        ->and((float) $operations->availableCash($profile))->toBe(0.0)
        ->and((float) $officeAccount->fresh()->current_balance)->toBe(1000.0)
        ->and((float) custodyBalance($profile))->toBe(0.0)
        ->and(DsrCashMovement::query()->where('dsr_profile_id', $profile->id)->where('type', 'deposit')->count())->toBe(1)
        ->and(DsrDueMovement::query()->where('dsr_profile_id', $profile->id)->count())->toBe(0);
});
