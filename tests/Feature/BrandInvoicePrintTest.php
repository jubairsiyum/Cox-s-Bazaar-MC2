<?php

declare(strict_types=1);

use App\Helpers\Money;
use App\Models\Customer;
use App\Models\DsrProfile;
use App\Models\Location;
use App\Models\SalesInvoice;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\BranchSeeder;
use Database\Seeders\LocationSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->seed([
        RolesAndPermissionsSeeder::class,
        SettingsSeeder::class,
    ]);
});

it('converts BDT amounts to South Asian words accurately', function () {
    expect(Money::toWords(0))->toBe('Zero Taka Only')
        ->and(Money::toWords(195000))->toBe('One Lakh Ninety Five Thousand Taka Only')
        ->and(Money::toWords(2540.50))->toBe('Two Thousand Five Hundred Forty Taka and Fifty Paisa Only');
});

it('renders the brand-specific invoice design for every seeded branch and enforces A4/A5 paper size', function () {
    $this->seed([
        BranchSeeder::class,
        LocationSeeder::class,
    ]);

    $customer = Customer::factory()->create([
        'name' => 'Rahim Telecom',
        'mobile' => '01711223344',
        'address' => 'Sadar Road, Coxs Bazar',
    ]);
    $unit = Unit::factory()->create(['quantity' => 50]);

    $expectations = [
        'WH01' => [
            'assertSee' => ["Cox's Bazar Mobile Center -2 (Main Warehouse)", 'Distributor of Smart Mobile', 'SR Mobile: 01812-403169'],
            'assertDontSee' => ['oppo BRANDSHOP'],
        ],
        'BS01' => [
            'assertSee' => ['Realme Store', 'Sales & Service Center', 'For, REALME STORE', 'Bismillahir Rahmanir Rahim'],
            'assertDontSee' => ['For, TECNO STORE'],
        ],
        'BS02' => [
            'assertSee' => ['Tecno Store', 'Mobile Sales Center', 'For, TECNO STORE', 'Bismillahir Rahmanir Rahim'],
            'assertDontSee' => ['For, REALME STORE'],
        ],
        'BS03' => [
            'assertSee' => ['BRANDSHOP', 'IMEI No.', 'For- oppo BRANDSHOP', '01521-219522'],
            'assertDontSee' => ['Bismillahir Rahmanir Rahim'],
        ],
        'BS04' => [
            'assertSee' => ['S.A Mobile World', 'For, S.A Mobile World'],
            'assertDontSee' => ['For- oppo BRANDSHOP'],
        ],
        'BS05' => [
            'assertSee' => ['Bismillah Telecom', 'For, Bismillah Telecom'],
            'assertDontSee' => ['For, S.A Mobile World'],
        ],
    ];

    actingAsSuperAdmin();

    foreach ($expectations as $code => $checks) {
        $location = Location::query()->where('code', $code)->firstOrFail();

        $invoice = SalesInvoice::factory()->posted()->create([
            'location_id' => $location->id,
            'customer_id' => $customer->id,
            'grand_total' => 25000,
            'paid_amount' => 25000,
            'note' => $code === 'BS03' ? 'IMEI: 356938035643809' : null,
        ]);
        $invoice->items()->create([
            'unit_id' => $unit->id,
            'quantity' => 1,
            'unit_price' => 25000,
            'discount' => 0,
            'subtotal' => 25000,
        ]);

        $response = $this->get(route('sales-invoices.print', $invoice))
            ->assertOk()
            ->assertSee('Twenty Five Thousand Taka Only')
            ->assertSee('size: A4 portrait', false);

        foreach ($checks['assertSee'] as $expectedText) {
            $response->assertSee($expectedText);
        }

        foreach ($checks['assertDontSee'] as $unexpectedText) {
            $response->assertDontSee($unexpectedText);
        }

        // Switching to A5 paper renders A5 @page dimensions
        $this->get(route('sales-invoices.print', [$invoice, 'paper' => 'a5']))
            ->assertOk()
            ->assertSee('size: A5 portrait', false);
    }
});

