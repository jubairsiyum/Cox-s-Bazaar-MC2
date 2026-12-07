<?php

use App\Models\Brand;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

it('forbids guests from viewing the brands list', function () {
    $this->get(route('brands.index'))->assertRedirect(route('login'));
});

it('forbids users without permission from viewing brands', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($user)->get(route('brands.index'))->assertForbidden();
});

it('hides the brands action column for users without manage permission', function () {
    $salesStaff = User::factory()->create(['email_verified_at' => now()]);
    $salesStaff->assignRole('Sales Staff');

    Brand::factory()->create(['name' => 'Samsung']);

    $this->actingAs($salesStaff)->get(route('brands.index'))
        ->assertOk()
        ->assertSee('Samsung')
        ->assertDontSee('>Action</th>', false);
});

it('shows the brands action column for users with manage permission', function () {
    actingAsSuperAdmin();

    Brand::factory()->create(['name' => 'Samsung']);

    $this->get(route('brands.index'))
        ->assertSee('>Action</th>', false);
});

it('lists brands for a Super Admin', function () {
    actingAsSuperAdmin();

    Brand::factory()->create([
        'name' => 'Samsung',
        'note' => 'Samsung Galaxy smartphones and tablets',
    ]);

    $this->get(route('brands.index'))
        ->assertOk()
        ->assertSee('Brands')
        ->assertSee('Manage your brands')
        ->assertSee('All your brands')
        ->assertSee('Samsung')
        ->assertSee('Samsung Galaxy smartphones and tablets');
});

it('shows the add brand modal on the brands list page', function () {
    actingAsSuperAdmin();

    $this->get(route('brands.index'))
        ->assertOk()
        ->assertSee('Add brand')
        ->assertSee('Brand name')
        ->assertSee('Short description')
        ->assertSee('Logo')
        ->assertSee('Save');
});

it('creates a brand from the add brand form', function () {
    actingAsSuperAdmin();

    $response = $this->post(route('brands.store'), [
        'name' => 'OnePlus',
        'note' => 'OnePlus flagship smartphones',
    ]);

    $response->assertRedirect(route('brands.index'));

    $brand = Brand::where('name', 'OnePlus')->first();

    expect($brand)->not->toBeNull()
        ->and($brand->note)->toBe('OnePlus flagship smartphones');

    $this->assertDatabaseHas('audit_logs', [
        'event' => 'created',
        'auditable_type' => Brand::class,
        'auditable_id' => $brand->id,
    ]);
});

it('stores the uploaded logo path when creating a brand', function () {
    actingAsSuperAdmin();
    Storage::fake('public');

    $response = $this->post(route('brands.store'), [
        'name' => 'OnePlus',
        'note' => 'OnePlus flagship smartphones',
        'logo' => UploadedFile::fake()->image('oneplus.png'),
    ]);

    $response->assertRedirect(route('brands.index'));

    $brand = Brand::where('name', 'OnePlus')->first();

    expect($brand)->not->toBeNull()
        ->and($brand->logo)->toStartWith('brand-logos/');

    Storage::disk('public')->assertExists($brand->logo);
});

it('rejects uploading an svg logo when creating a brand to prevent stored xss', function () {
    actingAsSuperAdmin();
    Storage::fake('public');

    $svgContent = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"><circle cx="50" cy="50" r="40"/></svg>';

    $this->post(route('brands.store'), [
        'name' => 'SvgBrand',
        'logo' => UploadedFile::fake()->createWithContent('logo.svg', $svgContent)->mimeType('image/svg+xml'),
    ])->assertSessionHasErrors('logo');

    expect(Brand::where('name', 'SvgBrand')->first())->toBeNull();
});

it('fails validation when the logo is not an image', function () {
    actingAsSuperAdmin();
    Storage::fake('public');

    $this->post(route('brands.store'), [
        'name' => 'OnePlus',
        'logo' => UploadedFile::fake()->createWithContent('logo.txt', 'not an image'),
    ])->assertSessionHasErrors('logo');

    expect(Brand::where('name', 'OnePlus')->first())->toBeNull();
});

it('shows the brand logo in the brands list', function () {
    actingAsSuperAdmin();

    Brand::factory()->create([
        'name' => 'Samsung',
        'logo' => 'brand-logos/samsung.png',
    ]);

    $this->get(route('brands.index'))
        ->assertOk()
        ->assertSee('brand-logos/samsung.png', false);
});

