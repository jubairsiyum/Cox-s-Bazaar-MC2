<?php

declare(strict_types=1);

use App\Services\DashboardMetricsService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add per-branch invoice template, logo, and print branding settings to locations.
     */
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->string('invoice_template', 60)->default('default')->after('note');
            $table->string('invoice_logo', 255)->nullable()->after('invoice_template');
            $table->json('invoice_settings')->nullable()->after('invoice_logo');
        });

        if (DB::table('locations')->count() === 0) {
            return;
        }

        $defaultsByCode = [
            'WH01' => [
                'invoice_template' => 'cmc2_warehouse',
                'address' => "A/5 Bilkis Shopping Complex, Laldhighir Par Main Road, Cox's Bazar.",
                'phone' => '01861-665566, 01849-838888',
                'invoice_settings' => [
                    'paper_size' => 'a4',
                    'accent_color' => '#1e3a8a',
                    'tagline' => 'Distributor of Smart Mobile',
                    'sr_mobiles' => '01812-403169, 01812-403170, 01812-403171',
                    'header_bismillah' => false,
                    'signature_for' => "For Cox's Bazar Mobile Center-2",
                ],
            ],
            'BS01' => [
                'invoice_template' => 'realme_store',
                'address' => "M. Rahman City Center (Under One Bank), Main Road, Cox's Bazar.",
                'phone' => '01861-66 55 66',
                'invoice_settings' => [
                    'paper_size' => 'a4',
                    'accent_color' => '#eab308',
                    'tagline' => 'Sales & Service Center',
                    'header_bismillah' => true,
                    'signature_for' => 'For, REALME STORE',
                ],
            ],
            'BS02' => [
                'invoice_template' => 'tecno_store',
                'address' => "M. Rahman City Center (Under One Bank), Main Road, Cox's Bazar.",
                'phone' => '01861-66 55 66',
                'invoice_settings' => [
                    'paper_size' => 'a4',
                    'accent_color' => '#0f3b8c',
                    'tagline' => 'Mobile Sales Center',
                    'header_bismillah' => true,
                    'signature_for' => 'For, TECNO STORE',
                ],
            ],
            'BS03' => [
                'invoice_template' => 'oppo_brandshop',
                'address' => "Laldhighir Par, Main Road, Cox's Bazar.",
                'phone' => '01521-219522',
                'invoice_settings' => [
                    'paper_size' => 'a4',
                    'accent_color' => '#046a38',
                    'tagline' => 'BRANDSHOP',
                    'header_bismillah' => false,
                    'signature_for' => 'For- oppo BRANDSHOP',
                ],
            ],
            'BS04' => [
                'invoice_template' => 'custom',
                'address' => null,
                'phone' => null,
                'invoice_settings' => [
                    'paper_size' => 'a4',
                    'accent_color' => '#0f766e',
                    'tagline' => 'Authorized Smartphone & Accessories Showroom',
                    'header_bismillah' => true,
                    'signature_for' => 'For, S.A Mobile World',
                ],
            ],
            'BS05' => [
                'invoice_template' => 'custom',
                'address' => null,
                'phone' => null,
                'invoice_settings' => [
                    'paper_size' => 'a4',
                    'accent_color' => '#4338ca',
                    'tagline' => 'Mobile Sales & Distribution Point',
                    'header_bismillah' => true,
                    'signature_for' => 'For, Bismillah Telecom',
                ],
            ],
        ];

        $now = now();

        foreach ($defaultsByCode as $code => $config) {
            $location = DB::table('locations')->where('code', $code)->first();
            if ($location === null) {
                continue;
            }

            $update = [
                'invoice_template' => $config['invoice_template'],
                'invoice_settings' => json_encode($config['invoice_settings']),
                'updated_at' => $now,
            ];

            if (($location->address === null || trim((string) $location->address) === '') && $config['address'] !== null) {
                $update['address'] = $config['address'];
            }

            if (($location->phone === null || trim((string) $location->phone) === '') && $config['phone'] !== null) {
                $update['phone'] = $config['phone'];
            }

            DB::table('locations')->where('id', $location->id)->update($update);
        }

        DashboardMetricsService::flushCache();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->dropColumn(['invoice_template', 'invoice_logo', 'invoice_settings']);
        });
    }
};
