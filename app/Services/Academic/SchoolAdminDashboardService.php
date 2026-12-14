<?php

namespace App\Services\Academic;

use App\Models\ActivitySchedule;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Department;
use App\Models\Device;
use App\Models\IrrigationLog;
use App\Models\IrrigationSchedule;
use App\Models\Media;
use App\Models\School;
use App\Models\SchoolLicense;
use App\Models\StudentGroup;
use App\Models\StudentReport;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Models\UserProfile;
use App\Services\License\SchoolLicenseResolver;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SchoolAdminDashboardService
{
    public function __construct(
        private readonly SchoolLicenseResolver $licenseResolver
    ) {}

    /**
     * Build comprehensive school-scoped operational, academic, telemetry, and audit metrics
     * for the School Admin Dashboard.
     *
     * @param  Collection<int, Device>  $devices
     * @return array<string, mixed>
     */
    public function build(int $schoolId, Collection $devices, int $anomaliesCount = 0): array
    {
        $nowWib = Carbon::now('Asia/Jakarta');
        $todayWib = $nowWib->copy()->startOfDay();
        $sevenDaysAgoWib = $todayWib->copy()->subDays(6);

        $school = School::with([
            'provinceRelation:code,name',
            'regencyRelation:code,name',
            'license.terms',
        ])->find($schoolId);

        // 1. School License Status
        $licensePayload = $this->resolveLicensePayload($school?->license, $todayWib);

        // 2. SDM & Academic Structure
        $teachersCount = User::where('school_id', $schoolId)
            ->where('role', 'guru')
            ->where('is_active', true)
            ->count();

        $studentsQuery = User::where('school_id', $schoolId)
            ->where('role', 'siswa')
            ->where('is_active', true);

        $studentsCount = (clone $studentsQuery)->count();

        $pendingPasswordCount = User::where('school_id', $schoolId)
            ->whereIn('role', ['guru', 'siswa'])
            ->where('is_active', true)
            ->where('must_change_password', true)
            ->count();

        $unassignedStudentsCount = UserProfile::query()
            ->whereHas('user', fn ($q) => $q->where('school_id', $schoolId)->where('role', 'siswa')->where('is_active', true))
            ->where(function ($q): void {
                $q->whereNull('classroom_id')->orWhereNull('student_group_id');
            })
            ->count();

        $departmentsCount = Department::where('school_id', $schoolId)->where('is_active', true)->count();
        $classrooms = Classroom::with(['departmentProgram:id,name', 'homeroomTeacher:id,name'])
            ->withCount('groups')
            ->where('school_id', $schoolId)
            ->orderBy('name')
            ->get();
        $classroomsCount = $classrooms->count();
        $groupsCount = StudentGroup::where('school_id', $schoolId)->count();

        // 3. Student Reports & Competency Progress (scoped to school's students)
        $reports = StudentReport::query()
            ->with([
                'user:id,school_id',
                'user.profile:id,user_id,classroom_id',
                'module:id,meeting_number,title',
            ])
            ->whereHas('user', fn ($q) => $q->where('school_id', $schoolId))
            ->get(['id', 'user_id', 'module_id', 'status', 'final_grade', 'updated_at']);

        $reportsDraft = $reports->where('status', 'draft')->count();
        $reportsSubmitted = $reports->where('status', 'submitted')->count();
        $reportsRevision = $reports->where('status', 'revision')->count();
        $reportsGraded = $reports->where('status', 'graded')->count();

        $gradedValues = $reports->where('status', 'graded')->whereNotNull('final_grade')->pluck('final_grade')->map(fn ($v) => (float) $v);
        $averageGrade = $gradedValues->isNotEmpty() ? round($gradedValues->avg(), 1) : null;

        $moduleAverages = $reports
            ->where('status', 'graded')
            ->whereNotNull('final_grade')
            ->groupBy('module_id')
            ->map(function (Collection $group): array {
                $first = $group->first();
                $mod = $first?->module;
                $label = $mod ? 'M'.$mod->meeting_number : 'Modul';

                return [
                    'label' => $label,
                    'title' => $mod?->title ?? $label,
                    'avg' => round($group->avg(fn ($r) => (float) $r->final_grade), 1),
                    'count' => $group->count(),
                ];
            })
            ->sortBy('label')
            ->values()
            ->take(8)
            ->all();

        // Classroom summaries table
        $studentCountsByClassroom = UserProfile::query()
            ->whereHas('user', fn ($q) => $q->where('school_id', $schoolId)->where('role', 'siswa')->where('is_active', true))
            ->whereNotNull('classroom_id')
            ->get(['classroom_id'])
            ->groupBy('classroom_id')
            ->map(fn (Collection $g) => $g->count());

        $reportsByClassroom = $reports->groupBy(fn (StudentReport $r) => $r->user?->profile?->classroom_id);

        $classroomSummaries = $classrooms->map(function (Classroom $cls) use ($studentCountsByClassroom, $reportsByClassroom): array {
            /** @var Collection<int, StudentReport> $clsReports */
            $clsReports = $reportsByClassroom->get($cls->id, collect());
            $clsGraded = $clsReports->where('status', 'graded')->whereNotNull('final_grade');

            return [
                'id' => $cls->id,
                'name' => $cls->name,
                'department_name' => $cls->departmentProgram?->name ?? ($cls->department ?: '—'),
                'academic_year' => $cls->academic_year ?: '—',
                'homeroom_teacher' => $cls->homeroomTeacher?->name ?? 'Belum ditentukan',
                'groups_count' => (int) $cls->groups_count,
                'students_count' => (int) ($studentCountsByClassroom->get($cls->id) ?? 0),
                'reports_total' => $clsReports->count(),
                'reports_submitted' => $clsReports->where('status', 'submitted')->count(),
                'reports_graded' => $clsGraded->count(),
                'average_grade' => $clsGraded->isNotEmpty() ? round($clsGraded->avg(fn ($r) => (float) $r->final_grade), 1) : null,
            ];
        })->values()->all();

        // 4. Media Slots & Irrigation Overview
        $deviceIds = $devices->pluck('id')->all();
        $activeMedias = empty($deviceIds)
            ? collect()
            : Media::active()
                ->with('cropType:id,name')
                ->where('school_id', $schoolId)
                ->whereIn('device_id', $deviceIds)
                ->whereIn('media_slot', [1, 2, 3])
                ->get();

        $activeMediasByDeviceSlot = $activeMedias->groupBy('device_id')->map(
            fn (Collection $g) => $g->keyBy('media_slot')
        );

        $activeIrrigationSchedules = IrrigationSchedule::where('school_id', $schoolId)
            ->where('is_active', true)
            ->count();

        $irrigationLogs7d = IrrigationLog::where('school_id', $schoolId)
            ->where('started_at', '>=', $sevenDaysAgoWib->copy()->utc())
            ->get(['id', 'trigger_source', 'action', 'status', 'started_at']);

        // 5. Chart 1: 24-Hour Hardware Telemetry Trend (Hourly Averages in WIB)
        $telemetry24hChart = $this->buildTelemetry24hChart($deviceIds, $nowWib);

        // 6. Chart 2: LKS Status Distribution
        $lksStatusChart = [
            'has_data' => $reports->isNotEmpty(),
            'labels' => ['Menunggu Review', 'Perlu Revisi', 'Sudah Dinilai', 'Draft'],
            'counts' => [$reportsSubmitted, $reportsRevision, $reportsGraded, $reportsDraft],
            'module_averages' => $moduleAverages,
        ];

        // 7. Chart 3: Lab Usage 7 Days (ActivitySchedule)
        $labUsage7dChart = $this->buildLabUsage7dChart($schoolId, $devices, $sevenDaysAgoWib, $todayWib);

        // 8. Chart 4: Irrigation Activity 7 Days
        $irrigation7dChart = $this->buildIrrigation7dChart($irrigationLogs7d, $sevenDaysAgoWib);

        // 9. Fleet with 3 Media Slots
        $fleetWithSlots = $devices->map(function (Device $dev) use ($activeMediasByDeviceSlot): array {
            $slotMap = $activeMediasByDeviceSlot->get($dev->id, collect());
            $slots = [];
            foreach ([1, 2, 3] as $slotNum) {
                /** @var Media|null $m */
                $m = $slotMap->get($slotNum);
                $slots[$slotNum] = [
                    'switch_mode' => $dev->getDrawerSwitchMode($slotNum),
                    'occupied' => $m !== null,
                    'media_name' => $m?->name,
                    'plant_name' => $m?->primary_plant_name,
                    'hst' => $m?->hst,
                ];
            }

            $latest = $dev->latestReading;

            return [
                'id' => $dev->id,
                'code' => $dev->code,
                'name' => $dev->bench_location ?? $dev->name,
                'is_online' => (bool) ($dev->is_online ?? false),
                'slots' => $slots,
                'ph' => $latest?->ph !== null ? (float) $latest->ph : null,
                'humidity' => $latest?->humidity !== null ? (float) $latest->humidity : null,
                'ec' => $latest?->ec !== null ? (float) $latest->ec : null,
                'temperature' => $latest?->temperature !== null ? (float) $latest->temperature : null,
                'provenance' => $latest?->provenance,
                'last_seen_human' => $latest?->recorded_at
                    ? $latest->recorded_at->diffForHumans()
                    : 'Belum ada transmisi',
            ];
        })->values()->all();

        // 10. Recent Audit Logs for School
        $recentAuditLogs = AuditLog::where('school_id', $schoolId)
            ->latest('created_at')
            ->take(8)
            ->get(['id', 'actor_name', 'actor_role', 'action', 'target_type', 'details', 'created_at'])
            ->map(fn (AuditLog $log): array => [
                'id' => $log->id,
                'actor_name' => $log->actor_name ?: 'Sistem',
                'actor_role' => $log->actor_role ?: '—',
                'action' => $log->action,
                'target_type' => $log->target_type,
                'details' => $log->details ?: $log->action,
                'time_label' => $log->created_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y, H:i').' WIB',
            ])
            ->values()
            ->all();

        // 11. Actionable Admin Alerts
        $offlineCount = $devices->filter(fn (Device $d) => ! ($d->is_online ?? false))->count();
        $actionAlerts = $this->buildActionAlerts(
            $licensePayload,
            $unassignedStudentsCount,
            $pendingPasswordCount,
            $offlineCount,
            $devices->count(),
            $reportsSubmitted,
            $anomaliesCount
        );

        return [
            'school' => [
                'id' => $school?->id ?? $schoolId,
                'name' => $school?->name ?? 'Sekolah Mitra',
                'npsn' => $school?->npsn ?? '—',
                'city' => $school?->regencyRelation?->name ?? ($school?->city ?: '—'),
                'province' => $school?->provinceRelation?->name ?? ($school?->province ?: '—'),
            ],
            'license' => $licensePayload,
            'kpi' => [
                'teachers_count' => $teachersCount,
                'students_count' => $studentsCount,
                'unassigned_students_count' => $unassignedStudentsCount,
                'pending_password_count' => $pendingPasswordCount,
                'departments_count' => $departmentsCount,
                'classrooms_count' => $classroomsCount,
                'groups_count' => $groupsCount,
                'reports_total' => $reports->count(),
                'reports_submitted' => $reportsSubmitted,
                'reports_revision' => $reportsRevision,
                'reports_graded' => $reportsGraded,
                'reports_draft' => $reportsDraft,
                'average_grade' => $averageGrade,
                'active_media_slots' => $activeMedias->count(),
                'total_media_slots' => $devices->count() * 3,
                'active_irrigation_schedules' => $activeIrrigationSchedules,
                'irrigation_runs_7d' => $irrigationLogs7d->where('action', 'start')->count(),
            ],
            'telemetry_24h_chart' => $telemetry24hChart,
            'lks_status_chart' => $lksStatusChart,
            'lab_usage_7d_chart' => $labUsage7dChart,
            'irrigation_7d_chart' => $irrigation7dChart,
            'classroom_summaries' => $classroomSummaries,
            'fleet_with_slots' => $fleetWithSlots,
            'recent_audit_logs' => $recentAuditLogs,
            'action_alerts' => $actionAlerts,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveLicensePayload(?SchoolLicense $license, Carbon $todayWib): array
    {
        if (! $license) {
            return [
                'status' => 'uninitialized',
                'status_label' => 'Belum Diinisialisasi',
                'license_number' => '—',
                'days_remaining' => 0,
                'expiration_date_label' => '—',
                'is_expiring_soon' => false,
            ];
        }

        $resolved = $this->licenseResolver->resolve($license, $todayWib);
        $status = $resolved['status'];
        $statusLabel = match ($status) {
            SchoolLicense::STATUS_ACTIVE => 'Lisensi Aktif',
            SchoolLicense::STATUS_PENDING => 'Menunggu Periode',
            SchoolLicense::STATUS_EXPIRED => 'Kedaluwarsa',
            default => 'Tidak Diketahui',
        };

        $expDate = $resolved['continuous_expiration_date'] ?? $license->expiration_date;
        $daysRemaining = (int) ($resolved['days_remaining'] ?? 0);

        return [
            'status' => $status,
            'status_label' => $statusLabel,
            'license_number' => $license->license_number ?: '—',
            'days_remaining' => $daysRemaining,
            'expiration_date_label' => $expDate ? $expDate->copy()->timezone('Asia/Jakarta')->format('d/m/Y') : '—',
            'is_expiring_soon' => $status === SchoolLicense::STATUS_ACTIVE && $daysRemaining <= 30,
        ];
    }

    /**
     * Build 24-hour hardware-only telemetry trend chart aggregated per hour.
     *
     * @param  array<int, int>  $deviceIds
     * @return array<string, mixed>
     */
    private function buildTelemetry24hChart(array $deviceIds, Carbon $nowWib): array
    {
        if (empty($deviceIds)) {
            return [
                'has_data' => false,
                'categories' => [],
                'ph' => [],
                'humidity' => [],
                'temperature' => [],
                'ec' => [],
            ];
        }

        $startUtc = $nowWib->copy()->subHours(23)->startOfHour()->utc();
        $readings = TelemetryReading::query()
            ->whereIn('device_id', $deviceIds)
            ->where('provenance', 'hardware')
            ->where('recorded_at', '>=', $startUtc)
            ->orderBy('recorded_at')
            ->get(['ph', 'humidity', 'temperature', 'ec', 'recorded_at']);

        if ($readings->isEmpty()) {
            return [
                'has_data' => false,
                'categories' => [],
                'ph' => [],
                'humidity' => [],
                'temperature' => [],
                'ec' => [],
            ];
        }

        $grouped = $readings->groupBy(
            fn (TelemetryReading $r) => $r->recorded_at->copy()->timezone('Asia/Jakarta')->format('Y-m-d H')
        );

        $categories = [];
        $phSeries = [];
        $humiditySeries = [];
        $tempSeries = [];
        $ecSeries = [];

        for ($i = 23; $i >= 0; $i--) {
            $slotHour = $nowWib->copy()->subHours($i);
            $key = $slotHour->format('Y-m-d H');
            $categories[] = $slotHour->format('H:00');

            /** @var Collection<int, TelemetryReading>|null $bucket */
            $bucket = $grouped->get($key);
            if (! $bucket || $bucket->isEmpty()) {
                $phSeries[] = null;
                $humiditySeries[] = null;
                $tempSeries[] = null;
                $ecSeries[] = null;

                continue;
            }

            $phVals = $bucket->whereNotNull('ph')->pluck('ph')->map(fn ($v) => (float) $v);
            $humVals = $bucket->whereNotNull('humidity')->pluck('humidity')->map(fn ($v) => (float) $v);
            $tempVals = $bucket->whereNotNull('temperature')->pluck('temperature')->map(fn ($v) => (float) $v);
            $ecVals = $bucket->whereNotNull('ec')->pluck('ec')->map(fn ($v) => (float) $v);

            $phSeries[] = $phVals->isNotEmpty() ? round($phVals->avg(), 2) : null;
            $humiditySeries[] = $humVals->isNotEmpty() ? round($humVals->avg(), 1) : null;
            $tempSeries[] = $tempVals->isNotEmpty() ? round($tempVals->avg(), 1) : null;
            $ecSeries[] = $ecVals->isNotEmpty() ? round($ecVals->avg(), 0) : null;
        }

        return [
            'has_data' => true,
            'categories' => $categories,
            'ph' => $phSeries,
            'humidity' => $humiditySeries,
            'temperature' => $tempSeries,
            'ec' => $ecSeries,
        ];
    }

    /**
     * Build 7-day practicum schedule frequency chart and per-device utilization.
     *
     * @param  Collection<int, Device>  $devices
     * @return array<string, mixed>
     */
    private function buildLabUsage7dChart(
        int $schoolId,
        Collection $devices,
        Carbon $startWib,
        Carbon $todayWib
    ): array {
        $schedules = ActivitySchedule::query()
            ->where('school_id', $schoolId)
            ->whereDate('activity_date', '>=', $startWib->toDateString())
            ->whereDate('activity_date', '<=', $todayWib->toDateString())
            ->get(['id', 'device_id', 'activity_date']);

        $byDate = $schedules->groupBy(fn (ActivitySchedule $s) => $s->activity_date?->format('Y-m-d'));
        $categories = [];
        $counts = [];

        for ($d = 0; $d < 7; $d++) {
            $day = $startWib->copy()->addDays($d);
            $categories[] = $day->translatedFormat('d M');
            $counts[] = $byDate->get($day->format('Y-m-d'), collect())->count();
        }

        $byDevice = $schedules->whereNotNull('device_id')->groupBy('device_id');
        $deviceUsage = $devices->map(fn (Device $dev): array => [
            'code' => $dev->code,
            'sessions' => $byDevice->get($dev->id, collect())->count(),
        ])->sortByDesc('sessions')->values()->take(6)->all();

        return [
            'has_data' => $schedules->isNotEmpty(),
            'categories' => $categories,
            'counts' => $counts,
            'device_usage' => $deviceUsage,
        ];
    }

    /**
     * Build 7-day irrigation activity breakdown chart (Manual vs Schedule vs Blocked).
     *
     * @param  Collection<int, IrrigationLog>  $logs
     * @return array<string, mixed>
     */
    private function buildIrrigation7dChart(Collection $logs, Carbon $startWib): array
    {
        $byDate = $logs->groupBy(
            fn (IrrigationLog $log) => $log->started_at?->copy()->timezone('Asia/Jakarta')->format('Y-m-d')
        );

        $categories = [];
        $manual = [];
        $schedule = [];
        $blocked = [];

        for ($d = 0; $d < 7; $d++) {
            $day = $startWib->copy()->addDays($d);
            $key = $day->format('Y-m-d');
            $categories[] = $day->translatedFormat('d M');

            /** @var Collection<int, IrrigationLog> $dayLogs */
            $dayLogs = $byDate->get($key, collect());
            $manual[] = $dayLogs->where('trigger_source', 'manual_web')->where('action', 'start')->count();
            $schedule[] = $dayLogs->where('trigger_source', 'schedule')->where('action', 'start')->count();
            $blocked[] = $dayLogs->where('action', 'blocked')->count();
        }

        return [
            'has_data' => $logs->isNotEmpty(),
            'categories' => $categories,
            'manual' => $manual,
            'schedule' => $schedule,
            'blocked' => $blocked,
        ];
    }

    /**
     * @param  array<string, mixed>  $license
     * @return array<int, array{severity: string, title: string, detail: string, url: string, cta: string}>
     */
    private function buildActionAlerts(
        array $license,
        int $unassignedStudents,
        int $pendingPasswords,
        int $offlineKits,
        int $totalKits,
        int $pendingReports,
        int $anomaliesCount
    ): array {
        $alerts = [];

        if ($license['status'] === 'expired' || $license['status'] === 'uninitialized') {
            $alerts[] = [
                'severity' => 'danger',
                'title' => 'Lisensi LMS Sekolah '.$license['status_label'],
                'detail' => 'Periksa status aktivasi lisensi sekolah agar akses praktikum tetap berjalan.',
                'url' => url('/school/license'),
                'cta' => 'Cek Lisensi',
            ];
        } elseif (! empty($license['is_expiring_soon'])) {
            $alerts[] = [
                'severity' => 'warning',
                'title' => "Lisensi Berakhir {$license['days_remaining']} Hari Lagi",
                'detail' => "Masa aktif berlaku hingga {$license['expiration_date_label']}.",
                'url' => url('/school/license'),
                'cta' => 'Detail Lisensi',
            ];
        }

        if ($anomaliesCount > 0) {
            $alerts[] = [
                'severity' => 'danger',
                'title' => "{$anomaliesCount} Anomali Parameter Sensor Terdeteksi",
                'detail' => 'Data hardware segar menunjukkan parameter di luar ambang batas toleransi.',
                'url' => url('/iot-monitoring'),
                'cta' => 'Buka Monitoring',
            ];
        }

        if ($totalKits > 0 && $offlineKits > 0) {
            $alerts[] = [
                'severity' => 'warning',
                'title' => "{$offlineKits} dari {$totalKits} Unit Trainer Kit Offline",
                'detail' => 'Periksa koneksi daya atau Wi-Fi/Modbus unit kit sebelum jam praktikum dimulai.',
                'url' => url('/trainer-kits'),
                'cta' => 'Cek Armada Kit',
            ];
        }

        if ($unassignedStudents > 0) {
            $alerts[] = [
                'severity' => 'info',
                'title' => "{$unassignedStudents} Siswa Belum Masuk Kelas / Kelompok",
                'detail' => 'Lengkapi penempatan kelas & kelompok agar siswa dapat terjadwal praktikum.',
                'url' => url('/classes'),
                'cta' => 'Atur Kelas',
            ];
        }

        if ($pendingPasswords > 0) {
            $alerts[] = [
                'severity' => 'info',
                'title' => "{$pendingPasswords} Akun Belum Mengganti Sandi Awal",
                'detail' => 'Akun guru/siswa masih berstatus wajib ganti password saat login pertama.',
                'url' => route('master.teachers.index'),
                'cta' => 'Data Guru & Siswa',
            ];
        }

        if ($pendingReports > 0) {
            $alerts[] = [
                'severity' => 'info',
                'title' => "{$pendingReports} Laporan LKS Menunggu Review Guru",
                'detail' => 'Laporan praktikum siswa sudah terkumpul dan siap dinilai.',
                'url' => url('/reports'),
                'cta' => 'Buka Laporan',
            ];
        }

        return $alerts;
    }
}
