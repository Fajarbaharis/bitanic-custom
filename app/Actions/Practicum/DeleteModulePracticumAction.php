<?php

namespace App\Actions\Practicum;

use App\Models\ModulePracticum;
use Illuminate\Validation\ValidationException;

class DeleteModulePracticumAction
{
    /**
     * Delete a Practicum Module with strict integrity checks.
     */
    public function execute(ModulePracticum $module): void
    {
        // Check if student reports exist
        $reportCount = $module->studentReports()->count();
        if ($reportCount > 0) {
            throw ValidationException::withMessages([
                'module' => "Modul ini tidak dapat dihapus karena sudah memiliki {$reportCount} laporan praktikum siswa yang tercatat.",
            ]);
        }

        // Check if active or upcoming activity schedules exist (past schedules are preserved via nullOnDelete)
        $now = now();
        $today = $now->toDateString();
        $currentTime = $now->format('H:i:s');

        $activeScheduleCount = $module->activitySchedules()
            ->where(function ($query) use ($today, $currentTime) {
                $query->whereDate('activity_date', '>', $today)
                    ->orWhere(function ($sub) use ($today, $currentTime) {
                        $sub->whereDate('activity_date', '=', $today)
                            ->where('end_time', '>=', $currentTime);
                    });
            })
            ->count();

        if ($activeScheduleCount > 0) {
            throw ValidationException::withMessages([
                'module' => "Modul ini tidak dapat dihapus karena masih terkait dengan {$activeScheduleCount} jadwal praktikum aktif atau terjadwal.",
            ]);
        }

        $module->delete();
    }
}
