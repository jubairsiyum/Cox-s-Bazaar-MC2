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
        Schema::table('dsr_stock_movements', function (Blueprint $table): void {
            $table->foreignId('location_id')->nullable()->after('unit_id')->constrained('locations')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dsr_stock_movements', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('location_id');
        });
    }
};
