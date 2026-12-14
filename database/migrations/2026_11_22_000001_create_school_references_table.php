<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations for national school reference directory.
     */
    public function up(): void
    {
        Schema::create('school_references', function (Blueprint $table) {
            $table->id();
            $table->string('npsn', 20)->unique()->index();
            $table->string('name', 255)->index();
            $table->string('normalized_name', 255)->index();
            $table->string('level', 20)->default('SMK')->index();
            $table->string('status', 20)->default('Negeri')->index();
            $table->string('province_name', 100)->index();
            $table->string('regency_name', 100)->index();
            $table->string('district_name', 100)->nullable();
            $table->text('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 11, 7)->nullable();
            $table->string('source', 50)->default('dapodik_kemendikbud');
            $table->timestamps();

            $table->index(['province_name', 'regency_name'], 'school_ref_region_idx');
            $table->index(['latitude', 'longitude'], 'school_ref_coords_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('school_references');
    }
};
