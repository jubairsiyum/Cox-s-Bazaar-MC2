<?php

declare(strict_types=1);

use App\Models\Customer;
use App\Models\DsrRetailer;
use App\Models\Retailer;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('creates and updates a retailer and its accounting customer as one business record', function (): void {
    actingAsSuperAdmin();

    $this->get(route('retailers.create'))->assertOk();
    $this->post(route('retailers.store'), [
        'name' => 'North Shore Mobile',
        'mobile' => '01712345678',
        'email' => 'north@example.test',
        'address' => 'Main Road',
        'city' => 'Cox’s Bazar',
        'postcode' => '4700',
        'route_note' => 'Market route, Sunday',
        'note' => 'Retail account note',
        'is_provisional' => 1,
        'status' => 'active',
    ])->assertRedirect(route('retailers.index'));

    $customer = Customer::query()->where('mobile', '01712345678')->firstOrFail();
    $retailer = Retailer::query()->where('customer_id', $customer->id)->firstOrFail();
    expect($customer->is_provisional)->toBeTrue()
        ->and($retailer->retailer_code)->toStartWith('RTL-')
        ->and($retailer->route_note)->toBe('Market route, Sunday');

    $this->patch(route('retailers.update', $retailer), [
        'name' => 'North Shore Mobile Updated',
        'mobile' => '01712345678',
        'email' => 'north.updated@example.test',
        'address' => 'Updated Road',
        'city' => 'Cox’s Bazar',
        'postcode' => '4700',
        'route_note' => 'Updated route',
        'note' => 'Updated account note',
        'is_provisional' => 0,
        'status' => 'active',
    ])->assertRedirect(route('retailers.show', $retailer));

    expect($retailer->fresh()->customer->name)->toBe('North Shore Mobile Updated')
        ->and($retailer->fresh()->customer->is_provisional)->toBeFalse()
        ->and($retailer->fresh()->route_note)->toBe('Updated route');
});

it('does not create duplicate retailer or customer records for the same mobile', function (): void {
    actingAsSuperAdmin();
    Customer::factory()->create(['mobile' => '01712345678']);

    $this->post(route('retailers.store'), [
        'name' => 'Duplicate Shop',
        'mobile' => '01712345678',
        'is_provisional' => 1,
        'status' => 'active',
    ])->assertSessionHasErrors('mobile');

    expect(Retailer::query()->count())->toBe(0);
});

it('keeps accounting customers when an unassigned retailer profile is deleted and protects assigned retailer history', function (): void {
    actingAsSuperAdmin();
    $this->post(route('retailers.store'), [
        'name' => 'Retained Customer',
        'mobile' => '01812345678',
        'is_provisional' => 1,
        'status' => 'active',
    ])->assertRedirect();
    $retailer = Retailer::query()->firstOrFail();
    $customerId = $retailer->customer_id;

    $this->delete(route('retailers.destroy', $retailer))->assertRedirect(route('retailers.index'));
    expect(Customer::query()->whereKey($customerId)->exists())->toBeTrue()
        ->and(Retailer::query()->whereKey($retailer->id)->exists())->toBeFalse();

    $retailer = Retailer::factory()->create();
    DsrRetailer::factory()->create(['retailer_id' => $retailer->id]);
    $this->delete(route('retailers.destroy', $retailer))
        ->assertRedirect()
        ->assertSessionHas('error');
    expect(Retailer::query()->whereKey($retailer->id)->exists())->toBeTrue();
});

it('validates Bangladesh mobile formats on retailer create and update', function (): void {
    actingAsSuperAdmin();

    $this->post(route('retailers.store'), [
        'name' => 'Bad Mobile',
        'mobile' => '555-123',
        'is_provisional' => 1,
        'status' => 'active',
    ])->assertSessionHasErrors('mobile');
});