it('prints the logged-in branch shop invoice template for an outlet manager and supports newly created brand shops', function () {
    actingAsSuperAdmin();

    $this->post(route('branches.store'), [
        'name' => 'Vivo Brand Shop',
        'code' => 'BS06',
        'type' => 'brand_shop',
        'status' => 'active',
        'address' => 'Kolatoli Mor, Coxs Bazar',
        'phone' => '01900112233',
        'invoice_template' => 'custom',
        'invoice_paper_size' => 'a5',
        'invoice_accent_color' => '#2563eb',
        'invoice_tagline' => 'Vivo Authorized Experience Zone',
        'invoice_signature_for' => 'For, Vivo Brand Shop',
        'invoice_footer_note' => '1 Year Official Brand Warranty.',
        'invoice_header_bismillah' => '1',
    ])->assertRedirect(route('branches.index'));

    $newShop = Location::query()->where('code', 'BS06')->firstOrFail();

    $outletUser = User::factory()->create(['branch_id' => $newShop->id, 'status' => 'active']);
    $outletUser->assignRole('Outlet Manager');

    $unit = Unit::factory()->create(['quantity' => 10]);
    $invoice = SalesInvoice::factory()->posted()->create([
        'location_id' => $newShop->id,
        'grand_total' => 18500,
        'paid_amount' => 18500,
    ]);
    $invoice->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 1,
        'unit_price' => 18500,
        'discount' => 0,
        'subtotal' => 18500,
    ]);

    $this->actingAs($outletUser)
        ->get(route('sales-invoices.print', $invoice))
        ->assertOk()
        ->assertSee('Vivo Brand Shop', false)
        ->assertSee('Vivo Authorized Experience Zone', false)
        ->assertSee('For, Vivo Brand Shop', false)
        ->assertSee('1 Year Official Brand Warranty.', false)
        ->assertSee('#2563eb', false)
        ->assertSee('size: A5 portrait', false);
});

it('uses the branch invoice template when printing through DSR invoice print route', function () {
    $this->seed([
        BranchSeeder::class,
        LocationSeeder::class,
    ]);

    $saMobile = Location::query()->where('code', 'BS04')->firstOrFail();

    $dsrUser = User::factory()->create(['branch_id' => $saMobile->id, 'status' => 'active']);
    $dsrUser->assignRole('DSR');
    $dsr = DsrProfile::factory()->create(['user_id' => $dsrUser->id]);

    $unit = Unit::factory()->create(['quantity' => 10]);
    $invoice = SalesInvoice::factory()->posted()->create([
        'location_id' => $saMobile->id,
        'dsr_profile_id' => $dsr->id,
        'grand_total' => 12000,
        'paid_amount' => 12000,
    ]);
    $invoice->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 1,
        'unit_price' => 12000,
        'discount' => 0,
        'subtotal' => 12000,
    ]);

    $this->actingAs($dsrUser)
        ->get(route('dsrs.invoices.print', [$dsr, $invoice]))
        ->assertOk()
        ->assertSee('S.A Mobile World', false)
        ->assertSee('For, S.A Mobile World', false);
});

it('omits internal POS sale markers from printed invoices', function () {
    actingAsSuperAdmin();

    $realme = Location::factory()->brandShop()->create(['name' => 'Realme Store']);
    $unit = Unit::factory()->create(['quantity' => 10]);

    $invoice = SalesInvoice::factory()->posted()->create([
        'location_id' => $realme->id,
        'note' => 'POS sale',
        'grand_total' => 25000,
        'paid_amount' => 25000,
    ]);
    $invoice->items()->create([
        'unit_id' => $unit->id,
        'quantity' => 1,
        'unit_price' => 25000,
        'discount' => 0,
        'subtotal' => 25000,
    ]);

    $this->get(route('sales-invoices.print', $invoice))
        ->assertOk()
        ->assertDontSee('POS sale');
});
