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
        Schema::create('serial_debug_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
            $table->foreignId('device_id')->nullable()->constrained('devices')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('device_code', 64);
            $table->string('direction', 8)->default('RX'); // TX | RX
            $table->string('provenance', 24)->default('simulation'); // simulation | hardware
            $table->string('protocol', 64)->default('Modbus RS485 RTU');
            $table->unsignedSmallInteger('slave_id')->default(1);
            $table->string('function_code', 8)->default('03');
            $table->text('raw_hex')->nullable();
            $table->string('crc_expected', 8)->nullable();
            $table->string('crc_actual', 8)->nullable();
            $table->boolean('crc_valid')->default(true);
            $table->string('status', 24)->default('OK'); // OK | CRC_ERROR | TIMEOUT | INVALID_FRAME
            $table->string('scenario', 32)->nullable(); // normal | anomaly | crc_error | timeout | manual_decode | hardware_ingest
            $table->jsonb('decoded_registers')->nullable();
            $table->timestampTz('recorded_at')->useCurrent();
            $table->timestamps();

            $table->index(['school_id', 'recorded_at']);
            $table->index(['device_id', 'recorded_at']);
            $table->index(['school_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('serial_debug_logs');
    }
};
