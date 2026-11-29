<?php

declare(strict_types=1);

use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Database\Seeders\SupplierAccountSeeder;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * A verified, active login holding the Supplier role.
 */
function supplierLogin(array $attributes = []): User
{
    $user = User::factory()->create(array_merge([
        'email' => 'supplier@cberp.local',
        'password' => 'password@123',
        'status' => 'active',
    ], $attributes));

    $user->assignRole('Supplier');

    return $user;
}

it('no longer offers a supplier profile action in the supplier list', function () {
    actingAsSuperAdmin();

    Supplier::factory()->create(['name' => 'Bismillah Telecom']);

    $this->get(route('suppliers.index'))
        ->assertOk()
        ->assertDontSee('<span>Supplier Profile</span>', false)
        ->assertSee('Edit &amp; Payment Ledger', false);
});

it('offers the Supplier role, a supplier dropdown and a link to register a new supplier', function () {
    actingAsSuperAdmin();

    $supplier = Supplier::factory()->create([
        'name' => 'Bismillah Telecom',
        'email' => 'bismillah@example.test',
    ]);

    $this->get(route('users.create'))
        ->assertOk()
        ->assertSee('value="Supplier"', false)
        ->assertSee('name="supplier_id"', false)
        ->assertSee('Company not in the list? Register a New Supplier', false)
        ->assertSee(route('suppliers.create'), false)
        ->assertDontSee('name="supplier_name"', false)
        ->assertSee($supplier->supplier_id, false)
        ->assertSee('Bismillah Telecom', false)
        ->assertSee('suppliers:', false)
        ->assertSee('bismillah@example.test', false);
});

it('keeps the whole Alpine form definition inside its x-data attribute', function () {
    actingAsSuperAdmin();

    $response = $this->get(route('users.create'))->assertOk();

    preg_match('/x-data="([^"]*selectedRoles[^"]*)"/s', $response->getContent(), $matches);

    expect($matches[1] ?? '')
        ->toContain('refreshSuppliers')
        ->toContain('choicesUrl')
        ->toContain('isRoleSelected(roleName)');
});

it('links a Supplier-role user to the supplier company picked in the dropdown', function () {
    actingAsSuperAdmin();

    $supplier = Supplier::factory()->create([
        'name' => 'Matin Traders Ltd',
        'mobile' => '01711000000',
        'email' => 'matin@example.test',
        'tax_number' => 'TAX-7788',
        'city' => "Cox's Bazar",
    ]);

    $this->post(route('users.store'), [
        'name' => 'Matin Traders Ltd',
        'email' => 'matin@example.test',
        'phone' => '01711000000',
        'status' => 'active',
        'password' => 'password@123',
        'password_confirmation' => 'password@123',
        'roles' => ['Supplier'],
        'supplier_id' => $supplier->id,
    ])->assertRedirect(route('users.index'))
        ->assertSessionHasNoErrors();

    $user = User::query()->where('email', 'matin@example.test')->firstOrFail();

    expect($user->hasRole('Supplier'))->toBeTrue()
        ->and($user->supplier?->id)->toBe($supplier->id)
        ->and(Supplier::query()->where('name', 'Matin Traders Ltd')->count())->toBe(1)
        ->and($supplier->fresh()->mobile)->toBe('01711000000')
        ->and($supplier->fresh()->tax_number)->toBe('TAX-7788')
        ->and($supplier->fresh()->city)->toBe("Cox's Bazar");
});

it('requires a supplier company when the Supplier role is selected', function () {
    actingAsSuperAdmin();

    $this->post(route('users.store'), [
        'name' => 'Matin Traders',
        'email' => 'matin@example.test',
        'status' => 'active',
        'password' => 'password@123',
        'password_confirmation' => 'password@123',
        'roles' => ['Supplier'],
        'supplier_id' => '',
    ])->assertSessionHasErrors('supplier_id');

    $this->assertDatabaseMissing('users', ['email' => 'matin@example.test']);
});

it('requires a supplier company when updating a user with the Supplier role', function () {
    actingAsSuperAdmin();

    $user = User::factory()->create(['status' => 'active']);

    $this->patch(route('users.update', $user), [
        'name' => $user->name,
        'email' => $user->email,
        'status' => 'active',
        'roles' => ['Supplier'],
        'supplier_id' => '',
    ])->assertSessionHasErrors('supplier_id');

    expect($user->fresh()->hasRole('Supplier'))->toBeFalse();
});

it('refuses to link a supplier company that already has a login', function () {
    actingAsSuperAdmin();

    $existingUser = User::factory()->create();
    $supplier = Supplier::factory()->create(['user_id' => $existingUser->id]);

    $this->post(route('users.store'), [
        'name' => 'Another Login',
        'email' => 'another@example.test',
        'status' => 'active',
        'password' => 'password@123',
        'password_confirmation' => 'password@123',
        'roles' => ['Supplier'],
        'supplier_id' => $supplier->id,
    ])->assertSessionHasErrors('supplier_id');

    expect($supplier->fresh()->user_id)->toBe($existingUser->id)
        ->and(User::query()->where('email', 'another@example.test')->exists())->toBeFalse();
});

