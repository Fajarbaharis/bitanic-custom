<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            if (! Schema::hasColumn('media', 'crop_type_id')) {
                $table->foreignId('crop_type_id')
                    ->nullable()
                    ->after('soil_type_id')
                    ->constrained('crop_types')
                    ->nullOnDelete();
                $table->index(['school_id', 'crop_type_id'], 'media_school_crop_type_idx');
            }
        });

        Schema::table('telemetry_readings', function (Blueprint $table): void {
            if (! Schema::hasColumn('telemetry_readings', 'media_slot')) {
                $table->unsignedTinyInteger('media_slot')
                    ->nullable()
                    ->after('device_id');
            }

            if (! Schema::hasColumn('telemetry_readings', 'media_id')) {
                $table->foreignId('media_id')
                    ->nullable()
                    ->after('media_slot')
                    ->constrained('media')
                    ->nullOnDelete();
            }

            $table->index(['device_id', 'media_slot', 'recorded_at'], 'telemetry_device_slot_recorded_idx');
            $table->index(['media_id', 'recorded_at'], 'telemetry_media_recorded_idx');
        });
    }

    public function down(): void
    {
        Schema::table('telemetry_readings', function (Blueprint $table): void {
            $table->dropIndex('telemetry_media_recorded_idx');
            $table->dropIndex('telemetry_device_slot_recorded_idx');

            if (Schema::hasColumn('telemetry_readings', 'media_id')) {
                $table->dropConstrainedForeignId('media_id');
            }

            if (Schema::hasColumn('telemetry_readings', 'media_slot')) {
                $table->dropColumn('media_slot');
            }
        });

        Schema::table('media', function (Blueprint $table): void {
            if (Schema::hasColumn('media', 'crop_type_id')) {
                $table->dropIndex('media_school_crop_type_idx');
                $table->dropConstrainedForeignId('crop_type_id');
            }
        });
    }
};
