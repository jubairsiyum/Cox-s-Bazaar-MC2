<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\LocationType;
use App\Models\Branch;
use App\Models\Location;
use App\Support\ShopBranding;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    /**
     * Seed the client's 1 main warehouse + 5 brand shops with their canonical
     * codes, branches, invoice prefixes, templates, and branding.
     */
    public function run(): void
    {
        $branchByCode = [
            'WH01' => "Head Office - Cox's Bazar",
            'BS01' => 'Sadar Outlet',
            'BS02' => 'Sadar Outlet',
            'BS03' => 'Sadar Outlet',
            'BS04' => 'Sadar Outlet',
            'BS05' => 'Sadar Outlet',
        ];

        $noteByCode = [
            'WH01' => 'Central warehouse and distribution hub',
            'BS01' => 'Realme brand shop outlet',
            'BS02' => 'Tecno brand shop outlet',
            'BS03' => 'OPPO brand shop outlet',
            'BS04' => 'S.A Mobile World outlet',
            'BS05' => 'Bismillah Telecom outlet',
        ];

        foreach (ShopBranding::definitions() as $definition) {
            $code = $definition['code'];
            $branchId = Branch::where('name', $branchByCode[$code] ?? 'Sadar Outlet')->value('id');

            $location = Location::withTrashed()
                ->where('code', $code)
                ->orWhere('name', $definition['name'])
                ->first();

            $attributes = [
                'name' => $definition['name'],
                'code' => $code,
                'type' => LocationType::from($definition['type']),
                'branch_id' => $location?->branch_id ?? $branchId,
                'status' => 'active',
                'address' => $location?->address ?: $definition['address'],
                'phone' => $location?->phone ?: $definition['phone'],
                'note' => $noteByCode[$code] ?? null,
                'logo' => $location?->logo ?: $definition['logo'],
                'primary_color' => $location?->primary_color ?: $definition['primary_color'],
                'secondary_color' => $location?->secondary_color ?: $definition['secondary_color'],
                'email' => $location?->email ?: $definition['email'],
                'vat_no' => $location?->vat_no ?: $definition['vat_no'],
                'invoice_prefix' => $location?->invoice_prefix ?: $definition['invoice_prefix'],
                'invoice_template' => $definition['invoice_template'],
                'footer_note' => $location?->footer_note ?: $definition['footer_note'],
                'terms' => $location?->terms ?: $definition['terms'],
                'bank_info' => $location?->bank_info ?: $definition['bank_info'],
                'settings' => $location?->settings ?: $definition['settings'],
            ];

            if ($location === null) {
                Location::create($attributes);
            } else {
                if ($location->trashed()) {
                    $location->restore();
                }

                $location->update($attributes);
            }
        }
    }
}
