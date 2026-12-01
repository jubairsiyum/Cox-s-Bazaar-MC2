<?php

use App\Enums\ProductUnitStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * One row per physical unit (phone, accessory...). Every unit is identified
     * by its IMEI 1 and/or IMEI 2. Existing stock quantities are carried over
     * as pending units so the ledger and the unit count always agree.
     */
    public function up(): void
    {
        Schema::create('product_units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('purchase_order_item_id')->nullable()->constrained('purchase_order_items')->nullOnDelete();
            $table->string('status', 20)->default(ProductUnitStatus::PendingImei->value);
            $table->string('imei_1', 30)->nullable()->unique();
            $table->string('imei_2', 30)->nullable()->unique();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['product_id', 'location_id', 'status']);
        });

        $now = now();

        $balances = DB::table('stock_movements')
            ->join('units', 'units.id', '=', 'stock_movements.unit_id')
            ->whereNotNull('units.product_id')
            ->whereNull('units.deleted_at')
            ->groupBy('units.product_id', 'units.created_by', 'stock_movements.location_id')
            ->selectRaw('units.product_id, units.created_by, stock_movements.location_id, COALESCE(SUM(stock_movements.quantity), 0) as balance')
            ->get();

        foreach ($balances as $balance) {
            $count = (int) $balance->balance;

            if ($count < 1) {
                continue;
            }

            $rows = [];

            for ($i = 0; $i < $count; $i++) {
                $rows[] = [
                    'product_id' => $balance->product_id,
                    'location_id' => $balance->location_id,
                    'status' => ProductUnitStatus::PendingImei->value,
                    'created_by' => $balance->created_by,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('product_units')->insert($chunk);
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('product_units');
    }
};
