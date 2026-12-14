<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('devices', 'kiosk_token')) {
            Schema::table('devices', function (Blueprint $table): void {
                $table->string('kiosk_token', 64)->nullable()->unique()->after('active_media_slot');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('devices', 'kiosk_token')) {
            Schema::table('devices', function (Blueprint $table): void {
                $table->dropUnique(['kiosk_token']);
                $table->dropColumn('kiosk_token');
            });
        }
    }
};
