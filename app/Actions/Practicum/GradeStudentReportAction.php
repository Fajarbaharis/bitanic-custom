<?php

namespace App\Actions\Practicum;

use App\Models\GradeHistory;
use App\Models\StudentReport;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class GradeStudentReportAction
{
    public const KKTP_THRESHOLD = 75.0;

    public const K3_FAIL_GRADE_CAP = 69.0;

    /**
     * Grade student practicum report using 4-scale KKTP rubric aspects, enforce K3 Gate,
     * and maintain immutable grade history.
     * BR-204: Assessment Revision and Grade History.
     *
     * @param  array<string, int>  $rubricScores  Array of aspectId => score (1-4)
     *
     * @throws AuthorizationException
     */
    public function execute(
        StudentReport $report,
        User $teacher,
        array $rubricScores,
        ?string $feedback = null,
        ?string $adjustmentReason = null
    ): StudentReport {
        // 1. Role verification: Teachers, admins, and superusers can grade
        if (! ($teacher->isGuru() || $teacher->isSuperuser() || $teacher->isAdmin())) {
            throw new AuthorizationException('Hanya guru, admin sekolah, atau superuser yang memiliki kewenangan menilai laporan.');
        }

        $module = $report->module;
        if (! $module) {
            throw new InvalidArgumentException('Target practicum module does not exist.');
        }

        // 2. Cross-school tenancy protection: Guru/admin cannot grade reports from other schools
        $student = $report->user;
        if (! $teacher->isSuperuser()) {
            $teacherSchoolId = $teacher->effectiveSchoolId();
            if (! $teacherSchoolId || ! $student?->school_id || (int) $student->school_id !== (int) $teacherSchoolId) {
                throw new AuthorizationException('Guru tidak diizinkan menilai laporan siswa dari sekolah lain.');
            }
        }

        // 3. Calculate weighted final score from rubric (55 / 70 / 85 / 100 KKTP scale)
        $rubricMeta = $module->rubric ?? [];
        $totalWeight = 0.0;
        $weightedScoreSum = 0.0;
        $k3GateEnabled = $module->usesK3Gate();
        $k3Failed = false;

        foreach ($rubricMeta as $aspect) {
            $aspectId = $aspect['id'] ?? '';
            $weight = (float) ($aspect['weight'] ?? 0);
            $totalWeight += $weight;

            // Score 1 (Belum Kompeten) s.d 4 (Sangat Kompeten)
            $score = isset($rubricScores[$aspectId]) ? (int) $rubricScores[$aspectId] : 2;
            $score = max(1, min(4, $score));

            $isK3Aspect = $k3GateEnabled && (
                ($aspect['is_k3_gate'] ?? null) === true
                || (! array_key_exists('is_k3_gate', $aspect) && $aspectId === 'r1')
            );

            if ($isK3Aspect && $score === 1) {
                $k3Failed = true;
            }

            // Konversi score 1-4 ke persentase KKTP: 1 = 55%, 2 = 70%, 3 = 85%, 4 = 100%
            $percentage = match ($score) {
                4 => 100.0,
                3 => 85.0,
                2 => 70.0,
                default => 55.0,
            };

            $weightedScoreSum += ($percentage * ($weight / 100));
        }

        $rawFinalGrade = $totalWeight > 0 ? round($weightedScoreSum, 2) : 80.0;

        // K3 Wajib Lulus Gate: skor 1 pada K3 menahan nilai di bawah KKTP dan menandai wajib remedial K3
        if ($k3Failed) {
            $finalGrade = min($rawFinalGrade, self::K3_FAIL_GRADE_CAP);
            $k3Passed = false;
            $competencyStatus = 'not_competent_k3';
        } else {
            $finalGrade = $rawFinalGrade;
            $k3Passed = true;
            $competencyStatus = $finalGrade >= self::KKTP_THRESHOLD ? 'competent' : 'needs_guidance';
        }

        // 4. Atomic Transaction: Lock report, update state, and append immutable grade record
        return DB::transaction(function () use (
            $report, $teacher, $rubricScores, $finalGrade, $k3Passed, $competencyStatus, $feedback, $adjustmentReason
        ) {
            $locked = StudentReport::whereKey($report->id)->lockForUpdate()->firstOrFail();

            $existingGradeCount = GradeHistory::where('student_report_id', $locked->id)->count();
            $transition = $existingGradeCount === 0 ? 'initial_grade' : 'revision';

            $locked->update([
                'rubric_scores' => $rubricScores,
                'final_grade' => $finalGrade,
                'k3_passed' => $k3Passed,
                'competency_status' => $competencyStatus,
                'teacher_feedback' => $feedback,
                'graded_by' => $teacher->id,
                'status' => 'graded',
            ]);

            GradeHistory::create([
                'student_report_id' => $locked->id,
                'graded_by' => $teacher->id,
                'rubric_scores' => $rubricScores,
                'final_grade' => $finalGrade,
                'teacher_feedback' => $feedback,
                'adjustment_reason' => $adjustmentReason,
                'transition' => $transition,
                'graded_at' => now(),
            ]);

            $locked->load(['gradeHistory', 'teacher']);

            return $locked;
        });
    }
}
