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
        Schema::table('locations', function (Blueprint $table) {
            $table->string('logo')->nullable()->after('phone');
            $table->string('primary_color', 9)->nullable()->after('logo');
            $table->string('secondary_color', 9)->nullable()->after('primary_color');
            $table->string('email')->nullable()->after('secondary_color');
            $table->string('vat_no', 50)->nullable()->after('email');
            $table->string('invoice_prefix', 20)->nullable()->unique()->after('vat_no');
            $table->string('invoice_template', 40)->nullable()->after('invoice_prefix');
            $table->text('footer_note')->nullable()->after('invoice_template');
            $table->text('terms')->nullable()->after('footer_note');
            $table->text('bank_info')->nullable()->after('terms');
            $table->json('settings')->nullable()->after('bank_info');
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
