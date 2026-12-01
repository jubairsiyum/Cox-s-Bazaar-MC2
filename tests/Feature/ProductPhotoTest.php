<?php

use App\Models\Brand;
use App\Models\Product;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * A valid create payload: brand, model and one IMEI unit, merged with overrides.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function photoProductPayload(array $overrides = []): array
{
    return array_merge([
        'brand_id' => Brand::factory()->create()->id,
        'model' => 'SM-S928B',
        'status' => 'active',
        'variants' => [['storage' => null, 'color' => null, 'imei_1' => '356789012345678', 'imei_2' => '']],
    ], $overrides);
}

/**
 * An update payload that keeps the product's own name, brand and model, merged with overrides.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function photoUpdatePayload(Product $product, array $overrides = []): array
{
    return array_merge([
        'name' => $product->name,
        'brand_id' => $product->brand_id ?? Brand::factory()->create()->id,
        'model' => $product->model ?? 'SM-UPDATE',
    ], $overrides);
}

it('stores uploaded photos and keeps photo urls as given when creating a product', function () {
    actingAsSuperAdmin();
    Storage::fake('public');

    $photoUrl = 'https://example.com/images/iphone-front.jpg';

    $this->post(route('products.store'), photoProductPayload([
        'name' => 'iPhone 15 Pro Max',
        'photos' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('back.png')],
        'photo_urls' => [$photoUrl],
    ]))->assertRedirect(route('products.index'));

    $product = Product::where('name', 'iPhone 15 Pro Max')->firstOrFail();
    $photos = $product->photos;

    expect($photos)->toHaveCount(3)
        ->and($photos->pluck('sort_order')->all())->toBe([0, 1, 2])
        ->and($photos[0]->path)->toStartWith('product-photos/')
        ->and($photos[0]->display_url)->toBe(Storage::disk('public')->url($photos[0]->path))
        ->and($photos[2]->url)->toBe($photoUrl)
        ->and($photos[2]->display_url)->toBe($photoUrl)
        ->and($product->photo)->toBe($photos[0]->path)
        ->and($product->galleryUrls())->toBe([
            Storage::disk('public')->url($photos[0]->path),
            Storage::disk('public')->url($photos[1]->path),
            $photoUrl,
        ]);

    Storage::disk('public')->assertExists($photos[0]->path);
    Storage::disk('public')->assertExists($photos[1]->path);
});

it('ignores blank photo url entries when creating a product', function () {
    actingAsSuperAdmin();

    $this->post(route('products.store'), photoProductPayload([
        'name' => 'Galaxy S24',
        'photo_urls' => ['', '   ', 'https://example.com/images/galaxy.png'],
    ]))->assertRedirect(route('products.index'));

    $product = Product::where('name', 'Galaxy S24')->firstOrFail();

    expect($product->photos)->toHaveCount(1)
        ->and($product->photos->first()->url)->toBe('https://example.com/images/galaxy.png');
    $this->assertDatabaseCount('product_photos', 1);
});

it('rejects a photo url that is not a valid http or https url', function () {
    actingAsSuperAdmin();

    $this->post(route('products.store'), photoProductPayload([
        'name' => 'Galaxy S24',
        'photo_urls' => ['not a url'],
    ]))->assertSessionHasErrors('photo_urls.0');

    $this->assertDatabaseCount('product_photos', 0);
    $this->assertDatabaseMissing('products', ['name' => 'Galaxy S24']);
});

it('appends new photo urls to the gallery without deleting existing photos when updating', function () {
    actingAsSuperAdmin();

    $product = Product::factory()->create();
    $product->photos()->create(['url' => 'https://example.com/images/existing.jpg', 'sort_order' => 0]);

    $this->patch(route('products.update', $product), photoUpdatePayload($product, [
        'photo_urls' => ['https://example.com/images/added.jpg'],
    ]))->assertRedirect(route('products.index'));

    $photos = $product->fresh()->photos;

    expect($photos)->toHaveCount(2)
        ->and($photos->pluck('url')->all())->toBe([
            'https://example.com/images/existing.jpg',
            'https://example.com/images/added.jpg',
        ])
        ->and($photos->pluck('sort_order')->all())->toBe([0, 1]);
});

it('keeps the legacy photo in the gallery when a url is added to a product', function () {
    actingAsSuperAdmin();

    $product = Product::factory()->create(['photo' => 'product-photos/legacy.jpg']);

    $this->patch(route('products.update', $product), photoUpdatePayload($product, [
        'photo_urls' => ['https://example.com/images/added.jpg'],
    ]))->assertRedirect(route('products.index'));

    expect($product->fresh()->galleryUrls())->toBe([
        Storage::disk('public')->url('product-photos/legacy.jpg'),
        'https://example.com/images/added.jpg',
    ]);
});

it('shows photo urls on the product page', function () {
    actingAsSuperAdmin();

    $product = Product::factory()->create();
    $product->photos()->create(['url' => 'https://example.com/images/shown.jpg', 'sort_order' => 0]);

    $this->get(route('products.show', $product))
        ->assertOk()
        ->assertSee('Photos')
        ->assertSee('src="https://example.com/images/shown.jpg"', false);
});

it('shows the legacy single photo on the product page when there is no gallery', function () {
    actingAsSuperAdmin();
    Storage::fake('public');

    $product = Product::factory()->create(['photo' => 'product-photos/legacy.jpg']);

    $this->get(route('products.show', $product))
        ->assertOk()
        ->assertSee(Storage::disk('public')->url('product-photos/legacy.jpg'), false);
});

it('lists the existing photos on the edit page', function () {
    actingAsSuperAdmin();

    $product = Product::factory()->create();
    $product->photos()->create(['url' => 'https://example.com/images/editable.jpg', 'sort_order' => 0]);

    $this->get(route('products.edit', $product))
        ->assertOk()
        ->assertSee('https://example.com/images/editable.jpg', false);
});
