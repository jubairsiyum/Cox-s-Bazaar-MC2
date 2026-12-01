<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Purchase lines may describe a product that is not in the catalog yet
     * (brand, model, storage, color). The catalog product is created when the
     * goods are received, so unit_id and product_id stay optional here.
     */
    public function up(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->foreignId('unit_id')->nullable()->change();
            $table->foreignId('product_id')->nullable()->after('unit_id')->constrained('products')->nullOnDelete();
            $table->foreignId('brand_id')->nullable()->after('product_id')->constrained('brands')->nullOnDelete();
            $table->string('brand_name', 100)->nullable()->after('brand_id');
            $table->string('model', 100)->nullable()->after('brand_name');
            $table->string('storage', 100)->nullable()->after('model');
            $table->string('color', 100)->nullable()->after('storage');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchase_order_items', function (Blueprint $table) {
            $table->dropForeign(['product_id']);
            $table->dropForeign(['brand_id']);
            $table->dropColumn(['product_id', 'brand_id', 'brand_name', 'model', 'storage', 'color']);
        });
    }
};
