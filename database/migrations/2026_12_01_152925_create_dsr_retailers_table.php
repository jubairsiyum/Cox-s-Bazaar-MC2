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
        Schema::create('dsr_retailers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dsr_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->date('assigned_from');
            $table->date('assigned_until')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['dsr_profile_id', 'customer_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('dsr_retailers');
    }
};
