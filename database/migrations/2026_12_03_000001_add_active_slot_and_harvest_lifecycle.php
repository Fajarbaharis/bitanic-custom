<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('devices', 'active_media_slot')) {
            Schema::table('devices', function (Blueprint $table): void {
                $table->unsignedTinyInteger('active_media_slot')->nullable()->after('is_active');
            });
        }

        if (! Schema::hasColumn('media', 'status')) {
            Schema::table('media', function (Blueprint $table): void {
                $table->string('status', 20)->default('active')->after('media_slot');
                $table->timestamp('harvested_at')->nullable()->after('planted_at');
                $table->index(['school_id', 'status'], 'media_school_status_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('media', 'status')) {
            Schema::table('media', function (Blueprint $table): void {
                $table->dropIndex('media_school_status_idx');
                $table->dropColumn(['status', 'harvested_at']);
            });
        }

        if (Schema::hasColumn('devices', 'active_media_slot')) {
            Schema::table('devices', function (Blueprint $table): void {
                $table->dropColumn('active_media_slot');
            });
        }
    }
};
