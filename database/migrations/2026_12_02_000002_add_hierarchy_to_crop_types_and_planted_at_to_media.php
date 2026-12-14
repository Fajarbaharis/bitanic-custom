<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crop_types', function (Blueprint $table) {
            if (! Schema::hasColumn('crop_types', 'parent_id')) {
                $table->foreignId('parent_id')
                    ->nullable()
                    ->after('id')
                    ->constrained('crop_types')
                    ->nullOnDelete();
                $table->index(['parent_id', 'is_global'], 'crop_types_parent_global_idx');
            }
        });

        Schema::table('media', function (Blueprint $table) {
            if (! Schema::hasColumn('media', 'planted_at')) {
                $table->date('planted_at')->nullable()->after('media_slot');
            }
        });
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table) {
            if (Schema::hasColumn('media', 'planted_at')) {
                $table->dropColumn('planted_at');
            }
        });

        Schema::table('crop_types', function (Blueprint $table) {
            if (Schema::hasColumn('crop_types', 'parent_id')) {
                $table->dropIndex('crop_types_parent_global_idx');
                $table->dropConstrainedForeignId('parent_id');
            }
        });
    }
};
