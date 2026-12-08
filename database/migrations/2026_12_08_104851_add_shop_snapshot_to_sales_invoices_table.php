<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->json('shop_snapshot')->nullable()->after('location_id');
        });

        // Backfill existing invoices once so every document renders from a snapshot.
        $locations = DB::table('locations')->get()->keyBy('id');

        DB::table('sales_invoices')
            ->whereNull('shop_snapshot')
            ->orderBy('id')
            ->select('id', 'location_id')
            ->chunkById(500, function ($invoices) use ($locations): void {
                foreach ($invoices as $invoice) {
                    $shop = $locations->get($invoice->location_id);

                    if ($shop === null) {
                        continue;
                    }

                    DB::table('sales_invoices')->where('id', $invoice->id)->update([
                        'shop_snapshot' => json_encode([
                            'id' => (int) $shop->id,
                            'name' => $shop->name,
                            'address' => $shop->address,
                            'phone' => $shop->phone,
                            'email' => $shop->email,
                            'logo' => $shop->logo,
                            'vat_no' => $shop->vat_no,
                            'template' => $shop->invoice_template ?: 'classic',
                            'primary_color' => $shop->primary_color,
                            'secondary_color' => $shop->secondary_color,
                            'footer_note' => $shop->footer_note,
                            'terms' => $shop->terms,
                            'bank_info' => $shop->bank_info,
                            'settings' => $shop->settings !== null ? json_decode($shop->settings, true) : [],
                        ], JSON_UNESCAPED_UNICODE),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropColumn('shop_snapshot');
        });
    }
};
