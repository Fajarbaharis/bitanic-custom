<?php

namespace App\Actions\Practicum;

use App\Models\ActivitySchedule;
use App\Models\Device;
use App\Models\ModulePracticum;
use App\Models\StudentGroup;
use App\Models\StudentReport;
use App\Models\StudentReportAttempt;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Services\Academic\ScheduleContextResolver;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class SubmitStudentReportAction
{
    public function __construct(
        protected ?ScheduleContextResolver $scheduleResolver = null
    ) {
        $this->scheduleResolver ??= app(ScheduleContextResolver::class);
    }

    /**
     * Submit or save draft of student practicum report with telemetry snapshot,
     * K3 safety checks, individual/group authority enforcement, and academic integrity.
     * BR-203: Each final submission appends an immutable attempt record; prior attempts remain unchanged.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function execute(User $user, ModulePracticum $module, array $data): StudentReport
    {
        if (! $user->isSiswa()) {
            throw new AuthorizationException('Hanya siswa praktikan yang diizinkan mengisi atau mengumpulkan LKS praktikum.');
        }

        if (! $user->school_id) {
            throw ValidationException::withMessages([
                'lks_answers' => 'Pengumpulan laporan memerlukan asosiasi sekolah yang valid.',
            ]);
        }

        if ($user->school && $user->school->status !== 'active') {
            throw ValidationException::withMessages([
                'lks_answers' => 'Sekolah Anda sedang tidak aktif.',
            ]);
        }

        $intent = ($data['submission_intent'] ?? 'submit') === 'draft' ? 'draft' : 'submit';
        $isDraft = $intent === 'draft';

        $lksAnswers = is_array($data['lks_answers'] ?? null) ? $data['lks_answers'] : [];
        if (! $isDraft && empty($lksAnswers)) {
            throw new InvalidArgumentException('Jawaban Lembar Kerja Siswa (LKS) wajib diisi.');
        }

        $user->loadMissing(['profile.studentGroup.leader']);
        $profile = $user->profile;

        // 1. Mode Pengerjaan LKS: Individu vs Kelompok (khusus Ketua Kelompok)
        $isGroupMode = $module->isGroupMode();
        $studentGroupId = null;

        if ($isGroupMode) {
            /** @var StudentGroup|null $group */
            $group = $profile?->studentGroup;
            if (! $group) {
                throw ValidationException::withMessages([
                    'lks_answers' => 'Modul ini menggunakan mode kelompok. Anda belum terdaftar ke dalam kelompok praktikum.',
                ]);
            }

            if (! $group->leader_id) {
                throw ValidationException::withMessages([
                    'lks_answers' => "Kelompok \"{$group->name}\" belum memiliki Ketua Kelompok. Hubungi guru pembimbing untuk menunjuk ketua.",
                ]);
            }

            if ((int) $group->leader_id !== (int) $user->id) {
                $leaderName = $group->leader?->name ?? 'Ketua Kelompok';
                throw new AuthorizationException(
                    "Pada modul mode kelompok ini, hanya Ketua Kelompok ({$leaderName}) yang berwenang mengisi dan mengumpulkan laporan."
                );
            }

            $studentGroupId = $group->id;
        }

        // Cek laporan yang telah ada untuk modul ini (termasuk laporan kelompok jika mode group)
        $existingReport = $isGroupMode
            ? StudentReport::where('module_id', $module->id)->where('student_group_id', $studentGroupId)->first()
            : StudentReport::where('user_id', $user->id)->where('module_id', $module->id)->first();

        // 2. Integritas Akademik: Jangan izinkan menimpa laporan yang sudah dinilai guru atau draft menimpa submitted
        if ($existingReport && $existingReport->status === 'graded') {
            throw ValidationException::withMessages([
                'lks_answers' => 'Laporan Lembar Kerja Siswa (LKS) ini telah dinilai oleh guru dan terkunci demi integritas asesmen akademik.',
            ]);
        }

        if ($isDraft && $existingReport && $existingReport->status === 'submitted') {
            throw ValidationException::withMessages([
                'lks_answers' => 'Laporan yang sudah dikumpulkan tidak dapat dikembalikan ke draft.',
            ]);
        }

        // 3. Validasi Checklist K3 Awal saat pengiriman final (jika diaktifkan dari formulir LKS)
        $safetyChecklist = $module->safety_checklist ?? [];
        $checkedItems = array_values(array_unique(array_map(
            fn ($v) => (int) $v,
            array_filter((array) ($data['safety_checked_items'] ?? []), fn ($v) => is_numeric($v))
        )));

        if (! $isDraft && ! empty($data['enforce_safety_checklist']) && count($safetyChecklist) > 0) {
            if (count($checkedItems) < count($safetyChecklist)) {
                throw ValidationException::withMessages([
                    'safety_checked_items' => 'Seluruh item pemeriksaan awal Keselamatan Kerja (K3) wajib dicentang sebelum mengumpulkan laporan.',
                ]);
            }
        }

        $safetyPayload = [
            'checked' => $checkedItems,
            'total' => count($safetyChecklist),
            'confirmed_at' => count($checkedItems) > 0 ? now()->toIso8601String() : null,
        ];

        // 4. Validasi Jadwal & Alokasi Trainer Kit
        $requestedDeviceId = $data['device_id'] ?? null;
        $scheduleId = $data['activity_schedule_id'] ?? null;

        $assignedKitCode = $profile?->assigned_kit_id;
        $profileDevice = null;
        if ($assignedKitCode) {
            $profileDevice = is_numeric($assignedKitCode)
                ? Device::where('id', (int) $assignedKitCode)->orWhere('code', (string) $assignedKitCode)->first()
                : Device::where('code', (string) $assignedKitCode)->first();
        }

        $nowWib = $this->scheduleResolver->nowWib();
        $todayStr = $nowWib->toDateString();

        // Cek apakah modul sudah pernah / sedang dijadwalkan untuk kelas atau kelompok siswa
        $hasScheduledModule = ActivitySchedule::where('module_practicum_id', $module->id)
            ->whereDate('activity_date', '<=', $todayStr);
        $this->scheduleResolver->scopeQueryForStudent($hasScheduledModule, $user);

        if (! $hasScheduledModule->exists()) {
            throw ValidationException::withMessages([
                'lks_answers' => 'Modul ini belum dijadwalkan untuk kelas Anda sehingga pengisian laporan belum dibuka.',
            ]);
        }

        $activeScheduleToday = $this->scheduleResolver->findActiveNowForStudent($user, $module->id);

        $schedule = null;
        if ($scheduleId) {
            $schedule = ActivitySchedule::with('participants')->find($scheduleId);

            if (! $schedule) {
                throw ValidationException::withMessages([
                    'activity_schedule_id' => 'Jadwal praktikum tidak ditemukan atau tidak valid.',
                ]);
            }

            if ($schedule->school_id && (int) $schedule->school_id !== (int) $user->school_id) {
                throw ValidationException::withMessages([
                    'activity_schedule_id' => 'Jadwal praktikum berada di luar domain sekolah Anda.',
                ]);
            }

            if (! $this->scheduleResolver->studentMatchesSchedule($user, $schedule)) {
                throw ValidationException::withMessages([
                    'activity_schedule_id' => 'Anda tidak terdaftar sebagai peserta pada jadwal praktikum ini.',
                ]);
            }

            if ($schedule->activity_date && $schedule->activity_date->toDateString() > $todayStr) {
                throw ValidationException::withMessages([
                    'activity_schedule_id' => 'Sesi praktikum pada jadwal ini belum dimulai.',
                ]);
            }
        }

        $resolvedDevice = null;
        if ($requestedDeviceId) {
            $requestedDevice = is_numeric($requestedDeviceId)
                ? Device::where('id', (int) $requestedDeviceId)->orWhere('code', (string) $requestedDeviceId)->first()
                : Device::where('code', (string) $requestedDeviceId)->first();

            if (! $requestedDevice) {
                throw ValidationException::withMessages([
                    'device_id' => 'Perangkat Trainer Kit tidak ditemukan.',
                ]);
            }

            if ($requestedDevice->school_id && (int) $requestedDevice->school_id !== (int) $user->school_id) {
                throw ValidationException::withMessages([
                    'device_id' => 'Trainer Kit ini berada di luar domain sekolah Anda.',
                ]);
            }

            if (! $profileDevice && ! $activeScheduleToday && ! $schedule) {
                throw ValidationException::withMessages([
                    'device_id' => 'Anda belum dialokasikan ke Unit Trainer Kit atau jadwal praktikum oleh guru pembimbing.',
                ]);
            }

            if ($schedule && (int) $schedule->device_id !== (int) $requestedDevice->id) {
                throw ValidationException::withMessages([
                    'device_id' => 'Unit Trainer Kit yang dipilih tidak sesuai dengan jadwal praktikum.',
                ]);
            }

            if (! $schedule && $activeScheduleToday && (int) $activeScheduleToday->device_id !== (int) $requestedDevice->id) {
                throw ValidationException::withMessages([
                    'device_id' => 'Unit Trainer Kit yang dipilih tidak sesuai dengan alokasi pada jadwal praktikum aktif Anda.',
                ]);
            }

            if (! $schedule && ! $activeScheduleToday && $profileDevice && $profileDevice->id !== $requestedDevice->id) {
                throw ValidationException::withMessages([
                    'device_id' => "Unit Trainer Kit {$requestedDevice->code} bukan alokasi unit praktik Anda ({$profileDevice->code}).",
                ]);
            }

            $resolvedDevice = $requestedDevice;
        } else {
            if ($schedule) {
                $resolvedDevice = $schedule->device;
            } elseif ($activeScheduleToday) {
                $resolvedDevice = $activeScheduleToday->device;
                $scheduleId = $activeScheduleToday->id;
            } elseif ($profileDevice) {
                $resolvedDevice = $profileDevice;
            } else {
                $resolvedDevice = null;
            }
        }

        $deviceId = $resolvedDevice?->id;

        // 5. Bukti Telemetri (Telemetry Evidence & Provenance)
        $resolvedSchedule = $schedule ?? ($activeScheduleToday ?? null);
        $sessionWindow = $resolvedSchedule ? $this->scheduleResolver->resolveSessionWindowUtc($resolvedSchedule) : null;
        $sessionWindowStart = $sessionWindow['start'] ?? null;
        $sessionWindowEnd = $sessionWindow['end'] ?? null;

        $latestReading = null;
        $requestedReadingId = $data['evidence_reading_id'] ?? null;

        if ($requestedReadingId) {
            $evidenceReading = TelemetryReading::with('device')->find($requestedReadingId);
            if (! $evidenceReading || ! $deviceId || (int) $evidenceReading->device_id !== (int) $deviceId) {
                throw ValidationException::withMessages([
                    'evidence_reading_id' => 'Bukti telemetri tidak valid atau tidak berasal dari Unit Trainer Kit yang dialokasikan.',
                ]);
            }

            if (! $evidenceReading->recorded_at) {
                throw ValidationException::withMessages([
                    'evidence_reading_id' => 'Bukti telemetri tidak memiliki timestamp yang valid.',
                ]);
            }

            if ($sessionWindowStart && $sessionWindowEnd) {
                if ($evidenceReading->recorded_at->lt($sessionWindowStart) || $evidenceReading->recorded_at->gt($sessionWindowEnd)) {
                    throw ValidationException::withMessages([
                        'evidence_reading_id' => 'Bukti telemetri tidak berada dalam jendela waktu sesi praktikum yang berlaku.',
                    ]);
                }
            }

            $latestReading = $evidenceReading;
        } elseif ($deviceId) {
            $readingQuery = TelemetryReading::with('device')
                ->where('device_id', $deviceId)
                ->whereNotNull('recorded_at');

            if ($sessionWindowStart && $sessionWindowEnd) {
                $readingQuery->where('recorded_at', '>=', $sessionWindowStart)
                    ->where('recorded_at', '<=', $sessionWindowEnd);
            }

            $latestReading = $readingQuery->latest('recorded_at')->first();
        }

        if ($latestReading) {
            $snapshot = [
                'has_telemetry' => true,
                'reading_id' => $latestReading->id,
                'device_id' => $latestReading->device_id,
                'device_code' => $latestReading->device?->code ?? 'TK-'.$latestReading->device_id,
                'ph' => $latestReading->ph !== null ? (float) $latestReading->ph : null,
                'humidity' => $latestReading->humidity !== null ? (float) $latestReading->humidity : null,
                'ec' => $latestReading->ec !== null ? (float) $latestReading->ec : null,
                'nitrogen' => $latestReading->nitrogen !== null ? (float) $latestReading->nitrogen : null,
                'phosphorus' => $latestReading->phosphorus !== null ? (float) $latestReading->phosphorus : null,
                'potassium' => $latestReading->potassium !== null ? (float) $latestReading->potassium : null,
                'temperature' => $latestReading->temperature !== null ? (float) $latestReading->temperature : null,
                'provenance' => $latestReading->provenance ?? 'unknown',
                'recorded_at' => $latestReading->recorded_at->toIso8601String(),
                'evidence_verified' => true,
            ];
            $evidenceReadingId = $latestReading->id;
        } else {
            $snapshot = [
                'has_telemetry' => false,
                'message' => ! $deviceId
                    ? 'Siswa belum memiliki alokasi meja Trainer Kit praktikum.'
                    : 'Belum ada transmisi data telemetri dari Trainer Kit yang terhubung.',
                'recorded_at' => now()->toIso8601String(),
            ];
            $evidenceReadingId = null;
        }

        // 6. Normalisasi Log Entries, Kesimpulan & Lampiran
        $logEntries = $this->normalizeLogEntries($data['log_entries'] ?? null);
        $conclusionData = $this->normalizeConclusionData($data['conclusion_data'] ?? null);
        $evidenceFiles = $this->mergeEvidenceFiles(
            $existingReport?->evidence_files,
            $data['evidence_files'] ?? null
        );
        $revisionNotes = $data['revision_notes'] ?? ($existingReport?->revision_notes);

        // 7. Atomic Transaction: Create/update report + append immutable attempt (hanya jika submit final)
        return DB::transaction(function () use (
            $user, $module, $existingReport, $studentGroupId, $scheduleId, $deviceId,
            $evidenceReadingId, $lksAnswers, $safetyPayload, $logEntries, $conclusionData,
            $data, $snapshot, $evidenceFiles, $revisionNotes, $isDraft
        ) {
            if ($existingReport) {
                $report = StudentReport::whereKey($existingReport->id)->lockForUpdate()->firstOrFail();

                if ($report->status === 'graded') {
                    throw ValidationException::withMessages([
                        'lks_answers' => 'Laporan Lembar Kerja Siswa (LKS) ini telah dinilai oleh guru dan terkunci demi integritas asesmen akademik.',
                    ]);
                }

                if ($isDraft && $report->status === 'submitted') {
                    throw ValidationException::withMessages([
                        'lks_answers' => 'Laporan yang sudah dikumpulkan tidak dapat dikembalikan ke draft.',
                    ]);
                }

                $attemptCount = $isDraft ? (int) $report->attempt_count : ((int) $report->attempt_count + 1);
                $nextStatus = $isDraft
                    ? ($report->status === 'revision' ? 'revision' : 'draft')
                    : 'submitted';

                $report->update([
                    'user_id' => $user->id,
                    'student_group_id' => $studentGroupId,
                    'activity_schedule_id' => $scheduleId,
                    'device_id' => $deviceId,
                    'evidence_reading_id' => $evidenceReadingId,
                    'lks_answers' => $lksAnswers,
                    'safety_checked_items' => $safetyPayload,
                    'log_entries' => $logEntries,
                    'conclusion_data' => $conclusionData,
                    'observation_notes' => $data['observation_notes'] ?? ($conclusionData['main_findings'] ?? null),
                    'telemetry_snapshot' => $snapshot,
                    'evidence_files' => $evidenceFiles,
                    'status' => $nextStatus,
                    'attempt_count' => $attemptCount,
                    'revision_notes' => $revisionNotes,
                ]);
            } else {
                $attemptCount = $isDraft ? 0 : 1;

                $report = StudentReport::create([
                    'user_id' => $user->id,
                    'student_group_id' => $studentGroupId,
                    'module_id' => $module->id,
                    'activity_schedule_id' => $scheduleId,
                    'device_id' => $deviceId,
                    'evidence_reading_id' => $evidenceReadingId,
                    'lks_answers' => $lksAnswers,
                    'safety_checked_items' => $safetyPayload,
                    'log_entries' => $logEntries,
                    'conclusion_data' => $conclusionData,
                    'observation_notes' => $data['observation_notes'] ?? ($conclusionData['main_findings'] ?? null),
                    'telemetry_snapshot' => $snapshot,
                    'evidence_files' => $evidenceFiles,
                    'status' => $isDraft ? 'draft' : 'submitted',
                    'attempt_count' => $attemptCount,
                    'revision_notes' => $revisionNotes,
                ]);
            }

            if (! $isDraft) {
                StudentReportAttempt::create([
                    'student_report_id' => $report->id,
                    'student_group_id' => $studentGroupId,
                    'attempt_number' => $attemptCount,
                    'lks_answers' => $lksAnswers,
                    'safety_checked_items' => $safetyPayload,
                    'log_entries' => $logEntries,
                    'conclusion_data' => $conclusionData,
                    'observation_notes' => $data['observation_notes'] ?? ($conclusionData['main_findings'] ?? null),
                    'telemetry_snapshot' => $snapshot,
                    'evidence_files' => $evidenceFiles,
                    'evidence_reading_id' => $evidenceReadingId,
                    'device_id' => $deviceId,
                    'activity_schedule_id' => $scheduleId,
                    'submitted_at' => now(),
                ]);
            }

            $report->load('attempts');

            return $report;
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function normalizeLogEntries(mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }

        $rows = [];
        foreach ((array) ($raw['rows'] ?? []) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $cleanedRow = [];
            $hasValue = false;
            foreach ($row as $k => $v) {
                $str = is_scalar($v) ? trim((string) $v) : '';
                $cleanedRow[(string) $k] = $str;
                if ($str !== '') {
                    $hasValue = true;
                }
            }

            if ($hasValue) {
                $rows[] = $cleanedRow;
            }
        }

        $calculations = [];
        foreach ((array) ($raw['calculations'] ?? []) as $calc) {
            if (! is_array($calc)) {
                continue;
            }
            $param = trim((string) ($calc['parameter'] ?? ''));
            $formula = trim((string) ($calc['formula'] ?? ''));
            $result = trim((string) ($calc['result'] ?? ''));
            if ($param !== '' || $formula !== '' || $result !== '') {
                $calculations[] = [
                    'parameter' => $param,
                    'formula' => $formula,
                    'result' => $result,
                ];
            }
        }

        if ($rows === [] && $calculations === []) {
            return null;
        }

        return [
            'rows' => $rows,
            'calculations' => $calculations,
        ];
    }

    /**
     * @return array<string, string>|null
     */
    protected function normalizeConclusionData(mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }

        $main = trim((string) ($raw['main_findings'] ?? ''));
        $limitations = trim((string) ($raw['limitations'] ?? ''));
        $followUp = trim((string) ($raw['follow_up'] ?? ''));

        if ($main === '' && $limitations === '' && $followUp === '') {
            return null;
        }

        return [
            'main_findings' => $main,
            'limitations' => $limitations,
            'follow_up' => $followUp,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $existing
     * @return array<string, mixed>|null
     */
    protected function mergeEvidenceFiles(?array $existing, mixed $incoming): ?array
    {
        $existingPhotos = is_array($existing['photos'] ?? null) ? $existing['photos'] : [];
        $incomingPhotos = is_array($incoming['photos'] ?? null) ? $incoming['photos'] : null;

        $photos = $incomingPhotos !== null && count($incomingPhotos) > 0
            ? array_values(array_merge($existingPhotos, $incomingPhotos))
            : $existingPhotos;

        if (! empty($incoming['remove_photos']) && is_array($incoming['remove_photos'])) {
            $removeSet = array_flip($incoming['remove_photos']);
            $photos = array_values(array_filter($photos, fn ($p) => ! isset($removeSet[$p])));
        }

        $link = array_key_exists('link', (array) $incoming)
            ? trim((string) ($incoming['link'] ?? ''))
            : trim((string) ($existing['link'] ?? ''));

        if ($photos === [] && $link === '') {
            return null;
        }

        return [
            'photos' => $photos,
            'link' => $link !== '' ? $link : null,
        ];
    }
}
