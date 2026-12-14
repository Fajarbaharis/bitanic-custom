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
        if (Schema::hasTable('soil_types') && ! Schema::hasColumn('soil_types', 'photo_path')) {
            Schema::table('soil_types', function (Blueprint $table) {
                $table->string('photo_path')->nullable()->after('description');
            });
        }

        if (Schema::hasTable('crop_types') && ! Schema::hasColumn('crop_types', 'photo_path')) {
            Schema::table('crop_types', function (Blueprint $table) {
                $table->string('photo_path')->nullable()->after('description');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('soil_types') && Schema::hasColumn('soil_types', 'photo_path')) {
            Schema::table('soil_types', function (Blueprint $table) {
                $table->dropColumn('photo_path');
            });
        }

        if (Schema::hasTable('crop_types') && Schema::hasColumn('crop_types', 'photo_path')) {
            Schema::table('crop_types', function (Blueprint $table) {
                $table->dropColumn('photo_path');
            });
        }
    }
};
