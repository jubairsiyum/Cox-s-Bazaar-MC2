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
        Schema::create('dsr_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dsr_profile_id')->constrained()->restrictOnDelete();
            $table->date('period_from');
            $table->date('period_to');
            $table->string('status', 20)->default('draft')->index();
            $table->decimal('issued_value', 12, 2)->default(0);
            $table->decimal('sold_value', 12, 2)->default(0);
            $table->decimal('collected_value', 12, 2)->default(0);
            $table->decimal('deposited_value', 12, 2)->default(0);
            $table->decimal('cash_held_value', 12, 2)->default(0);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
            $table->unique(['dsr_profile_id', 'period_from', 'period_to']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dsr_settlements');
    }
};
