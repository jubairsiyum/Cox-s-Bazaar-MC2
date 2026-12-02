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
        $duplicateRetailerIds = DB::table('dsr_retailers')
            ->where('active', true)
            ->select('retailer_id')
            ->groupBy('retailer_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('retailer_id');

        foreach ($duplicateRetailerIds as $retailerId) {
            $assignmentIds = DB::table('dsr_retailers')
                ->where('retailer_id', $retailerId)
                ->where('active', true)
                ->orderByDesc('id')
                ->pluck('id');
            $closedAssignmentIds = $assignmentIds->skip(1)->all();

            if ($closedAssignmentIds !== []) {
                DB::table('dsr_retailers')->whereIn('id', $closedAssignmentIds)->update([
                    'active' => false,
                    'assigned_until' => today()->toDateString(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Historical assignment closures are retained and cannot be safely
        // reopened automatically without risking historical ownership.
    }
};