it('fails validation when brand name is missing', function () {
    actingAsSuperAdmin();

    $this->post(route('brands.store'), [
        'name' => '',
        'note' => 'Some note',
    ])->assertSessionHasErrors('name');
});

it('fails validation when brand name is duplicated', function () {
    actingAsSuperAdmin();

    Brand::factory()->create(['name' => 'Nokia']);

    $this->post(route('brands.store'), [
        'name' => 'Nokia',
    ])->assertSessionHasErrors('name');
});

it('restores an archived brand when the same name is used again', function () {
    actingAsSuperAdmin();

    $brand = Brand::factory()->create(['name' => 'Nokia']);
    $brand->delete();

    $this->post(route('brands.store'), [
        'name' => 'Nokia',
        'note' => 'Back in the catalogue',
    ])->assertRedirect(route('brands.index'));

    $restored = Brand::where('name', 'Nokia')->first();

    expect($restored)->not->toBeNull()
        ->and($restored->id)->toBe($brand->id)
        ->and($restored->trashed())->toBeFalse()
        ->and($restored->note)->toBe('Back in the catalogue')
        ->and(Brand::withTrashed()->where('name', 'Nokia')->count())->toBe(1);
});

it('updates an existing brand', function () {
    actingAsSuperAdmin();

    $brand = Brand::factory()->create([
        'name' => 'Old Brand Name',
        'note' => 'Old note',
    ]);

    $response = $this->patch(route('brands.update', $brand), [
        'name' => 'Updated Brand Name',
        'note' => 'New note',
    ]);

    $response->assertRedirect(route('brands.index'));

    expect($brand->fresh()->name)->toBe('Updated Brand Name')
        ->and($brand->fresh()->note)->toBe('New note');

    $this->assertDatabaseHas('audit_logs', [
        'event' => 'updated',
        'auditable_type' => Brand::class,
        'auditable_id' => $brand->id,
    ]);
});

it('keeps the current logo when updating a brand without a new upload', function () {
    actingAsSuperAdmin();
    Storage::fake('public');

    $brand = Brand::factory()->create([
        'name' => 'Old Brand Name',
        'logo' => 'brand-logos/old.png',
    ]);

    Storage::disk('public')->put('brand-logos/old.png', 'old-logo');

    $this->patch(route('brands.update', $brand), [
        'name' => 'Updated Brand Name',
    ])->assertRedirect(route('brands.index'));

    expect($brand->fresh()->logo)->toBe('brand-logos/old.png');

    Storage::disk('public')->assertExists('brand-logos/old.png');
});

it('replaces the logo and removes the previous file on update', function () {
    actingAsSuperAdmin();
    Storage::fake('public');

    $brand = Brand::factory()->create([
        'name' => 'Old Brand Name',
        'logo' => 'brand-logos/old.png',
    ]);

    Storage::disk('public')->put('brand-logos/old.png', 'old-logo');

    $this->patch(route('brands.update', $brand), [
        'name' => 'Updated Brand Name',
        'logo' => UploadedFile::fake()->image('new-logo.png'),
    ])->assertRedirect(route('brands.index'));

    $logo = $brand->fresh()->logo;

    expect($logo)->not->toBe('brand-logos/old.png')
        ->and($logo)->toStartWith('brand-logos/');

    Storage::disk('public')->assertExists($logo);
    Storage::disk('public')->assertMissing('brand-logos/old.png');
});

it('soft deletes a brand', function () {
    actingAsSuperAdmin();

    $brand = Brand::factory()->create(['name' => 'To Delete']);

    $this->delete(route('brands.destroy', $brand))
        ->assertRedirect(route('brands.index'));

    expect(Brand::find($brand->id))->toBeNull()
        ->and(Brand::withTrashed()->find($brand->id))->not->toBeNull();

    $this->assertDatabaseHas('audit_logs', [
        'event' => 'deleted',
        'auditable_type' => Brand::class,
        'auditable_id' => $brand->id,
    ]);
});

it('forbids unauthorized users from deleting a brand', function () {
    $user = User::factory()->create(['email_verified_at' => now()]);
    $brand = Brand::factory()->create(['name' => 'Protected']);

    $this->actingAs($user)
        ->delete(route('brands.destroy', $brand))
        ->assertForbidden();

    expect(Brand::find($brand->id))->not->toBeNull();
});

