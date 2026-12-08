<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\LocationType;
use App\Models\Branch;
use App\Models\Location;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    /**
     * Business locations used as stock transfer sources and destinations.
     *
     * @var array<string, array{code: string, type: LocationType, branch: string, note: string}>
     */
    protected const LOCATIONS = [
        Location::MAIN_WAREHOUSE_NAME => [
            'code' => 'WH01',
            'type' => LocationType::Warehouse,
            'branch' => 'Head Office - Cox\'s Bazar',
            'address' => "A/5 Bilkis Shopping Complex, Laldhighir Par Main Road, Cox's Bazar.",
            'phone' => '01861-665566, 01849-838888',
            'note' => 'Central warehouse and distribution hub',
            'invoice_template' => 'cmc2_warehouse',
            'invoice_settings' => [
                'paper_size' => 'a4',
                'accent_color' => '#1e3a8a',
                'tagline' => 'Distributor of Smart Mobile',
                'sr_mobiles' => '01812-403169, 01812-403170, 01812-403171',
                'header_bismillah' => false,
                'signature_for' => "For Cox's Bazar Mobile Center-2",
            ],
        ],
        'Realme Store' => [
            'code' => 'BS01',
            'type' => LocationType::BrandShop,
            'branch' => 'Sadar Outlet',
            'address' => "M. Rahman City Center (Under One Bank), Main Road, Cox's Bazar.",
            'phone' => '01861-66 55 66',
            'note' => 'Realme brand shop outlet',
            'invoice_template' => 'realme_store',
            'invoice_settings' => [
                'paper_size' => 'a4',
                'accent_color' => '#eab308',
                'tagline' => 'Sales & Service Center',
                'header_bismillah' => true,
                'signature_for' => 'For, REALME STORE',
            ],
        ],
        'Tecno Store' => [
            'code' => 'BS02',
            'type' => LocationType::BrandShop,
            'branch' => 'Sadar Outlet',
            'address' => "M. Rahman City Center (Under One Bank), Main Road, Cox's Bazar.",
            'phone' => '01861-66 55 66',
            'note' => 'Tecno brand shop outlet',
            'invoice_template' => 'tecno_store',
            'invoice_settings' => [
                'paper_size' => 'a4',
                'accent_color' => '#0f3b8c',
                'tagline' => 'Mobile Sales Center',
                'header_bismillah' => true,
                'signature_for' => 'For, TECNO STORE',
            ],
        ],
        'OPPO Store' => [
            'code' => 'BS03',
            'type' => LocationType::BrandShop,
            'branch' => 'Sadar Outlet',
            'address' => "Laldhighir Par, Main Road, Cox's Bazar.",
            'phone' => '01521-219522',
            'note' => 'OPPO brand shop outlet',
            'invoice_template' => 'oppo_brandshop',
            'invoice_settings' => [
                'paper_size' => 'a4',
                'accent_color' => '#046a38',
                'tagline' => 'BRANDSHOP',
                'header_bismillah' => false,
                'signature_for' => 'For- oppo BRANDSHOP',
            ],
        ],
        'S.A Mobile World' => [
            'code' => 'BS04',
            'type' => LocationType::BrandShop,
            'branch' => 'Sadar Outlet',
            'address' => null,
            'phone' => null,
            'note' => 'S.A Mobile World outlet',
            'invoice_template' => 'custom',
            'invoice_settings' => [
                'paper_size' => 'a4',
                'accent_color' => '#0f766e',
                'tagline' => 'Authorized Smartphone & Accessories Showroom',
                'header_bismillah' => true,
                'signature_for' => 'For, S.A Mobile World',
            ],
        ],
        'Bismillah Telecom' => [
            'code' => 'BS05',
            'type' => LocationType::BrandShop,
            'branch' => 'Sadar Outlet',
            'address' => null,
            'phone' => null,
            'note' => 'Bismillah Telecom outlet',
            'invoice_template' => 'custom',
            'invoice_settings' => [
                'paper_size' => 'a4',
                'accent_color' => '#4338ca',
                'tagline' => 'Mobile Sales & Distribution Point',
                'header_bismillah' => true,
                'signature_for' => 'For, Bismillah Telecom',
            ],
        ],
    ];

    /**
     * Seed the locations table.
     */
    public function run(): void
    {
        foreach (self::LOCATIONS as $name => $attributes) {
            $branchId = Branch::where('name', $attributes['branch'])->value('id');

            $location = Location::withTrashed()
                ->where('code', $attributes['code'])
                ->orWhere('name', $name)
                ->first();

            if ($location === null) {
                $location = Location::create([
                    'name' => $name,
                    'code' => $attributes['code'],
                    'type' => $attributes['type'],
                    'branch_id' => $branchId,
                    'status' => 'active',
                    'address' => $attributes['address'],
                    'phone' => $attributes['phone'],
                    'note' => $attributes['note'],
                    'invoice_template' => $attributes['invoice_template'],
                    'invoice_settings' => $attributes['invoice_settings'],
                ]);
            } else {
                if ($location->trashed()) {
                    $location->restore();
                }

                $location->update([
                    'name' => $name,
                    'code' => $attributes['code'],
                    'type' => $attributes['type'],
                    'branch_id' => $location->branch_id ?? $branchId,
                    'status' => 'active',
                    'address' => $location->address ?: $attributes['address'],
                    'phone' => $location->phone ?: $attributes['phone'],
                    'note' => $attributes['note'],
                    'invoice_template' => $attributes['invoice_template'],
                    'invoice_settings' => $location->invoice_settings ?: $attributes['invoice_settings'],
                ]);
            }
        }
    }
}