it('releases the previous supplier profile when a login is pointed at another company', function () {
    actingAsSuperAdmin();

    $user = User::factory()->create(['status' => 'active']);
    $user->assignRole('Supplier');

    $oldSupplier = Supplier::factory()->create(['user_id' => $user->id]);
    $newSupplier = Supplier::factory()->create();

    $this->patch(route('users.update', $user), [
        'name' => $user->name,
        'email' => $user->email,
        'status' => 'active',
        'roles' => ['Supplier'],
        'supplier_id' => $newSupplier->id,
    ])->assertRedirect(route('users.index'))
        ->assertSessionHasNoErrors();

    expect($oldSupplier->fresh()->user_id)->toBeNull()
        ->and($newSupplier->fresh()->user_id)->toBe($user->id)
        ->and($user->fresh()->supplier?->id)->toBe($newSupplier->id);
});

it('returns supplier details from the choices endpoint', function () {
    actingAsSuperAdmin();

    $supplier = Supplier::factory()->create([
        'name' => 'Brand New Traders',
        'email' => 'brandnew@example.test',
        'mobile' => '01711000009',
    ]);

    $this->getJson(route('users.supplier-choices'))
        ->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonFragment([
            'id' => $supplier->id,
            'name' => 'Brand New Traders',
            'email' => 'brandnew@example.test',
            'mobile' => '01711000009',
        ]);
});

it('picks up a supplier registered through the Suppliers form in the dropdown choices', function () {
    actingAsSuperAdmin();

    $this->post(route('suppliers.store'), [
        'name' => 'Fresh Vendors Ltd',
        'mobile' => '01799999999',
        'email' => 'fresh@example.test',
        'status' => 'active',
    ])->assertRedirect();

    $this->getJson(route('users.supplier-choices'))
        ->assertOk()
        ->assertJsonFragment([
            'name' => 'Fresh Vendors Ltd',
            'email' => 'fresh@example.test',
            'mobile' => '01799999999',
            'disabled' => false,
        ]);
});

it('keeps the currently linked supplier selectable in the choices payload', function () {
    actingAsSuperAdmin();

    $user = User::factory()->create();
    $own = Supplier::factory()->create(['user_id' => $user->id]);
    $taken = Supplier::factory()->create(['user_id' => User::factory()->create()->id]);

    $payload = $this->getJson(route('users.supplier-choices', ['user_id' => $user->id]))
        ->assertOk()
        ->json('suppliers');

    $byId = collect($payload)->keyBy('id');

    expect($byId[$own->id]['disabled'])->toBeFalse()
        ->and($byId[$taken->id]['disabled'])->toBeTrue()
        ->and($byId[$taken->id]['label'])->toContain('login already assigned');
});

it('forbids users without the users.view permission from reading supplier choices', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($user)->getJson(route('users.supplier-choices'))->assertForbidden();
});

it('logs a supplier in with email and password and opens their own profile', function () {
    $supplierUser = supplierLogin();
    Supplier::factory()->create(['name' => 'Realme Hub Bangladesh', 'user_id' => $supplierUser->id]);

    $this->post(route('login'), [
        'email' => 'supplier@cberp.local',
        'password' => 'password@123',
    ])->assertRedirect(route('suppliers.my-profile'));

    $this->get(route('suppliers.my-profile'))
        ->assertRedirect(route('suppliers.my-profile.section', 'details'));

    $this->get(route('suppliers.my-profile.section', 'details'))
        ->assertOk()
        ->assertSee('Realme Hub Bangladesh');

    $this->get(route('suppliers.my-profile.section', 'activity'))
        ->assertOk()
        ->assertSee('Notifications &amp; Activity', false);
});

it('keeps a supplier login to its own profile and read-only actions', function () {
    $supplierUser = supplierLogin();
    $ownSupplier = Supplier::factory()->create(['user_id' => $supplierUser->id]);
    $otherSupplier = Supplier::factory()->create();

    $this->actingAs($supplierUser)
        ->get(route('suppliers.profile', $otherSupplier))
        ->assertForbidden();

    $this->actingAs($supplierUser)
        ->get(route('suppliers.my-profile.section', 'details'))
        ->assertOk()
        ->assertSee($ownSupplier->name);

    $this->actingAs($supplierUser)
        ->get(route('suppliers.index'))
        ->assertForbidden();
});

it('refuses a supplier login that has no linked supplier profile', function () {
    $this->actingAs(supplierLogin())
        ->get(route('suppliers.my-profile'))
        ->assertForbidden();
});

it('seeds the Realme Hub Bangladesh supplier login linked to its existing profile', function () {
    $existing = Supplier::factory()->create(['name' => 'Realme Hub Bangladesh']);

    $this->seed(SupplierAccountSeeder::class);

    $user = User::query()->where('email', 'supplier@cberp.local')->firstOrFail();

    expect(Hash::check('password@123', $user->password))->toBeTrue()
        ->and($user->hasRole('Supplier'))->toBeTrue()
        ->and(Supplier::query()->where('name', 'Realme Hub Bangladesh')->count())->toBe(1)
        ->and($existing->fresh()->user_id)->toBe($user->id);
});
