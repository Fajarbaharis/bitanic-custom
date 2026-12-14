<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add structured worksheet schema, teacher guide, individual/group submission mode,
     * and K3/KKTP competency tracking columns additively.
     */
    public function up(): void
    {
        Schema::table('module_practicums', function (Blueprint $table) {
            $table->string('submission_mode', 20)->default('individual')->after('activity_mode');
            $table->boolean('k3_gate_enabled')->default(true)->after('submission_mode');
            $table->jsonb('worksheet_schema')->nullable()->after('lks_questions');
            $table->jsonb('teacher_guide')->nullable()->after('worksheet_schema');
        });

        Schema::table('student_reports', function (Blueprint $table) {
            $table->foreignId('student_group_id')
                ->nullable()
                ->after('user_id')
                ->constrained('student_groups')
                ->nullOnDelete();
            $table->jsonb('safety_checked_items')->nullable()->after('lks_answers');
            $table->jsonb('log_entries')->nullable()->after('safety_checked_items');
            $table->jsonb('conclusion_data')->nullable()->after('log_entries');
            $table->jsonb('evidence_files')->nullable()->after('telemetry_snapshot');
            $table->boolean('k3_passed')->nullable()->after('final_grade');
            $table->string('competency_status', 32)->nullable()->after('k3_passed');

            $table->index(['module_id', 'student_group_id']);
        });

        Schema::table('student_report_attempts', function (Blueprint $table) {
            $table->foreignId('student_group_id')
                ->nullable()
                ->after('student_report_id')
                ->constrained('student_groups')
                ->nullOnDelete();
            $table->jsonb('safety_checked_items')->nullable()->after('lks_answers');
            $table->jsonb('log_entries')->nullable()->after('safety_checked_items');
            $table->jsonb('conclusion_data')->nullable()->after('log_entries');
            $table->jsonb('evidence_files')->nullable()->after('telemetry_snapshot');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_report_attempts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('student_group_id');
            $table->dropColumn([
                'safety_checked_items',
                'log_entries',
                'conclusion_data',
                'evidence_files',
            ]);
        });

        Schema::table('student_reports', function (Blueprint $table) {
            $table->dropIndex(['module_id', 'student_group_id']);
            $table->dropConstrainedForeignId('student_group_id');
            $table->dropColumn([
                'safety_checked_items',
                'log_entries',
                'conclusion_data',
                'evidence_files',
                'k3_passed',
                'competency_status',
            ]);
        });

        Schema::table('module_practicums', function (Blueprint $table) {
            $table->dropColumn([
                'submission_mode',
                'k3_gate_enabled',
                'worksheet_schema',
                'teacher_guide',
            ]);
        });
    }
};
