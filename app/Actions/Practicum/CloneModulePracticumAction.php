<?php

namespace App\Actions\Practicum;

use App\Models\ModulePracticum;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CloneModulePracticumAction
{
    /**
     * Clone a Global or Source Module into a School-Specific Custom Module.
     */
    public function execute(ModulePracticum $source, User $user, ?int $targetSchoolId = null): ModulePracticum
    {
        return DB::transaction(function () use ($source, $user, $targetSchoolId) {
            $isSuperuser = $user->isSuperuser();
            $schoolId = $isSuperuser ? ($targetSchoolId ?? $source->school_id) : $user->effectiveSchoolId();

            // Pick next meeting number for that school
            $maxMeeting = ModulePracticum::where('school_id', $schoolId)->max('meeting_number');
            if (! $maxMeeting) {
                $maxMeeting = ModulePracticum::where('is_global', true)->max('meeting_number') ?? 12;
            }
            $meetingNumber = $maxMeeting + 1;

            return ModulePracticum::create([
                'school_id' => $schoolId,
                'is_global' => false,
                'created_by' => $user->id,
                'meeting_number' => $meetingNumber,
                'title' => $source->title.' (Kustom)',
                'subtitle' => $source->subtitle,
                'duration_minutes' => $source->duration_minutes,
                'activity_mode' => $source->activity_mode,
                'submission_mode' => $source->submission_mode ?? 'individual',
                'k3_gate_enabled' => $source->k3_gate_enabled ?? true,
                'badge' => $source->badge,
                'capaian_pembelajaran' => $source->capaian_pembelajaran,
                'tujuan_pembelajaran' => $source->tujuan_pembelajaran,
                'alat_bahan' => $source->alat_bahan,
                'safety_checklist' => $source->safety_checklist,
                'theory_summary' => $source->theory_summary,
                'wiring_pinout' => $source->wiring_pinout,
                'steps' => $source->steps,
                'rubric' => $source->rubric,
                'lks_questions' => $source->lks_questions,
                'worksheet_schema' => $source->worksheet_schema,
                'teacher_guide' => $source->teacher_guide,
            ]);
        });
    }
}
