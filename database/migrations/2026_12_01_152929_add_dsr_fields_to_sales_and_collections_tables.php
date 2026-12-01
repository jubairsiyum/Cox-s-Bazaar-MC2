<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->foreignId('dsr_profile_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
            $table->string('sale_channel', 20)->default('warehouse')->after('dsr_profile_id')->index();
        });
        Schema::table('customer_collections', function (Blueprint $table) {
            $table->foreignId('dsr_profile_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
            $table->string('collection_source', 20)->default('office')->after('dsr_profile_id')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('customer_collections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dsr_profile_id');
            $table->dropColumn('collection_source');
        });
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dsr_profile_id');
            $table->dropColumn('sale_channel');
        });
    }
};
