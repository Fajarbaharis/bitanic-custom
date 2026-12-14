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
        Schema::table('module_practicums', function (Blueprint $table) {
            $table->string('activity_mode', 120)->nullable()->after('duration_minutes');
            $table->jsonb('safety_checklist')->nullable()->after('alat_bahan');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('module_practicums', function (Blueprint $table) {
            $table->dropColumn(['activity_mode', 'safety_checklist']);
        });
    }
};
