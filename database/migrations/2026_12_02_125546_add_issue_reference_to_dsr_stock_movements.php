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
        Schema::table('dsr_stock_movements', function (Blueprint $table): void {
            $table->string('issue_reference', 64)->nullable()->index()->after('submission_key');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dsr_stock_movements', function (Blueprint $table): void {
            $table->dropIndex(['issue_reference']);
            $table->dropColumn('issue_reference');
        });
    }
};
