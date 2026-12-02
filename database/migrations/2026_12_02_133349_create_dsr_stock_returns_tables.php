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
        Schema::create('dsr_stock_returns', function (Blueprint $table): void {
            $table->id();
            $table->string('return_no', 64)->unique();
            $table->uuid('submission_key')->unique();
            $table->foreignId('dsr_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('location_id')->constrained('locations')->restrictOnDelete();
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('requested_at');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('rejected_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['dsr_profile_id', 'status', 'requested_at']);
        });

        Schema::create('dsr_stock_return_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dsr_stock_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('approved_quantity')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->index(['dsr_stock_return_id', 'unit_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('dsr_stock_returns') && DB::table('dsr_stock_returns')->exists()) {
            throw new RuntimeException('Stock return history exists. Use a forward migration instead of dropping it.');
        }

        Schema::dropIfExists('dsr_stock_return_items');
        Schema::dropIfExists('dsr_stock_returns');
    }
};
