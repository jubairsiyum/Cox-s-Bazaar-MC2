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
        DB::table('customers')->orderBy('id')->each(function (object $customer): void {
            DB::table('retailers')->insertOrIgnore([
                'customer_id' => $customer->id,
                'retailer_code' => 'RTL-'.str_pad((string) $customer->id, 6, '0', STR_PAD_LEFT),
                'status' => $customer->status === 'active' ? 'active' : 'inactive',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        Schema::table('dsr_retailers', function (Blueprint $table): void {
            $table->foreignId('retailer_id')->nullable()->after('dsr_profile_id');
            $table->foreign('retailer_id')->references('id')->on('retailers')->restrictOnDelete();
        });

        DB::table('dsr_retailers')->orderBy('id')->each(function (object $assignment): void {
            $retailerId = DB::table('retailers')->where('customer_id', $assignment->customer_id)->value('id');

            if ($retailerId === null) {
                throw new RuntimeException("Unable to map DSR retailer assignment {$assignment->id} to a retailer.");
            }

            DB::table('dsr_retailers')->where('id', $assignment->id)->update(['retailer_id' => $retailerId]);
        });

        Schema::table('dsr_retailers', function (Blueprint $table): void {
            $table->foreignId('retailer_id')->nullable(false)->change();
        });

        Schema::table('dsr_retailers', function (Blueprint $table): void {
            $table->unique(['dsr_profile_id', 'retailer_id']);
            $table->dropUnique('dsr_retailers_dsr_profile_id_customer_id_unique');
            $table->dropForeign(['customer_id']);
            $table->dropColumn('customer_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('dsr_retailers', function (Blueprint $table): void {
            $table->foreignId('customer_id')->nullable();
        });
        DB::table('dsr_retailers')->orderBy('id')->each(function (object $assignment): void {
            $customerId = DB::table('retailers')->where('id', $assignment->retailer_id)->value('customer_id');

            DB::table('dsr_retailers')->where('id', $assignment->id)->update(['customer_id' => $customerId]);
        });
        Schema::table('dsr_retailers', function (Blueprint $table): void {
            $table->dropForeign(['retailer_id']);
            $table->dropColumn('retailer_id');
            $table->foreign('customer_id')->references('id')->on('customers')->restrictOnDelete();
            $table->unique(['dsr_profile_id', 'customer_id']);
        });
        Schema::dropIfExists('retailers');
    }
};
