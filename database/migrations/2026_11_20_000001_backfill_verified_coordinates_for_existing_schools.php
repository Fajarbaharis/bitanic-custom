<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Backfills coordinate_verified_at for existing schools that already have latitude and longitude.
     */
    public function up(): void
    {
        DB::table('schools')
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->whereNull('coordinate_verified_at')
            ->update([
                'coordinate_verified_at' => now(),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // No-op rollback to avoid clearing legitimate verifications
    }
};
