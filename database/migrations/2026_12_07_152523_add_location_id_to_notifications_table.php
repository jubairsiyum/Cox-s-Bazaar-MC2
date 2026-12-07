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
        Schema::table('notifications', function (Blueprint $table): void {
            $table->unsignedBigInteger('location_id')->nullable()->after('data');
            $table->index(
                ['notifiable_type', 'notifiable_id', 'read_at', 'location_id'],
                'notifications_notifiable_read_location_idx'
            );
        });

        DB::table('notifications')
            ->select(['id', 'data'])
            ->orderBy('id')
            ->chunk(500, function ($rows): void {
                foreach ($rows as $row) {
                    $decoded = json_decode((string) $row->data, true);
                    if (is_array($decoded) && isset($decoded['location_id']) && is_numeric($decoded['location_id'])) {
                        DB::table('notifications')
                            ->where('id', $row->id)
                            ->update(['location_id' => (int) $decoded['location_id']]);
                    }
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table): void {
            $table->dropIndex('notifications_notifiable_read_location_idx');
            $table->dropColumn('location_id');
        });
    }
};
