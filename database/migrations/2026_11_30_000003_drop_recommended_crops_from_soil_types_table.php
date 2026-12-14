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
        if (Schema::hasTable('soil_types') && Schema::hasColumn('soil_types', 'recommended_crops')) {
            Schema::table('soil_types', function (Blueprint $table) {
                $table->dropColumn('recommended_crops');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('soil_types') && ! Schema::hasColumn('soil_types', 'recommended_crops')) {
            Schema::table('soil_types', function (Blueprint $table) {
                $table->jsonb('recommended_crops')->nullable();
            });
        }
    }
};
