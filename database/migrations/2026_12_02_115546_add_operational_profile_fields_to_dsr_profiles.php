<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('dsr_profiles', 'territory')) {
            Schema::table('dsr_profiles', function (Blueprint $table): void {
                $table->string('territory', 150)->nullable()->after('custom_settlement_frequency');
                $table->date('joined_at')->nullable()->after('territory');
                $table->text('address')->nullable()->after('joined_at');
            });
        }

        if (! Schema::hasTable('dsr_settlement_items')) {
            Schema::create('dsr_settlement_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('dsr_settlement_id')->constrained()->cascadeOnDelete();
                $table->foreignId('unit_id')->constrained()->restrictOnDelete();
                $table->unsignedInteger('opening_quantity')->default(0);
                $table->unsignedInteger('received_quantity')->default(0);
                $table->unsignedInteger('sold_quantity')->default(0);
                $table->unsignedInteger('returned_quantity')->default(0);
                $table->unsignedInteger('customer_returned_quantity')->default(0);
                $table->unsignedInteger('damaged_quantity')->default(0);
                $table->integer('adjusted_quantity')->default(0);
                $table->unsignedInteger('expected_closing_quantity')->default(0);
                $table->unsignedInteger('physical_quantity')->nullable();
                $table->text('note')->nullable();
                $table->timestamps();
                $table->unique(['dsr_settlement_id', 'unit_id']);
            });
        }

        if (! Schema::hasColumn('dsr_settlements', 'cash_reported_value')) {
            Schema::table('dsr_settlements', function (Blueprint $table): void {
                $table->decimal('cash_reported_value', 12, 2)->nullable()->after('cash_held_value');
            });
        }

        if (! Schema::hasColumn('dsr_cash_deposits', 'account_transfer_id')) {
            Schema::table('dsr_cash_deposits', function (Blueprint $table): void {
                $table->foreignId('account_transfer_id')->nullable()->unique()->after('account_id')->constrained('account_transfers')->restrictOnDelete();
            });
        }

        if (! Schema::hasTable('dsr_cash_movements')) {
            Schema::create('dsr_cash_movements', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('dsr_profile_id')->constrained()->restrictOnDelete();
                $table->foreignId('customer_collection_id')->nullable()->constrained()->restrictOnDelete();
                $table->foreignId('dsr_cash_deposit_id')->nullable()->constrained()->restrictOnDelete();
                $table->string('type', 20);
                $table->decimal('amount', 12, 2);
                $table->dateTime('movement_date')->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('note')->nullable();
                $table->timestamps();
                $table->unique(['customer_collection_id', 'type']);
                $table->unique(['dsr_cash_deposit_id', 'type']);
                $table->index(['dsr_profile_id', 'movement_date']);
            });
        }

        $indexes = collect(Schema::getIndexes('dsr_retailers'))->pluck('name');
        if (! $indexes->contains('dsr_retailers_retailer_id_active_index')) {
            Schema::table('dsr_retailers', fn (Blueprint $table) => $table->index(['retailer_id', 'active']));
        }

        $duplicateActiveRetailerIds = DB::table('dsr_retailers')
            ->where('active', true)
            ->select('retailer_id')
            ->groupBy('retailer_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('retailer_id');

        foreach ($duplicateActiveRetailerIds as $retailerId) {
            $assignmentIds = DB::table('dsr_retailers')
                ->where('retailer_id', $retailerId)
                ->where('active', true)
                ->orderByDesc('id')
                ->pluck('id');
            $deactivatedIds = $assignmentIds->skip(1)->all();

            if ($deactivatedIds !== []) {
                DB::table('dsr_retailers')
                    ->whereIn('id', $deactivatedIds)
                    ->update(['active' => false, 'assigned_until' => today()->toDateString(), 'updated_at' => now()]);
            }
        }

        // Keep DSR assignment history while allowing reassignment: replace the
        // historical profile/retailer unique key with a regular lookup index.
        // Keep each MySQL DDL operation separate because InnoDB evaluates FK
        // support indexes before applying other operations in a combined ALTER.
        $indexes = collect(Schema::getIndexes('dsr_retailers'))->pluck('name');
        if (! $indexes->contains('dsr_retailers_dsr_profile_id_index')) {
            Schema::table('dsr_retailers', fn (Blueprint $table) => $table->index('dsr_profile_id'));
        }

        $indexes = collect(Schema::getIndexes('dsr_retailers'))->pluck('name');
        $foreignKeys = collect(Schema::getForeignKeys('dsr_retailers'))->pluck('name');
        if ($indexes->contains('dsr_retailers_dsr_profile_id_retailer_id_unique')) {
            if ($foreignKeys->contains('dsr_retailers_retailer_id_foreign')) {
                Schema::table('dsr_retailers', fn (Blueprint $table) => $table->dropForeign(['retailer_id']));
            }
            Schema::table('dsr_retailers', fn (Blueprint $table) => $table->dropUnique('dsr_retailers_dsr_profile_id_retailer_id_unique'));
        }

        $indexes = collect(Schema::getIndexes('dsr_retailers'))->pluck('name');
        if (! $indexes->contains('dsr_retailers_dsr_profile_id_retailer_id_index')) {
            Schema::table('dsr_retailers', fn (Blueprint $table) => $table->index(['dsr_profile_id', 'retailer_id']));
        }

        $foreignKeys = collect(Schema::getForeignKeys('dsr_retailers'))->pluck('name');
        if (! $foreignKeys->contains('dsr_retailers_retailer_id_foreign')) {
            Schema::table('dsr_retailers', fn (Blueprint $table) => $table->foreign('retailer_id')->references('id')->on('retailers')->restrictOnDelete());
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new RuntimeException(
            'This migration adds operational stock, settlement, cash custody, and assignment history. It is forward-only to protect posted records; use a corrective migration instead of rolling it back.'
        );
    }
};
