<?php

namespace App\Services\Academic;

use App\Models\StudentReport;
use Carbon\Carbon;

class PracticumVerificationSummaryService
{
    public function __construct(
        private readonly ScheduleContextResolver $scheduleResolver
    ) {}

    /**
     * Build an objective, read-only verification summary for teachers grading a report.
     *
     * @return array<string, mixed>
     */
    public function summarize(StudentReport $report): array
    {
        $module = $report->module;
        $safetyList = $module?->safety_checklist ?? [];
        $checkedItems = $report->safety_checked_items['checked'] ?? [];
        $k3Total = count($safetyList);
        $k3Checked = count($checkedItems);

        $k3Status = match (true) {
            $k3Total === 0 => 'not_configured',
            $k3Checked >= $k3Total => 'complete',
            $k3Checked > 0 => 'partial',
            default => 'unchecked',
        };

        // Telemetry evidence & schedule window verification
        $snap = $report->telemetry_snapshot ?? [];
        $hasTelemetry = ! empty($snap) && (
            ($snap['has_telemetry'] ?? null) === true
            || (! array_key_exists('has_telemetry', $snap) && (isset($snap['ph']) || isset($snap['humidity']) || isset($snap['ec'])))
        );
        $provenance = $snap['provenance'] ?? null;

        $inScheduleWindow = null;
        $timelinessStatus = 'no_schedule';
        $timelinessDetail = 'Tidak terikat ke sesi jadwal tertentu';

        if ($report->schedule) {
            $window = $this->scheduleResolver->resolveSessionWindowUtc($report->schedule);
            $submittedAt = $report->latestAttempt?->submitted_at ?? $report->created_at;

            if ($window) {
                $evidenceTimestamp = $report->evidenceReading?->recorded_at
                    ?? (! empty($snap['recorded_at']) ? Carbon::parse($snap['recorded_at']) : null);

                if ($hasTelemetry && $evidenceTimestamp) {
                    $inScheduleWindow = $evidenceTimestamp->betweenIncluded($window['start'], $window['end']);
                }

                if ($report->status === 'draft') {
                    $timelinessStatus = 'draft';
                    $timelinessDetail = 'Masih tersimpan sebagai draft';
                } elseif ($submittedAt) {
                    if ($submittedAt->lte($window['end'])) {
                        $timelinessStatus = 'on_time';
                        $timelinessDetail = 'Dikumpulkan sebelum/dalam batas sesi';
                    } else {
                        $timelinessStatus = 'late';
                        $timelinessDetail = 'Dikumpulkan melewati akhir sesi ('.$submittedAt->diffForHumans($window['end'], true).' setelah sesi)';
                    }
                }
            }
        }

        // Structured log completeness
        $schema = $module?->worksheet_schema ?? [];
        $minRows = (int) ($schema['min_rows'] ?? 0);
        $filledRows = count($report->log_entries['rows'] ?? []);
        $calcRows = count($report->log_entries['calculations'] ?? []);

        // Questions & Conclusion
        $questions = $module?->lks_questions ?? [];
        $answers = $report->lks_answers ?? [];
        $questionsTotal = count($questions);
        $questionsAnswered = 0;
        foreach ($questions as $q) {
            $qid = $q['id'] ?? null;
            if ($qid !== null && trim((string) ($answers[$qid] ?? '')) !== '') {
                $questionsAnswered++;
            }
        }

        $conclusion = $report->conclusion_data ?? [];
        $hasConclusion = trim((string) ($conclusion['main_findings'] ?? '')) !== ''
            || trim((string) ($report->observation_notes ?? '')) !== '';

        // Evidence files
        $photosCount = count($report->evidence_files['photos'] ?? []);
        $hasEvidenceLink = trim((string) ($report->evidence_files['link'] ?? '')) !== '';

        return [
            'k3' => [
                'status' => $k3Status,
                'checked' => $k3Checked,
                'total' => $k3Total,
                'confirmed_at' => $report->safety_checked_items['confirmed_at'] ?? null,
            ],
            'telemetry' => [
                'has_telemetry' => $hasTelemetry,
                'provenance' => $provenance,
                'device_code' => $report->device?->code ?? ($snap['device_code'] ?? null),
                'in_schedule_window' => $inScheduleWindow,
            ],
            'logs' => [
                'filled_rows' => $filledRows,
                'min_rows' => $minRows,
                'calc_rows' => $calcRows,
                'has_calculations' => (bool) ($schema['has_calculations'] ?? false),
            ],
            'analysis' => [
                'answered' => $questionsAnswered,
                'total' => $questionsTotal,
                'has_conclusion' => $hasConclusion,
            ],
            'attachments' => [
                'photos_count' => $photosCount,
                'has_link' => $hasEvidenceLink,
            ],
            'timeliness' => [
                'status' => $timelinessStatus,
                'detail' => $timelinessDetail,
            ],
        ];
    }
}
