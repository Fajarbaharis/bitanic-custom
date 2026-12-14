<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('devices', 'drawer_switch_modes')) {
            Schema::table('devices', function (Blueprint $table): void {
                $table->jsonb('drawer_switch_modes')->nullable()->after('relays_state');
            });
        }

        if (! Schema::hasTable('irrigation_schedules')) {
            Schema::create('irrigation_schedules', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
                $table->foreignId('device_id')->constrained('devices')->cascadeOnDelete();
                $table->unsignedTinyInteger('media_slot'); // 1, 2, or 3
                $table->string('name');
                $table->string('schedule_type', 20); // one_time, interval, daily_fixed
                $table->unsignedInteger('duration_seconds')->default(15);
                $table->timestamp('run_at')->nullable(); // one_time
                $table->unsignedSmallInteger('interval_hours')->nullable(); // interval
                $table->string('anchor_time', 5)->nullable(); // HH:MM for interval
                $table->jsonb('daily_times')->nullable(); // ["07:00", "17:00"] for daily_fixed
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_run_at')->nullable();
                $table->timestamp('next_run_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['school_id', 'device_id', 'is_active'], 'irrig_sched_school_dev_active_idx');
                $table->index(['is_active', 'next_run_at'], 'irrig_sched_due_idx');
            });
        }

        if (! Schema::hasTable('irrigation_logs')) {
            Schema::create('irrigation_logs', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('school_id')->constrained('schools')->cascadeOnDelete();
                $table->foreignId('device_id')->constrained('devices')->cascadeOnDelete();
                $table->unsignedTinyInteger('media_slot'); // 1, 2, or 3
                $table->foreignId('irrigation_schedule_id')->nullable()->constrained('irrigation_schedules')->nullOnDelete();
                $table->string('trigger_source', 20); // manual_web, schedule, hardware_panel
                $table->string('action', 20); // start, stop, blocked
                $table->unsignedInteger('duration_seconds')->nullable();
                $table->string('status', 30); // simulated, pending_ack, ack_confirmed, completed, blocked_manual
                $table->string('notes')->nullable();
                $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('started_at');
                $table->timestamp('ended_at')->nullable();
                $table->timestamps();

                $table->index(['device_id', 'started_at'], 'irrig_logs_dev_started_idx');
                $table->index(['school_id', 'started_at'], 'irrig_logs_school_started_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('irrigation_logs');
        Schema::dropIfExists('irrigation_schedules');

        if (Schema::hasColumn('devices', 'drawer_switch_modes')) {
            Schema::table('devices', function (Blueprint $table): void {
                $table->dropColumn('drawer_switch_modes');
            });
        }
    }
};
