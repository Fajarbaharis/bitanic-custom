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
        Schema::dropIfExists('raw_data_logs');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::create('raw_data_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('device_id')->nullable()->constrained('devices')->nullOnDelete();
            $table->string('kit_code', 32);
            $table->text('packet_hex');
            $table->string('protocol', 64)->default('Modbus RS485 RTU');
            $table->string('level', 16)->default('INFO');
            $table->jsonb('parsed_payload')->nullable();
            $table->timestampTz('recorded_at')->useCurrent();
            $table->timestamps();

            $table->index(['kit_code', 'recorded_at']);
            $table->index('level');
        });
    }
};
