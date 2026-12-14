<?php

namespace App\Actions\Practicum;

use App\Actions\Practicum\Concerns\NormalizesModulePayload;
use App\Models\ModulePracticum;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CreateModulePracticumAction
{
    use NormalizesModulePayload;

    /**
     * Create a new Practicum Module with proper tenancy and multi-item structure.
     */
    public function execute(User $creator, array $data): ModulePracticum
    {
        return DB::transaction(function () use ($creator, $data) {
            $isSuperuser = $creator->isSuperuser();

            // Resolve school_id and is_global
            if ($isSuperuser && isset($data['is_global']) && filter_var($data['is_global'], FILTER_VALIDATE_BOOLEAN)) {
                $schoolId = null;
                $isGlobal = true;
            } else {
                $schoolId = $isSuperuser ? ($data['school_id'] ?? null) : $creator->effectiveSchoolId();
                $isGlobal = false;
            }

            // Resolve meeting_number if not provided or empty
            $meetingNumber = ! empty($data['meeting_number']) ? (int) $data['meeting_number'] : null;
            if (! $meetingNumber) {
                $maxMeeting = ModulePracticum::where('school_id', $schoolId)->max('meeting_number');
                if (! $maxMeeting) {
                    $maxMeeting = (! $isGlobal && $schoolId && ! ModulePracticum::usesNationalModules((int) $schoolId))
                        ? 0
                        : (ModulePracticum::where('is_global', true)->max('meeting_number') ?? 12);
                }
                $meetingNumber = $maxMeeting + 1;
            }

            $normalized = $this->normalizeStructuredFields($data);

            return ModulePracticum::create([
                'school_id' => $schoolId,
                'is_global' => $isGlobal,
                'created_by' => $creator->id,
                'meeting_number' => $meetingNumber,
                'title' => trim($data['title']),
                'subtitle' => ! empty($data['subtitle']) ? trim($data['subtitle']) : null,
                'duration_minutes' => (int) ($data['duration_minutes'] ?? 135),
                'activity_mode' => ! empty($data['activity_mode']) ? trim((string) $data['activity_mode']) : null,
                'submission_mode' => $normalized['submission_mode'],
                'k3_gate_enabled' => $normalized['k3_gate_enabled'],
                'badge' => ! empty($data['badge']) ? trim($data['badge']) : 'Kustom',
                'capaian_pembelajaran' => ! empty($data['capaian_pembelajaran']) ? trim($data['capaian_pembelajaran']) : null,
                'tujuan_pembelajaran' => $normalized['tujuan_pembelajaran'],
                'alat_bahan' => $normalized['alat_bahan'],
                'safety_checklist' => $normalized['safety_checklist'],
                'theory_summary' => ! empty($data['theory_summary']) ? trim($data['theory_summary']) : null,
                'wiring_pinout' => $normalized['wiring_pinout'],
                'steps' => $normalized['steps'],
                'rubric' => $normalized['rubric'],
                'lks_questions' => $normalized['lks_questions'],
                'worksheet_schema' => $normalized['worksheet_schema'],
                'teacher_guide' => $normalized['teacher_guide'],
                'pdf_path' => ! empty($data['pdf_path']) ? $data['pdf_path'] : null,
            ]);
        });
    }
}
