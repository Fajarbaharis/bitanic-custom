<?php

namespace App\Actions\Practicum\Concerns;

trait NormalizesModulePayload
{
    /**
     * Normalize structured array fields for ModulePracticum creation and updates.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function normalizeStructuredFields(array $data): array
    {
        $tujuanPembelajaran = $this->normalizeStringList($data['tujuan_pembelajaran'] ?? []);
        $alatBahan = $this->normalizeStringList($data['alat_bahan'] ?? []);
        $safetyChecklist = $this->normalizeStringList($data['safety_checklist'] ?? []);

        $wiringPinout = array_values(array_filter(
            (array) ($data['wiring_pinout'] ?? []),
            fn ($item) => is_array($item) && (
                trim((string) ($item['pin'] ?? '')) !== ''
                || trim((string) ($item['port'] ?? '')) !== ''
                || trim((string) ($item['component'] ?? '')) !== ''
            )
        ));

        $rawSteps = array_values(array_filter(
            (array) ($data['steps'] ?? []),
            fn ($item) => (is_array($item) && (trim((string) ($item['title'] ?? '')) !== '' || trim((string) ($item['instruction'] ?? '')) !== ''))
                || (is_string($item) && trim($item) !== '')
        ));
        $steps = array_map(function ($item, int $idx) {
            if (is_string($item)) {
                return [
                    'stepNumber' => $idx + 1,
                    'title' => trim($item),
                    'instruction' => '',
                ];
            }

            return [
                'stepNumber' => $idx + 1,
                'title' => trim((string) ($item['title'] ?? '')),
                'instruction' => trim((string) ($item['instruction'] ?? '')),
            ];
        }, $rawSteps, array_keys($rawSteps));

        $rawRubric = array_values(array_filter(
            (array) ($data['rubric'] ?? []),
            fn ($item) => is_array($item) && trim((string) ($item['name'] ?? '')) !== ''
        ));
        $rubric = array_map(function ($item, int $idx) {
            $id = trim((string) ($item['id'] ?? ''));
            $resolvedId = $id !== '' ? $id : 'r'.($idx + 1);
            $isK3Gate = array_key_exists('is_k3_gate', $item)
                ? filter_var($item['is_k3_gate'], FILTER_VALIDATE_BOOLEAN)
                : ($resolvedId === 'r1');

            return [
                'id' => $resolvedId,
                'name' => trim((string) $item['name']),
                'weight' => (int) ($item['weight'] ?? 0),
                'is_k3_gate' => $isK3Gate,
                'criteria' => [
                    'score4' => trim((string) ($item['criteria']['score4'] ?? '')),
                    'score3' => trim((string) ($item['criteria']['score3'] ?? '')),
                    'score2' => trim((string) ($item['criteria']['score2'] ?? '')),
                    'score1' => trim((string) ($item['criteria']['score1'] ?? '')),
                ],
            ];
        }, $rawRubric, array_keys($rawRubric));

        $rawQuestions = array_values(array_filter(
            (array) ($data['lks_questions'] ?? []),
            fn ($item) => is_array($item) && trim((string) ($item['question'] ?? '')) !== ''
        ));
        $lksQuestions = array_map(function ($item, int $idx) {
            $id = trim((string) ($item['id'] ?? ''));

            return [
                'id' => $id !== '' ? $id : 'q'.($idx + 1),
                'question' => trim((string) $item['question']),
            ];
        }, $rawQuestions, array_keys($rawQuestions));

        $submissionMode = in_array($data['submission_mode'] ?? 'individual', ['individual', 'group'], true)
            ? (string) ($data['submission_mode'] ?? 'individual')
            : 'individual';

        $k3GateEnabled = array_key_exists('k3_gate_enabled', $data)
            ? filter_var($data['k3_gate_enabled'], FILTER_VALIDATE_BOOLEAN)
            : true;

        $teacherGuide = $this->normalizeTeacherGuide($data['teacher_guide'] ?? null);
        $worksheetSchema = is_array($data['worksheet_schema'] ?? null) ? $data['worksheet_schema'] : null;

        return [
            'submission_mode' => $submissionMode,
            'k3_gate_enabled' => $k3GateEnabled,
            'tujuan_pembelajaran' => $tujuanPembelajaran,
            'alat_bahan' => $alatBahan,
            'safety_checklist' => $safetyChecklist,
            'wiring_pinout' => $wiringPinout,
            'steps' => $steps,
            'rubric' => $rubric,
            'lks_questions' => $lksQuestions,
            'worksheet_schema' => $worksheetSchema,
            'teacher_guide' => $teacherGuide,
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function normalizeStringList(mixed $items): array
    {
        return array_values(array_filter(
            array_map(fn ($item) => is_string($item) ? trim($item) : '', (array) $items),
            fn ($item) => $item !== ''
        ));
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function normalizeTeacherGuide(mixed $rawGuide): ?array
    {
        if (! is_array($rawGuide)) {
            return null;
        }

        $prepChecklist = $this->normalizeStringList($rawGuide['prep_checklist'] ?? []);
        $targetNotes = trim((string) ($rawGuide['target_notes'] ?? ''));

        $answerKeys = [];
        foreach ((array) ($rawGuide['answer_keys'] ?? []) as $qId => $answer) {
            $trimmed = is_string($answer) ? trim($answer) : '';
            if ($trimmed !== '') {
                $answerKeys[(string) $qId] = $trimmed;
            }
        }

        if ($prepChecklist === [] && $targetNotes === '' && $answerKeys === []) {
            return null;
        }

        return [
            'prep_checklist' => $prepChecklist,
            'target_notes' => $targetNotes,
            'answer_keys' => $answerKeys,
        ];
    }
}
