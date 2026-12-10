<?php

declare(strict_types=1);

use App\Enums\StockTransferStatus;
use App\Models\DsrProfile;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\Unit;
use App\Models\User;
use App\Services\InvoicePdfService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(SettingsSeeder::class);
});

/**
 * A transfer line carrying two IMEI units, plus the transfer it belongs to.
 *
 * @return array{0: StockTransfer, 1: StockTransferItem, 2: Product, 3: Unit, 4: ProductUnit, 5: ProductUnit}
 */
function stockTransferInvoiceFixture(
    Location $source,
    Location $destination,
    string $reference = 'TRF-DOC-0001',
    string $status = 'in-transit',
): array {
    $product = Product::factory()->create([
        'name' => 'Realme C67 4G',
        'model' => 'C67 4G',
        'storage' => '8GB/128GB',
    ]);
    $unit = Unit::factory()->create(['product_id' => $product->id, 'quantity' => 10]);

    $transfer = StockTransfer::factory()->create([
        'reference_no' => $reference,
        'status' => $status,
        'from_location_id' => $source->id,
        'to_location_id' => $destination->id,
        'shipping_charges' => 150,
        'total_amount' => 36130,
        'additional_notes' => 'Handle with care. Verify every IMEI on receipt.',
    ]);

    $item = $transfer->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 2,
        'requested_quantity' => 2,
        'dispatched_quantity' => 2,
        'received_quantity' => 0,
        'unit_price' => 17990,
        'subtotal' => 35980,
    ]);

    $imeiOne = ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => $source->id,
        'imei_1' => '867530912345678',
    ]);
    $imeiTwo = ProductUnit::create([
        'product_id' => $product->id,
        'location_id' => $source->id,
        'imei_1' => '867530912345686',
    ]);

    $item->productUnits()->attach([$imeiOne->id, $imeiTwo->id]);

    return [$transfer->fresh(), $item, $product, $unit, $imeiOne, $imeiTwo];
}

it('prints a warehouse to branch transfer invoice in the latest layout', function () {
    actingAsSuperAdmin();

    $source = Location::factory()->create([
        'name' => 'Central Warehouse',
        'address' => 'Warehouse Road, Coxs Bazar',
        'phone' => '01700-000001',
    ]);
    $destination = Location::factory()->create([
        'name' => 'Marine Drive Branch',
        'address' => 'Marine Drive, Coxs Bazar',
        'phone' => '01700-000002',
    ]);

    [$transfer] = stockTransferInvoiceFixture($source, $destination);

    $this->get(route('stock-transfers.print', $transfer))
        ->assertOk()
        ->assertSee('Transfer Memo')
        ->assertSee('TRF-DOC-0001')
        ->assertSee('Central Warehouse')
        ->assertSee('Marine Drive Branch')
        ->assertSee('Realme C67 4G')
        ->assertSee('867530912345678')
        ->assertSee('867530912345686')
        ->assertSee('Sl. No:')
        ->assertSee('Name')
        ->assertSee('Address')
        ->assertSee('In Words:')
        ->assertSee('Download PDF')
        ->assertSee('Handle with care. Verify every IMEI on receipt.');
});

it('renders a transfer to a dsr profile without a destination location', function () {
    actingAsSuperAdmin();

    $source = Location::factory()->create(['name' => 'Central Warehouse']);
    $dsrUser = User::factory()->create(['name' => 'Salim DSR', 'status' => 'active']);
    $dsrProfile = DsrProfile::factory()->create([
        'user_id' => $dsrUser->id,
        'representative_type' => 'dsr',
        'status' => 'active',
        'address' => 'Kolatoli, Coxs Bazar',
    ]);

    $transfer = StockTransfer::factory()->inTransit()->create([
        'reference_no' => 'TRF-DSR-0001',
        'from_location_id' => $source->id,
        'to_location_id' => null,
        'to_dsr_profile_id' => $dsrProfile->id,
    ]);

    $this->get(route('stock-transfers.print', $transfer))
        ->assertOk()
        ->assertSee('TRF-DSR-0001')
        ->assertSee($dsrProfile->dsr_no)
        ->assertSee('Salim DSR')
        ->assertSee('Kolatoli, Coxs Bazar')
        ->assertSee('DSR')
        ->assertSee('Address');
});

