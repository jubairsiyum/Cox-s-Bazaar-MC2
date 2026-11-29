<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_transfers', function (Blueprint $table) {
            $table->foreignId('parent_transfer_id')
                ->nullable()
                ->after('is_request')
                ->constrained('stock_transfers')
                ->nullOnDelete();
        });

        Schema::table('stock_transfer_items', function (Blueprint $table) {
            $table->unsignedInteger('requested_quantity')->nullable()->after('quantity');
            $table->unsignedInteger('dispatched_quantity')->default(0)->after('requested_quantity');
            $table->unsignedInteger('received_quantity')->default(0)->after('dispatched_quantity');
        });

        DB::table('stock_transfer_items')
            ->whereNull('requested_quantity')
            ->update(['requested_quantity' => DB::raw('quantity')]);
    }

    public function down(): void
    {
        Schema::table('stock_transfer_items', function (Blueprint $table) {
            $table->dropColumn(['requested_quantity', 'dispatched_quantity', 'received_quantity']);
        });

        Schema::table('stock_transfers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('parent_transfer_id');
        });
    }
};
