<?php

namespace App\Actions\Practicum;

use App\Actions\Practicum\Concerns\NormalizesModulePayload;
use App\Models\ModulePracticum;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class UpdateModulePracticumAction
{
    use NormalizesModulePayload;

    /**
     * Update an existing Practicum Module.
     */
    public function execute(ModulePracticum $module, User $updater, array $data): ModulePracticum
    {
        return DB::transaction(function () use ($module, $updater, $data) {
            $isSuperuser = $updater->isSuperuser();
            $normalized = $this->normalizeStructuredFields($data);

            $attributes = [
                'title' => trim($data['title']),
                'subtitle' => ! empty($data['subtitle']) ? trim($data['subtitle']) : null,
                'duration_minutes' => (int) ($data['duration_minutes'] ?? $module->duration_minutes),
                'activity_mode' => array_key_exists('activity_mode', $data)
                    ? (! empty($data['activity_mode']) ? trim((string) $data['activity_mode']) : null)
                    : $module->activity_mode,
                'submission_mode' => array_key_exists('submission_mode', $data)
                    ? $normalized['submission_mode']
                    : ($module->submission_mode ?? 'individual'),
                'k3_gate_enabled' => array_key_exists('k3_gate_enabled', $data)
                    ? $normalized['k3_gate_enabled']
                    : ($module->k3_gate_enabled ?? true),
                'badge' => ! empty($data['badge']) ? trim($data['badge']) : $module->badge,
                'capaian_pembelajaran' => ! empty($data['capaian_pembelajaran']) ? trim($data['capaian_pembelajaran']) : null,
                'tujuan_pembelajaran' => $normalized['tujuan_pembelajaran'],
                'alat_bahan' => $normalized['alat_bahan'],
                'safety_checklist' => array_key_exists('safety_checklist', $data)
                    ? $normalized['safety_checklist']
                    : ($module->safety_checklist ?? []),
                'theory_summary' => ! empty($data['theory_summary']) ? trim($data['theory_summary']) : null,
                'wiring_pinout' => $normalized['wiring_pinout'],
                'steps' => $normalized['steps'],
                'rubric' => $normalized['rubric'],
                'lks_questions' => $normalized['lks_questions'],
                'worksheet_schema' => array_key_exists('worksheet_schema', $data)
                    ? $normalized['worksheet_schema']
                    : $module->worksheet_schema,
                'teacher_guide' => array_key_exists('teacher_guide', $data)
                    ? $normalized['teacher_guide']
                    : $module->teacher_guide,
            ];

            if (! empty($data['meeting_number'])) {
                $attributes['meeting_number'] = (int) $data['meeting_number'];
            }

            if (! empty($data['pdf_path'])) {
                if ($module->pdf_path && $module->pdf_path !== $data['pdf_path']) {
                    Storage::disk('public')->delete($module->pdf_path);
                }
                $attributes['pdf_path'] = $data['pdf_path'];
            } elseif (! empty($data['remove_pdf']) && filter_var($data['remove_pdf'], FILTER_VALIDATE_BOOLEAN)) {
                if ($module->pdf_path) {
                    Storage::disk('public')->delete($module->pdf_path);
                }
                $attributes['pdf_path'] = null;
            }

            // Only superuser can change global status or school assignment
            if ($isSuperuser) {
                if (array_key_exists('is_global', $data) && $data['is_global'] !== null) {
                    $isGlobal = filter_var($data['is_global'], FILTER_VALIDATE_BOOLEAN);
                    $attributes['is_global'] = $isGlobal;
                    if ($isGlobal) {
                        $attributes['school_id'] = null;
                    } elseif (array_key_exists('school_id', $data)) {
                        $attributes['school_id'] = $data['school_id'] ?: null;
                    }
                } elseif (array_key_exists('school_id', $data) && ! $module->is_global) {
                    $attributes['school_id'] = $data['school_id'] ?: null;
                }
            }

            $module->update($attributes);

            return $module->fresh();
        });
    }
}
