<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('media_recipes')) {
            Schema::create('media_recipes', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('school_id')
                    ->constrained('schools')
                    ->cascadeOnDelete();
                $table->string('name');
                $table->foreignId('soil_type_id')
                    ->nullable()
                    ->constrained('soil_types')
                    ->nullOnDelete();
                $table->foreignId('crop_type_id')
                    ->nullable()
                    ->constrained('crop_types')
                    ->nullOnDelete();
                $table->json('plants')->nullable();
                $table->foreignId('created_by')
                    ->nullable()
                    ->constrained('users')
                    ->nullOnDelete();
                $table->timestamps();

                $table->index(['school_id', 'created_at'], 'media_recipes_school_created_idx');
            });
        }

        Schema::table('media', function (Blueprint $table): void {
            if (! Schema::hasColumn('media', 'recipe_id')) {
                $table->foreignId('recipe_id')
                    ->nullable()
                    ->after('school_id')
                    ->constrained('media_recipes')
                    ->nullOnDelete();
                $table->index(['school_id', 'recipe_id'], 'media_school_recipe_idx');
            }
        });

        // Backfill existing active media rows into reusable Master Racikan templates
        if (Schema::hasTable('media') && Schema::hasTable('media_recipes')) {
            $existing = DB::table('media')
                ->whereNotNull('school_id')
                ->where('status', 'active')
                ->orderBy('id')
                ->get(['id', 'school_id', 'name', 'soil_type_id', 'crop_type_id', 'plants', 'uploaded_by', 'created_at', 'updated_at']);

            $recipeMap = [];
            foreach ($existing as $row) {
                $key = implode('|', [
                    (string) $row->school_id,
                    mb_strtolower(trim((string) $row->name), 'UTF-8'),
                    (string) ($row->soil_type_id ?? ''),
                    (string) ($row->crop_type_id ?? ''),
                ]);

                if (! isset($recipeMap[$key])) {
                    $recipeId = DB::table('media_recipes')->insertGetId([
                        'school_id' => $row->school_id,
                        'name' => $row->name,
                        'soil_type_id' => $row->soil_type_id,
                        'crop_type_id' => $row->crop_type_id,
                        'plants' => $row->plants,
                        'created_by' => $row->uploaded_by,
                        'created_at' => $row->created_at ?? now(),
                        'updated_at' => $row->updated_at ?? now(),
                    ]);
                    $recipeMap[$key] = $recipeId;
                }

                DB::table('media')
                    ->where('id', $row->id)
                    ->whereNull('recipe_id')
                    ->update(['recipe_id' => $recipeMap[$key]]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('media', function (Blueprint $table): void {
            if (Schema::hasColumn('media', 'recipe_id')) {
                $table->dropIndex('media_school_recipe_idx');
                $table->dropConstrainedForeignId('recipe_id');
            }
        });

        Schema::dropIfExists('media_recipes');
    }
};