it('uses the latest invoice layout when the transfer show page is printed from the DSR portal', function () {
    $source = Location::factory()->create(['name' => 'Central Warehouse']);
    $destination = Location::factory()->create(['name' => 'Marine Drive Branch']);

    [$transfer] = stockTransferInvoiceFixture($source, $destination, 'TRF-DSR-SHOW-1');

    $dsrUser = User::factory()->create(['name' => 'Salim DSR', 'status' => 'active', 'email_verified_at' => now()]);
    $dsrUser->assignRole('DSR');
    $dsrProfile = DsrProfile::factory()->create([
        'user_id' => $dsrUser->id,
        'representative_type' => 'dsr',
        'status' => 'active',
        'address' => 'Kolatoli, Coxs Bazar',
    ]);

    $transfer->update(['to_location_id' => null, 'to_dsr_profile_id' => $dsrProfile->id]);

    $this->actingAs($dsrUser)
        ->get(route('stock-transfers.show', $transfer->fresh()))
        ->assertOk()
        ->assertSee('print-only invoice-doc-shell')
        ->assertSee('Stock Transfer Invoice')
        ->assertSee('Transfer<br>Memo', false)
        ->assertSee('Name')
        ->assertSee('Address')
        ->assertSee('Salim DSR')
        ->assertSee('This is a stock transfer document, not a tax invoice.');
});

it('shows received quantities and the approver once the transfer is accepted', function () {
    $admin = actingAsSuperAdmin();

    $source = Location::factory()->create(['name' => 'Central Warehouse']);
    $destination = Location::factory()->create(['name' => 'Marine Drive Branch']);

    [$transfer, $item] = stockTransferInvoiceFixture($source, $destination, 'TRF-RCV-0001');

    $item->update(['received_quantity' => 2]);
    $transfer->update([
        'status' => StockTransferStatus::Received,
        'approved_by' => $admin->id,
        'approved_at' => now(),
    ]);

    $transfer->refresh();

    $pdf = app(InvoicePdfService::class);
    $data = $pdf->transferViewData($transfer, $admin);

    expect($data['is_received'])->toBeTrue()
        ->and($data['status_label'])->toBe('Received')
        ->and($data['approved_by'])->toBe($admin->name)
        ->and($data['lines'][0]['qty'])->toBe(2);

    $this->get(route('stock-transfers.print', $transfer))
        ->assertOk()
        ->assertSee('Received')
        ->assertSee($admin->name)
        ->assertSee('Received by');
});

it('builds transfer html markers directly through the service without needing chrome', function () {
    $admin = actingAsSuperAdmin();

    $source = Location::factory()->create(['name' => 'Central Warehouse']);
    $destination = Location::factory()->create(['name' => 'Marine Drive Branch']);

    [$transfer] = stockTransferInvoiceFixture($source, $destination, 'TRF-HTML-0001');

    $html = app(InvoicePdfService::class)->transferHtml($transfer, $admin);

    expect($html)
        ->toContain('Transfer Memo')
        ->toContain('TRF-HTML-0001')
        ->toContain('Central Warehouse')
        ->toContain('Marine Drive Branch')
        ->toContain('Realme C67 4G')
        ->toContain('867530912345678')
        ->toContain('Sl. No:')
        ->toContain('Name')
        ->toContain('Address')
        ->toContain('In Words:');
});

it('forbids users without stock transfer permission from printing a transfer invoice', function () {
    $accountant = User::factory()->create(['email_verified_at' => now()]);
    $accountant->assignRole('Accountant');

    $transfer = StockTransfer::factory()->inTransit()->create();

    $this->actingAs($accountant)
        ->get(route('stock-transfers.print', $transfer))
        ->assertForbidden();
});