it('renders the pdf preview page with brands and headers', function () {
    actingAsSuperAdmin();

    Brand::factory()->create([
        'name' => 'Realme',
        'note' => 'Realme smartphones and wearables',
    ]);

    $this->get(route('brands.pdf-view', ['columns' => 'name,note']))
        ->assertOk()
        ->assertSee('Brands List')
        ->assertSee('Realme')
        ->assertSee('Realme smartphones and wearables')
        ->assertSee('Download / Save as PDF');
});

it('renders the print preview page with brands and grid table', function () {
    actingAsSuperAdmin();

    Brand::factory()->create(['name' => 'Realme']);

    $this->get(route('brands.print-view', ['columns' => 'name,note']))
        ->assertOk()
        ->assertSee('Brands List')
        ->assertSee('Realme')
        ->assertSee('window.print()', false);
});

it('exports brands with selected columns to excel or csv', function () {
    actingAsSuperAdmin();

    Brand::factory()->create(['name' => 'Export Brand']);

    $response = $this->get(route('brands.export', [
        'format' => 'csv',
        'columns' => 'name,note',
    ]));

    $response->assertOk();
    $response->assertHeader('content-disposition');
});

it('searches brands by name and note', function () {
    actingAsSuperAdmin();

    Brand::factory()->create(['name' => 'Symphony', 'note' => 'Symphony smartphones (Bangladesh)']);
    Brand::factory()->create(['name' => 'Tecno', 'note' => 'Tecno smartphones']);

    $this->get(route('brands.index', ['search' => 'Symphony']))
        ->assertOk()
        ->assertSee('Symphony')
        ->assertDontSee('Tecno smartphones');
});

it('sorts brands by name', function () {
    actingAsSuperAdmin();

    Brand::factory()->create(['name' => 'Vivo']);
    Brand::factory()->create(['name' => 'Apple']);

    $response = $this->get(route('brands.index', ['sort' => 'name', 'direction' => 'asc']));
    $response->assertOk();

    expect(mb_strpos($response->getContent(), 'Apple'))->toBeLessThan(
        mb_strpos($response->getContent(), 'Vivo')
    );
});

it('shows the active/inactive toggle switch on the brand form modal and persists status on create and update', function () {
    actingAsSuperAdmin();

    $this->get(route('brands.index'))
        ->assertOk()
        ->assertSee('role="switch"', false)
        ->assertSee('toggleFormStatus()', false)
        ->assertSee('name="status"', false);

    // Create an inactive brand directly via the form status field
    $this->post(route('brands.store'), [
        'name' => 'Honor',
        'note' => 'Honor devices',
        'status' => 'inactive',
    ])->assertRedirect(route('brands.index'));

    $brand = Brand::where('name', 'Honor')->firstOrFail();
    expect($brand->status)->toBe('inactive')
        ->and($brand->isActive())->toBeFalse();

    // Clicking edit on the brand passes its current status into openEdit and can switch back to active
    $this->get(route('brands.index'))
        ->assertOk()
        ->assertSee('\u0022status\u0022:\u0022inactive\u0022', false);

    $this->patch(route('brands.update', $brand), [
        'name' => 'Honor Global',
        'note' => 'Honor devices updated',
        'status' => 'active',
    ])->assertRedirect(route('brands.index'));

    expect($brand->fresh()->status)->toBe('active')
        ->and($brand->fresh()->isActive())->toBeTrue();
});

it('toggles a brand active and inactive status directly and blocks unauthorized users', function () {
    actingAsSuperAdmin();

    $brand = Brand::factory()->create(['name' => 'Nothing', 'status' => 'active']);

    $this->patch(route('brands.toggle-status', $brand))
        ->assertRedirect();

    expect($brand->fresh()->status)->toBe('inactive');

    $this->patch(route('brands.toggle-status', $brand))
        ->assertRedirect();

    expect($brand->fresh()->status)->toBe('active');

    $viewer = User::factory()->create(['email_verified_at' => now()]);
    $viewer->givePermissionTo('brands.view');

    $this->actingAs($viewer)
        ->patch(route('brands.toggle-status', $brand))
        ->assertForbidden();
});
