<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::table('retailers')
            ->whereNotExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('dsr_retailers')
                    ->whereColumn('dsr_retailers.retailer_id', 'retailers.id');
            })
            ->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Unassigned auto-generated retailer rows cannot be safely reconstructed.
    }
};
