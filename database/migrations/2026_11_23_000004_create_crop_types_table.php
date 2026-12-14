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
        Schema::create('crop_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->nullable()->constrained('schools')->cascadeOnDelete();
            $table->boolean('is_global')->default(true)->index();
            $table->string('name');
            $table->string('scientific_name')->nullable();
            $table->string('category')->default('Hortikultura');
            $table->text('description')->nullable();
            $table->unsignedInteger('growing_days')->nullable();
            $table->decimal('optimal_ph_min', 4, 2)->default(6.00);
            $table->decimal('optimal_ph_max', 4, 2)->default(6.80);
            $table->decimal('optimal_ec_min', 8, 2)->default(1200.00);
            $table->decimal('optimal_ec_max', 8, 2)->default(2200.00);
            $table->decimal('optimal_temp_min', 5, 2)->default(22.00);
            $table->decimal('optimal_temp_max', 5, 2)->default(30.00);
            $table->decimal('optimal_moisture_min', 5, 2)->default(50.00);
            $table->decimal('optimal_moisture_max', 5, 2)->default(75.00);
            $table->decimal('optimal_n_min', 8, 2)->default(50.00);
            $table->decimal('optimal_n_max', 8, 2)->default(150.00);
            $table->decimal('optimal_p_min', 8, 2)->default(20.00);
            $table->decimal('optimal_p_max', 8, 2)->default(60.00);
            $table->decimal('optimal_k_min', 8, 2)->default(80.00);
            $table->decimal('optimal_k_max', 8, 2)->default(200.00);
            $table->timestamps();

            $table->index(['school_id', 'is_global']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('crop_types');
    }
};
