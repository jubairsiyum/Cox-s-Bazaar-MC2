<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Shops" in this app are the `locations` rows (warehouse + brand shops).
 * `address` and `phone` already exist there and are reused.
 */
return new class extends Migration
{
    public function up(): void
    {
        // The production schema was partially updated before this migration was
        // recorded, so add only the columns that are still missing.
        Schema::table('locations', function (Blueprint $table) {
            if (! Schema::hasColumn('locations', 'logo')) {
                $table->string('logo')->nullable()->after('phone');
            }
            if (! Schema::hasColumn('locations', 'primary_color')) {
                $table->string('primary_color', 9)->nullable()->after('logo');
            }
            if (! Schema::hasColumn('locations', 'secondary_color')) {
                $table->string('secondary_color', 9)->nullable()->after('primary_color');
            }
            if (! Schema::hasColumn('locations', 'email')) {
                $table->string('email')->nullable()->after('secondary_color');
            }
            if (! Schema::hasColumn('locations', 'vat_no')) {
                $table->string('vat_no', 50)->nullable()->after('email');
            }
            if (! Schema::hasColumn('locations', 'invoice_prefix')) {
                $table->string('invoice_prefix', 20)->nullable()->unique()->after('vat_no');
            }
            if (! Schema::hasColumn('locations', 'invoice_template')) {
                $table->string('invoice_template', 40)->nullable()->after('invoice_prefix');
            }
            if (! Schema::hasColumn('locations', 'footer_note')) {
                $table->text('footer_note')->nullable()->after('invoice_template');
            }
            if (! Schema::hasColumn('locations', 'terms')) {
                $table->text('terms')->nullable()->after('footer_note');
            }
            if (! Schema::hasColumn('locations', 'bank_info')) {
                $table->text('bank_info')->nullable()->after('terms');
            }
            if (! Schema::hasColumn('locations', 'settings')) {
                $table->json('settings')->nullable()->after('bank_info');
            }
        });
    }

    public function down(): void
    {
        Schema::table('locations', function (Blueprint $table) {
            $table->dropUnique(['invoice_prefix']);
            $table->dropColumn([
                'logo',
                'primary_color',
                'secondary_color',
                'email',
                'vat_no',
                'invoice_prefix',
                'invoice_template',
                'footer_note',
                'terms',
                'bank_info',
                'settings',
            ]);
        });
    }
};
