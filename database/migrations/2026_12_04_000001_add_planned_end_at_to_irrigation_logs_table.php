<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('irrigation_logs', 'planned_end_at')) {
            Schema::table('irrigation_logs', function (Blueprint $table): void {
                $table->timestamp('planned_end_at')->nullable()->after('started_at');
                $table->index(['device_id', 'ended_at', 'planned_end_at'], 'irrig_logs_open_sessions_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('irrigation_logs', 'planned_end_at')) {
            Schema::table('irrigation_logs', function (Blueprint $table): void {
                $table->dropIndex('irrig_logs_open_sessions_idx');
                $table->dropColumn('planned_end_at');
            });
        }
    }
};
