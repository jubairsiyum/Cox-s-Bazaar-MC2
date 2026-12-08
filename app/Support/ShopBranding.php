<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Location;

/**
 * Branding definitions for the warehouse and the five brand shops.
 * Used by ShopSeeder and as the fallback branding for template previews.
 */
class ShopBranding
{
    /**
     * @return list<array<string, mixed>>
     */
    public static function definitions(): array
    {
        $mrahman = "M. Rahman City Center (Under One Bank), Main Road, Cox's Bazar.";

        return [
            [
                'name' => Location::MAIN_WAREHOUSE_NAME,
                'code' => 'WH01',
                'type' => 'warehouse',
                'logo' => 'cmc2-logo.jpeg',
                'primary_color' => '#2B3A93',
                'secondary_color' => '#1B2663',
                'address' => "A/5 Bilkis Shopping Complex, Laldhigir Par Main Road, Cox's Bazar.",
                'phone' => '01861-665566, 01849-838888',
                'email' => 'info@coxsbazarmobilecenter.example',
                'vat_no' => 'BIN-000000001',
                'invoice_prefix' => 'CMC',
                'invoice_template' => 'cmc',
                'footer_note' => 'Goods once sold are not returnable without the original cash memo.',
                'terms' => 'Warranty as per brand policy. Warranty void on physical or liquid damage.',
                'bank_info' => "Islami Bank Bangladesh Ltd. | A/C: 0000-000000-000 | Cox's Bazar Branch",
                'settings' => [
                    'display_name' => "Cox's Bazar Mobile Center-2",
                    'tagline' => 'Distributor of Smart Mobile',
                    'partner' => 'WALTON',
                    'sr_mobiles' => '01812-403169, 01812-403170, 01812-403171',
                ],
            ],
            [
                'name' => 'Realme Store',
                'code' => 'BS01',
                'type' => 'brand_shop',
                'logo' => 'images/brands/realme.svg',
                'primary_color' => '#18181B',
                'secondary_color' => '#FFC915',
                'address' => $mrahman,
                'phone' => '01861-66 55 66',
                'email' => 'realme@coxsbazarmobilecenter.example',
                'vat_no' => 'BIN-000000002',
                'invoice_prefix' => 'RLM',
                'invoice_template' => 'realme',
                'footer_note' => 'Thank you for shopping with Realme Store.',
                'terms' => 'Warranty as per Realme policy. Keep this memo for service.',
                'bank_info' => null,
                'settings' => [
                    'display_name' => 'REALME STORE',
                    'tagline' => 'Sales & Service Center',
                    'slogan' => 'Make it real',
                ],
            ],
            [
                'name' => 'Tecno Store',
                'code' => 'BS02',
                'type' => 'brand_shop',
                'logo' => 'images/brands/tecno.svg',
                'primary_color' => '#0064FE',
                'secondary_color' => '#111827',
                'address' => $mrahman,
                'phone' => '01861-66 55 66',
                'email' => 'tecno@coxsbazarmobilecenter.example',
                'vat_no' => 'BIN-000000003',
                'invoice_prefix' => 'TCN',
                'invoice_template' => 'tecno',
                'footer_note' => 'Thank you for shopping with Tecno Store.',
                'terms' => 'Warranty as per Tecno policy. Keep this memo for service.',
                'bank_info' => null,
                'settings' => [
                    'display_name' => 'TECNO STORE',
                    'tagline' => 'Mobile Sales Center',
                    'slogan' => 'Mobile',
                ],
            ],
            [
                'name' => 'OPPO Store',
                'code' => 'BS03',
                'type' => 'brand_shop',
                'logo' => 'images/brands/oppo.svg',
                'primary_color' => '#008853',
                'secondary_color' => '#111827',
                'address' => "Laldhigir Par, Main Road, Cox's Bazar.",
                'phone' => '01521-219522',
                'email' => 'oppo@coxsbazarmobilecenter.example',
                'vat_no' => 'BIN-000000004',
                'invoice_prefix' => 'OPP',
                'invoice_template' => 'oppo',
                'footer_note' => 'Thank you for shopping with OPPO Brandshop.',
                'terms' => 'Warranty as per OPPO policy. Keep this memo for service.',
                'bank_info' => null,
                'settings' => [
                    'display_name' => 'BRANDSHOP',
                    'wordmark' => 'oppo',
                    'tagline' => 'Authorized Brand Shop',
                ],
            ],
            [
                'name' => 'S.A Mobile World',
                'code' => 'BS04',
                'type' => 'brand_shop',
                'logo' => 'images/branding/sa-mobile-world.svg',
                'primary_color' => '#7A1F2B',
                'secondary_color' => '#C9A24D',
                'address' => "Main Road, Cox's Bazar.",
                'phone' => '01700-000001',
                'email' => 'sa@coxsbazarmobilecenter.example',
                'vat_no' => 'BIN-000000005',
                'invoice_prefix' => 'SAM',
                'invoice_template' => 'classic',
                'footer_note' => 'Thank you for your business.',
                'terms' => 'Goods once sold are not returnable. Warranty as per brand policy.',
                'bank_info' => "Dutch-Bangla Bank Ltd. | A/C: 0000-000000-001 | Cox's Bazar Branch",
                'settings' => [
                    'display_name' => 'S.A Mobile World',
                    'tagline' => 'Mobile Phones & Accessories',
                ],
            ],
            [
                'name' => 'Bismillah Telecom',
                'code' => 'BS05',
                'type' => 'brand_shop',
                'logo' => 'images/branding/bismillah-telecom.svg',
                'primary_color' => '#0F766E',
                'secondary_color' => '#134E4A',
                'address' => "Main Road, Cox's Bazar.",
                'phone' => '01800-000002',
                'email' => 'bismillah@coxsbazarmobilecenter.example',
                'vat_no' => 'BIN-000000006',
                'invoice_prefix' => 'BSM',
                'invoice_template' => 'classic',
                'footer_note' => 'Thank you for your business.',
                'terms' => 'Goods once sold are not returnable. Warranty as per brand policy.',
                'bank_info' => "City Bank Ltd. | A/C: 0000-000000-002 | Cox's Bazar Branch",
                'settings' => [
                    'display_name' => 'Bismillah Telecom',
                    'tagline' => 'Mobile Sales & Service',
                ],
            ],
        ];
    }

