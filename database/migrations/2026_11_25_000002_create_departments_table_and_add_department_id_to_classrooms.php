<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Buat Tabel Master Program Keahlian / Jurusan (departments)
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->nullable()->constrained('schools')->cascadeOnDelete();
            $table->string('code', 50)->index(); // Contoh: ATPH, ATP, APHP
            $table->string('name', 150); // Contoh: Agribisnis Tanaman Pangan & Hortikultura
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();

            $table->index(['school_id', 'is_active']);
            $table->unique(['school_id', 'code']);
        });

        // 2. Tambah foreign key department_id pada tabel classrooms
        Schema::table('classrooms', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('name')->constrained('departments')->nullOnDelete();
        });

        // 3. Backfill default department ATPH untuk sekolah aktif dan sinkronisasi kelas yang ada
        try {
            $schools = DB::table('schools')->get();
            foreach ($schools as $school) {
                $deptId = DB::table('departments')->insertGetId([
                    'school_id' => $school->id,
                    'code' => 'ATPH',
                    'name' => 'Agribisnis Tanaman Pangan & Hortikultura',
                    'description' => 'Program Keahlian Agribisnis Tanaman Pangan dan Hortikultura (ATPH 4.0)',
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                // Update kelas sekolah tersebut yang belum memiliki department_id
                DB::table('classrooms')
                    ->where('school_id', $school->id)
                    ->whereNull('department_id')
                    ->update(['department_id' => $deptId]);
            }
        } catch (Throwable $e) {
            // Ignore during empty baseline
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('classrooms', function (Blueprint $table) {
            $table->dropForeign(['department_id']);
            $table->dropColumn('department_id');
        });

        Schema::dropIfExists('departments');
    }
};
