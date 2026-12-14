<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add composite indexes on audit_logs to keep filtered queries and retention archival fast.
     */
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->index('created_at', 'idx_audit_logs_created_at');
            $table->index(['actor_role', 'created_at'], 'idx_audit_logs_role_created_at');
            $table->index(['action', 'created_at'], 'idx_audit_logs_action_created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex('idx_audit_logs_action_created_at');
            $table->dropIndex('idx_audit_logs_role_created_at');
            $table->dropIndex('idx_audit_logs_created_at');
        });
    }
};
