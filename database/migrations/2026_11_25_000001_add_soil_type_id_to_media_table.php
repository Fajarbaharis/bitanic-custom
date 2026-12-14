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
        if (! Schema::hasColumn('media', 'soil_type_id')) {
            Schema::table('media', function (Blueprint $table) {
                $table->foreignId('soil_type_id')
                    ->nullable()
                    ->after('device_id')
                    ->constrained('soil_types')
                    ->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('media', 'soil_type_id')) {
            Schema::table('media', function (Blueprint $table) {
                $table->dropConstrainedForeignId('soil_type_id');
            });
        }
    }
};
