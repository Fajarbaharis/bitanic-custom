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
        Schema::table('module_practicums', function (Blueprint $table) {
            $table->foreignId('school_id')
                ->nullable()
                ->after('id')
                ->constrained('schools')
                ->cascadeOnDelete();

            $table->boolean('is_global')
                ->default(true)
                ->after('school_id')
                ->index();

            $table->foreignId('created_by')
                ->nullable()
                ->after('is_global')
                ->constrained('users')
                ->nullOnDelete();

            $table->dropUnique(['meeting_number']);
            $table->index(['school_id', 'meeting_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('module_practicums', function (Blueprint $table) {
            $table->dropIndex(['school_id', 'meeting_number']);
            $table->unique(['meeting_number']);

            $table->dropForeign(['created_by']);
            $table->dropForeign(['school_id']);
            $table->dropColumn(['created_by', 'is_global', 'school_id']);
        });
    }
};
