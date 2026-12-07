<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stock_transfers')) {
            Schema::table('stock_transfers', function (Blueprint $table): void {
                $table->index(['is_request', 'parent_transfer_id', 'status'], 'stock_transfers_req_parent_status_idx');
                $table->index(['parent_transfer_id', 'status'], 'stock_transfers_parent_status_idx');
            });
        }

        if (Schema::hasTable('account_transactions')) {
            Schema::table('account_transactions', function (Blueprint $table): void {
                $table->index(['location_id', 'status', 'transaction_date'], 'account_transactions_loc_status_date_idx');
            });
        }

        if (Schema::hasTable('product_requests')) {
            Schema::table('product_requests', function (Blueprint $table): void {
                $table->index(['location_id', 'status', 'delivery_status'], 'product_requests_loc_status_delivery_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('stock_transfers')) {
            Schema::table('stock_transfers', function (Blueprint $table): void {
                $table->dropIndex('stock_transfers_req_parent_status_idx');
                $table->dropIndex('stock_transfers_parent_status_idx');
            });
        }

        if (Schema::hasTable('account_transactions')) {
            Schema::table('account_transactions', function (Blueprint $table): void {
                $table->dropIndex('account_transactions_loc_status_date_idx');
            });
        }

        if (Schema::hasTable('product_requests')) {
            Schema::table('product_requests', function (Blueprint $table): void {
                $table->dropIndex('product_requests_loc_status_delivery_idx');
            });
        }
    }
};
