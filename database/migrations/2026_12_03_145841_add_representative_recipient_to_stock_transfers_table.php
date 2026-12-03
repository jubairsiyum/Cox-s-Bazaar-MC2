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
        Schema::table('stock_transfers', function (Blueprint $table): void {
            $table->foreignId('to_dsr_profile_id')
                ->nullable()
                ->after('to_location_id')
                ->constrained('dsr_profiles')
                ->nullOnDelete();
        });

        Schema::table('stock_transfers', function (Blueprint $table): void {
            $table->foreignId('to_location_id')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('stock_transfers', function (Blueprint $table): void {
            $table->dropForeign(['to_dsr_profile_id']);
            $table->dropColumn('to_dsr_profile_id');
        });

        Schema::table('stock_transfers', function (Blueprint $table): void {
            $table->foreignId('to_location_id')->nullable(false)->change();
        });
    }
};
