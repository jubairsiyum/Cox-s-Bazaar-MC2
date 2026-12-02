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
        Schema::create('dsr_brand_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dsr_profile_id')->constrained()->restrictOnDelete();
            $table->foreignId('brand_id')->constrained()->restrictOnDelete();
            $table->date('assigned_from');
            $table->date('assigned_until')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['dsr_profile_id', 'active', 'brand_id']);
            $table->index(['brand_id', 'active']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('dsr_brand_assignments') && DB::table('dsr_brand_assignments')->exists()) {
            throw new RuntimeException('Brand assignment history exists. Use a forward migration instead of dropping representative brand assignments.');
        }

        Schema::dropIfExists('dsr_brand_assignments');
    }
};
