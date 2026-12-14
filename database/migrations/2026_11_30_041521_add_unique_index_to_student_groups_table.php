<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $duplicates = DB::table('student_groups')
            ->select('classroom_id', 'name', DB::raw('COUNT(*) as aggregate'))
            ->whereNotNull('classroom_id')
            ->groupBy('classroom_id', 'name')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicates as $duplicate) {
            $rows = DB::table('student_groups')
                ->where('classroom_id', $duplicate->classroom_id)
                ->where('name', $duplicate->name)
                ->orderBy('id')
                ->get();

            foreach ($rows->skip(1)->values() as $index => $row) {
                DB::table('student_groups')
                    ->where('id', $row->id)
                    ->update([
                        'name' => $row->name.' #'.($index + 2),
                        'updated_at' => now(),
                    ]);
            }
        }

        Schema::table('student_groups', function (Blueprint $table) {
            $table->unique(['classroom_id', 'name'], 'student_groups_classroom_name_unique');
        });
    }

    public function down(): void
    {
        Schema::table('student_groups', function (Blueprint $table) {
            $table->dropUnique('student_groups_classroom_name_unique');
        });
    }
};
