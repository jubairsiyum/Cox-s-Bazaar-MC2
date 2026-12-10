<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dsr_due_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dsr_profile_id')->constrained('dsr_profiles')->cascadeOnDelete();
            $table->foreignId('dsr_cash_deposit_id')->nullable()->constrained('dsr_cash_deposits')->nullOnDelete();
            $table->string('type', 30);
            $table->decimal('amount', 12, 2);
            $table->timestamp('movement_date')->index();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['dsr_profile_id', 'movement_date']);
            $table->unique(['dsr_cash_deposit_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dsr_due_movements');
    }
};
