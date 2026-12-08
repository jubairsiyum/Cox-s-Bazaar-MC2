<?php

declare(strict_types=1);

use App\Enums\ProductUnitStatus;
use App\Models\Location;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * All stock in the business starts at and belongs to the Main Warehouse (no separate central pool).
     * Move any legacy rows with NULL location_id onto the Main Warehouse.
     */
    public function up(): void
    {
        $mainWarehouseId = Location::mainWarehouse()?->id;

        if ($mainWarehouseId === null) {
            return;
        }

        DB::transaction(function () use ($mainWarehouseId): void {
            DB::table('products')
                ->whereNull('location_id')
                ->update(['location_id' => $mainWarehouseId]);

            DB::table('stock_movements')
                ->whereNull('location_id')
                ->update(['location_id' => $mainWarehouseId]);

            DB::table('product_units')
                ->whereNull('location_id')
                ->where('status', '!=', ProductUnitStatus::InTransit->value)
                ->update(['location_id' => $mainWarehouseId]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Data backfill into Main Warehouse is intentionally irreversible.
    }
};