    /**
     * Branding snapshot (same shape as Location::invoiceSnapshot()) for a template preview.
     *
     * @return array<string, mixed>
     */
    public static function previewSnapshot(string $template): array
    {
        if ($template === 'walton') {
            return [
                'id' => 0,
                'name' => 'Walton Plaza',
                'address' => "Main Road, Cox's Bazar.",
                'phone' => '01861-665566',
                'email' => 'walton@coxsbazarmobilecenter.example',
                'logo' => 'images/brands/walton.svg',
                'vat_no' => 'BIN-000000007',
                'template' => 'walton',
                'primary_color' => '#253289',
                'secondary_color' => '#E01A27',
                'footer_note' => 'Thank you for choosing Walton.',
                'terms' => 'Official Walton warranty applies as per warranty card. Keep this invoice for service.',
                'bank_info' => null,
                'settings' => [
                    'display_name' => 'Walton Plaza',
                    'tagline' => 'Authorized Distributor & Showroom',
                ],
            ];
        }

        $definition = collect(self::definitions())
            ->firstWhere('invoice_template', $template)
            ?? collect(self::definitions())->firstWhere('invoice_template', 'classic');

        return [
            'id' => 0,
            'name' => $definition['name'],
            'address' => $definition['address'],
            'phone' => $definition['phone'],
            'email' => $definition['email'],
            'logo' => $definition['logo'],
            'vat_no' => $definition['vat_no'],
            'template' => $template,
            'primary_color' => $definition['primary_color'],
            'secondary_color' => $definition['secondary_color'],
            'footer_note' => $definition['footer_note'],
            'terms' => $definition['terms'],
            'bank_info' => $definition['bank_info'],
            'settings' => $definition['settings'],
        ];
    }
}
