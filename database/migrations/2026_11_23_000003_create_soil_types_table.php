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
        Schema::create('soil_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->nullable()->constrained('schools')->cascadeOnDelete();
            $table->boolean('is_global')->default(true)->index();
            $table->string('name');
            $table->string('code')->nullable();
            $table->text('description')->nullable();
            $table->text('characteristics')->nullable();
            $table->decimal('ideal_ph_min', 4, 2)->default(5.50);
            $table->decimal('ideal_ph_max', 4, 2)->default(7.00);
            $table->decimal('ideal_ec_min', 8, 2)->default(1000.00);
            $table->decimal('ideal_ec_max', 8, 2)->default(2500.00);
            $table->decimal('ideal_moisture_min', 5, 2)->default(40.00);
            $table->decimal('ideal_moisture_max', 5, 2)->default(70.00);
            $table->jsonb('recommended_crops')->nullable();
            $table->timestamps();

            $table->index(['school_id', 'is_global']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('soil_types');
    }
};
