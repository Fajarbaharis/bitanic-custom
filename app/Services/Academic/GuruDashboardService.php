<?php

namespace App\Services\Academic;

use App\Models\ActivitySchedule;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\StudentReport;
use App\Models\User;
use App\Models\UserProfile;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class GuruDashboardService
{
    public function __construct(
        private readonly ScheduleContextResolver $scheduleResolver
    ) {}

    /**
     * Build teacher-scoped dashboard metrics, priority triage alerts,
     * active practicum kits, LKS progress, and classroom summaries.
     *
     * @param  Collection<int, Device>  $devices
     * @param  array<int, array<string, mixed>>  $anomalies
     * @return array<string, mixed>
     */
    public function build(User $guru, Collection $devices, array $anomalies, Carbon $nowWib): array
    {
        $schoolId = (int) $guru->effectiveSchoolId();
        $todayWibStr = $nowWib->toDateString();
        $weekEndWibStr = $nowWib->copy()->addDays(7)->toDateString();

        // 1. Kelas binaan milik guru ini saja
        $classrooms = Classroom::with('departmentProgram:id,code,name')
            ->withCount(['profiles', 'groups'])
            ->where('school_id', $schoolId)
            ->where('homeroom_teacher_id', $guru->id)
            ->orderBy('name')
            ->get();

        $classroomIds = $classrooms->pluck('id')->all();
        $studentsCount = (int) $classrooms->sum('profiles_count');
        $groupsCount = (int) $classrooms->sum('groups_count');

        // 2. Kehadiran & siswa yang belum masuk kelompok di kelas binaan
        $avgAttendance = null;
        $unassignedStudentsCount = 0;

        if (! empty($classroomIds)) {
            $studentProfilesQuery = UserProfile::query()
                ->whereIn('classroom_id', $classroomIds)
                ->whereHas('user', fn ($q) => $q->where('school_id', $schoolId)->where('role', User::ROLE_SISWA));

            $avgRaw = (clone $studentProfilesQuery)
                ->whereNotNull('attendance_percent')
                ->avg('attendance_percent');

            $avgAttendance = $avgRaw !== null ? round((float) $avgRaw, 1) : null;

            $unassignedStudentsCount = (clone $studentProfilesQuery)
                ->whereNull('student_group_id')
                ->count();
        }

        // 3. Jadwal praktikum kelas binaan
        $activeSessions = $this->scheduleResolver->findActiveSchedulesForTeacher($guru, $nowWib);

        $todaySchedules = collect();
        $upcomingWeekCount = 0;
        $nextSchedule = null;

        if (! empty($classroomIds)) {
            $todaySchedules = ActivitySchedule::with(['classroom:id,name', 'studentGroup:id,name', 'device:id,code,name'])
                ->where('school_id', $schoolId)
                ->whereDate('activity_date', $todayWibStr)
                ->whereIn('classroom_id', $classroomIds)
                ->orderBy('start_time')
                ->get()
                ->map(function (ActivitySchedule $sched) use ($nowWib): ActivitySchedule {
                    $status = $this->resolveTodayScheduleStatus($sched, $nowWib);
                    $sched->setAttribute('session_status', $status);

                    return $sched;
                });

            $upcomingWeekCount = ActivitySchedule::query()
                ->where('school_id', $schoolId)
                ->whereIn('classroom_id', $classroomIds)
                ->whereDate('activity_date', '>=', $todayWibStr)
                ->whereDate('activity_date', '<=', $weekEndWibStr)
                ->count();

            $nextSchedule = $todaySchedules->first(fn (ActivitySchedule $s) => $s->getAttribute('session_status') === 'running')
                ?? $todaySchedules->first(fn (ActivitySchedule $s) => $s->getAttribute('session_status') === 'upcoming')
                ?? ActivitySchedule::with(['classroom:id,name', 'device:id,code'])
                    ->where('school_id', $schoolId)
                    ->whereIn('classroom_id', $classroomIds)
                    ->whereDate('activity_date', '>', $todayWibStr)
                    ->orderBy('activity_date')
                    ->orderBy('start_time')
                    ->first();
        }

        // 4. Trainer Kit yang relevan untuk kelas binaan hari ini / sesi aktif
        $relevantDeviceIds = $activeSessions->pluck('device_id')
            ->merge($todaySchedules->pluck('device_id'))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $relevantKits = $devices
            ->whereIn('id', $relevantDeviceIds)
            ->values()
            ->map(function (Device $dev): array {
                $latest = $dev->latestReading;

                return [
                    'id' => $dev->id,
                    'code' => $dev->code,
                    'name' => $dev->name,
                    'is_online' => (bool) $dev->is_online,
                    'last_seen_human' => $dev->last_seen_at ? $dev->last_seen_at->diffForHumans() : 'Belum terhubung',
                    'ph' => $latest?->ph !== null ? (float) $latest->ph : null,
                    'humidity' => $latest?->humidity !== null ? (float) $latest->humidity : null,
                ];
            });

        $relevantKitCodes = $relevantKits->pluck('code')->all();
        $guruAnomalies = collect($anomalies)
            ->filter(fn (array $a) => in_array($a['device'] ?? '', $relevantKitCodes, true))
            ->values()
            ->all();

        // 5. Laporan LKS siswa di kelas binaan
        $reportsGraded = 0;
        $reportsSubmitted = 0;
        $reportsRevision = 0;
        $reportsDraft = 0;
        $averageGrade = null;
        $recentPendingReports = collect();
        $classReportStats = [];

        if (! empty($classroomIds)) {
            $guruReportsBase = StudentReport::query()
                ->whereHas('user', fn ($q) => $q->where('school_id', $schoolId))
                ->whereHas('user.profile', fn ($p) => $p->whereIn('classroom_id', $classroomIds));

            $allClassReports = (clone $guruReportsBase)
                ->with('user.profile:id,user_id,classroom_id')
                ->get(['id', 'user_id', 'status', 'final_grade']);

            $reportsGraded = $allClassReports->where('status', 'graded')->count();
            $reportsSubmitted = $allClassReports->where('status', 'submitted')->count();
            $reportsRevision = $allClassReports->where('status', 'revision')->count();
            $reportsDraft = $allClassReports->where('status', 'draft')->count();

            $gradedWithScores = $allClassReports
                ->where('status', 'graded')
                ->pluck('final_grade')
                ->filter(fn ($g) => $g !== null);

            if ($gradedWithScores->isNotEmpty()) {
                $averageGrade = round((float) $gradedWithScores->avg(), 1);
            }

            foreach ($allClassReports as $rep) {
                $cid = $rep->user?->profile?->classroom_id;
                if (! $cid) {
                    continue;
                }
                $classReportStats[$cid] ??= ['graded' => 0, 'submitted' => 0, 'revision' => 0];
                if (isset($classReportStats[$cid][$rep->status])) {
                    $classReportStats[$cid][$rep->status]++;
                }
            }

            $recentPendingReports = (clone $guruReportsBase)
                ->where('status', 'submitted')
                ->with(['user:id,name', 'user.profile:id,user_id,classroom_id', 'user.profile.classroom:id,name', 'module:id,title,meeting_number'])
                ->latest('updated_at')
                ->take(5)
                ->get();
        }

        // Lampirkan ringkasan LKS per kelas ke objek classroom
        $classrooms = $classrooms->map(function (Classroom $cls) use ($classReportStats): Classroom {
            $stats = $classReportStats[$cls->id] ?? ['graded' => 0, 'submitted' => 0, 'revision' => 0];
            $cls->setAttribute('reports_graded', $stats['graded']);
            $cls->setAttribute('reports_submitted', $stats['submitted']);
            $cls->setAttribute('reports_revision', $stats['revision']);

            return $cls;
        });

        $lksTotalTracked = $reportsGraded + $reportsSubmitted + $reportsRevision + $reportsDraft;
        $lksStatusChart = [
            'labels' => ['Sudah Dinilai', 'Menunggu Nilai', 'Revisi', 'Draft'],
            'counts' => [$reportsGraded, $reportsSubmitted, $reportsRevision, $reportsDraft],
            'has_data' => $lksTotalTracked > 0,
        ];

        // 6. Priority Triage Alerts
        $actionAlerts = [];

        if (count($guruAnomalies) > 0) {
            $firstAnomaly = $guruAnomalies[0];
            $actionAlerts[] = [
                'severity' => 'danger',
                'title' => count($guruAnomalies).' anomali sensor pada kit kelas Anda',
                'detail' => ($firstAnomaly['device'] ?? 'Kit').': '.($firstAnomaly['parameter'] ?? 'Sensor').' '.($firstAnomaly['value'] ?? ''),
                'url' => route('iot.index'),
                'cta' => 'Pantau',
            ];
        }

        if ($reportsSubmitted > 0) {
            $actionAlerts[] = [
                'severity' => 'warning',
                'title' => $reportsSubmitted.' laporan LKS menunggu penilaian',
                'detail' => 'Siswa kelas bimbingan telah mengumpulkan praktikum.',
                'url' => route('reports.index', ['status' => 'submitted']),
                'cta' => 'Nilai',
            ];
        }

        if ($unassignedStudentsCount > 0) {
            $actionAlerts[] = [
                'severity' => 'warning',
                'title' => $unassignedStudentsCount.' siswa belum masuk kelompok',
                'detail' => 'Atur pembagian kelompok praktikum di kelas binaan.',
                'url' => route('classes.index'),
                'cta' => 'Atur',
            ];
        }

        if ($reportsRevision > 0) {
            $actionAlerts[] = [
                'severity' => 'info',
                'title' => $reportsRevision.' laporan dalam status revisi',
                'detail' => 'Menunggu perbaikan dari siswa kelas bimbingan.',
                'url' => route('reports.index', ['status' => 'revision']),
                'cta' => 'Lihat',
            ];
        }

        return [
            'classrooms' => $classrooms,
            'students_count' => $studentsCount,
            'groups_count' => $groupsCount,
            'avg_attendance_percent' => $avgAttendance,
            'unassigned_students_count' => $unassignedStudentsCount,
            'active_sessions' => $activeSessions,
            'today_schedules' => $todaySchedules,
            'upcoming_week_count' => $upcomingWeekCount,
            'next_schedule' => $nextSchedule,
            'relevant_kits' => $relevantKits->all(),
            'pending_reports_count' => $reportsSubmitted,
            'revision_reports_count' => $reportsRevision,
            'graded_reports_count' => $reportsGraded,
            'draft_reports_count' => $reportsDraft,
            'average_grade' => $averageGrade,
            'recent_pending_reports' => $recentPendingReports,
            'lks_status_chart' => $lksStatusChart,
            'action_alerts' => $actionAlerts,
        ];
    }

    private function resolveTodayScheduleStatus(ActivitySchedule $sched, Carbon $nowWib): string
    {
        if (! $sched->start_time || ! $sched->end_time) {
            return 'upcoming';
        }

        $dateStr = $nowWib->toDateString();
        $start = Carbon::parse($dateStr.' '.$sched->start_time, 'Asia/Jakarta');
        $end = Carbon::parse($dateStr.' '.$sched->end_time, 'Asia/Jakarta');

        if ($nowWib->betweenIncluded($start, $end)) {
            return 'running';
        }

        if ($nowWib->greaterThan($end)) {
            return 'finished';
        }

        return 'upcoming';
    }
}
