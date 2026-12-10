<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dsr_cash_deposits', function (Blueprint $table): void {
            $table->decimal('cash_portion', 12, 2)->default(0)->after('amount');
            $table->decimal('due_portion', 12, 2)->default(0)->after('cash_portion');
        });
    }

    public function down(): void
    {
        Schema::table('dsr_cash_deposits', function (Blueprint $table): void {
            $table->dropColumn(['cash_portion', 'due_portion']);
        });
    }
};
