<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            $table->unsignedTinyInteger('media_slot')->nullable()->after('device_id');
            $table->index(['device_id', 'media_slot'], 'media_device_slot_idx');
        });

        Schema::table('activity_schedules', function (Blueprint $table): void {
            $table->unsignedTinyInteger('media_slot')->nullable()->after('device_id');
        });
    }

    public function down(): void
    {
        Schema::table('activity_schedules', function (Blueprint $table): void {
            $table->dropColumn('media_slot');
        });

        Schema::table('media', function (Blueprint $table): void {
            $table->dropIndex('media_device_slot_idx');
            $table->dropColumn('media_slot');
        });
    }
};
