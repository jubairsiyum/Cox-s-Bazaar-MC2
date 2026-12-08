<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\LocationType;
use App\Models\Location;
use App\Support\ShopBranding;
use Illuminate\Database\Seeder;

class ShopSeeder extends Seeder
{
    /**
     * Seed the main warehouse + five brand shops with placeholder branding,
     * invoice prefix and invoice template. Idempotent: re-running only refreshes branding.
     */
    public function run(): void
    {
        foreach (ShopBranding::definitions() as $definition) {
            $location = Location::withTrashed()->firstOrNew(['name' => $definition['name']]);

            if (! $location->exists) {
                $location->code = $definition['code'];
                $location->type = LocationType::from($definition['type']);
                $location->status = 'active';
            }

            $location->fill([
                'logo' => $definition['logo'],
                'primary_color' => $definition['primary_color'],
                'secondary_color' => $definition['secondary_color'],
                'address' => $definition['address'],
                'phone' => $definition['phone'],
                'email' => $definition['email'],
                'vat_no' => $definition['vat_no'],
                'invoice_prefix' => $definition['invoice_prefix'],
                'invoice_template' => $definition['invoice_template'],
                'footer_note' => $definition['footer_note'],
                'terms' => $definition['terms'],
                'bank_info' => $definition['bank_info'],
                'settings' => $definition['settings'],
            ]);

            $location->save();

            if ($location->trashed()) {
                $location->restore();
            }
        }
    }
}
