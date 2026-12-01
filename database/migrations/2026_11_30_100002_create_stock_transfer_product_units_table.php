<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Records exactly which IMEI-identified units a transfer line carries.
     */
    public function up(): void
    {
        Schema::create('stock_transfer_product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_item_id')->constrained('stock_transfer_items')->cascadeOnDelete();
            $table->foreignId('product_unit_id')->constrained('product_units')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['stock_transfer_item_id', 'product_unit_id'], 'stock_transfer_unit_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('stock_transfer_product_units');
    }
};
