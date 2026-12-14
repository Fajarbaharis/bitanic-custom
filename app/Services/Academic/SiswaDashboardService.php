<?php

namespace App\Services\Academic;

use App\Models\ActivitySchedule;
use App\Models\Device;
use App\Models\ModulePracticum;
use App\Models\StudentReport;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Services\Hardware\DeviceAvailabilityResolver;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SiswaDashboardService
{
    public function __construct(
        private readonly DeviceAvailabilityResolver $availabilityResolver
    ) {}

    /**
     * Build student-scoped dashboard metrics, module progress, today's schedule,
     * Trainer Kit live status, recent LKS tasks, and latest graded achievement.
     *
     * @param  Collection<int, Device>  $devices
     * @return array<string, mixed>
     */
    public function build(User $siswa, Collection $devices, Carbon $nowWib): array
    {
        $schoolId = (int) $siswa->effectiveSchoolId();
        $profile = $siswa->profile()->with(['classroom.departmentProgram:id,name,code', 'studentGroup:id,name'])->first();
        $classroomId = $profile?->classroom_id;
        $studentGroupId = $profile?->student_group_id;

        $classroomLabel = $profile?->classroom?->name;
        $departmentLabel = $profile?->classroom?->departmentProgram?->name
            ?? $profile?->department;

        // 1. Modules visible to this school
        $modules = ModulePracticum::forSchool($schoolId)
            ->orderBy('meeting_number')
            ->orderBy('id')
            ->get(['id', 'meeting_number', 'title', 'subtitle', 'duration_minutes', 'badge', 'submission_mode']);

        // 2. Student's own (or group's) practicum reports scoped to these modules
        $reportsQuery = StudentReport::query()
            ->whereIn('module_id', $modules->pluck('id'))
            ->where(function ($q) use ($siswa, $studentGroupId) {
                $q->where('user_id', $siswa->id);
                if ($studentGroupId) {
                    $q->orWhere('student_group_id', $studentGroupId);
                }
            })
            ->latest('updated_at');

        $reports = $reportsQuery->get();
        $reportsByModule = $reports->unique('module_id')->keyBy('module_id');

        $totalModulesCount = $modules->count();
        $completedModulesCount = 0;
        $submittedReportsCount = $reports->whereIn('status', ['submitted', 'graded', 'revision', 'revision_needed'])->count();
        $gradedScores = [];
        $moduleCards = [];
        $nextModule = null;

        foreach ($modules as $mod) {
            /** @var StudentReport|null $rep */
            $rep = $reportsByModule->get($mod->id);
            $status = $rep?->status;

            [$progressPercent, $statusKey, $statusLabel] = match ($status) {
                'graded' => [100, 'graded', 'Selesai'],
                'submitted' => [75, 'submitted', 'Menunggu Nilai'],
                'revision', 'revision_needed' => [50, 'revision', 'Perlu Revisi'],
                'draft' => [25, 'draft', 'Draf'],
                default => [0, 'not_started', 'Belum Dikerjakan'],
            };

            if ($status === 'graded') {
                $completedModulesCount++;
                if ($rep->final_grade !== null) {
                    $gradedScores[] = (float) $rep->final_grade;
                }
            } elseif ($nextModule === null) {
                $nextModule = [
                    'id' => $mod->id,
                    'title' => $mod->title,
                    'meeting_number' => $mod->meeting_number,
                    'status_label' => $statusLabel,
                    'url' => route('modules.show', $mod->id),
                ];
            }

            $moduleCards[] = [
                'id' => $mod->id,
                'meeting_number' => $mod->meeting_number,
                'title' => $mod->title,
                'subtitle' => $mod->subtitle,
                'progress_percent' => $progressPercent,
                'status_key' => $statusKey,
                'status_label' => $statusLabel,
                'score' => $rep?->final_grade !== null ? round((float) $rep->final_grade, 1) : null,
                'url' => route('modules.show', $mod->id),
            ];
        }

        if ($nextModule === null && $modules->isNotEmpty()) {
            $firstMod = $modules->first();
            $nextModule = [
                'id' => $firstMod->id,
                'title' => $firstMod->title,
                'meeting_number' => $firstMod->meeting_number,
                'status_label' => 'Semua Selesai',
                'url' => route('modules.show', $firstMod->id),
            ];
        }

        $progressPercent = $totalModulesCount > 0
            ? (int) round(($completedModulesCount / $totalModulesCount) * 100)
            : 0;

        $averageScore = ! empty($gradedScores)
            ? round(array_sum($gradedScores) / count($gradedScores), 1)
            : ($profile?->average_grade !== null ? round((float) $profile->average_grade, 1) : null);

        $attendancePercent = $profile?->attendance_percent !== null
            ? round((float) $profile->attendance_percent, 1)
            : null;

        // 3. Today's schedules scoped to school & student's classroom/group/participant
        $todayStr = $nowWib->toDateString();
        $todaySchedules = ActivitySchedule::query()
            ->with(['device:id,code,name', 'modulePracticum:id,title'])
            ->where('school_id', $schoolId)
            ->whereDate('activity_date', $todayStr)
            ->where(function ($q) use ($siswa, $classroomId, $studentGroupId) {
                $q->whereHas('participants', fn ($pq) => $pq->where('user_id', $siswa->id));
                if ($classroomId) {
                    $q->orWhere('classroom_id', $classroomId);
                }
                if ($studentGroupId) {
                    $q->orWhere('student_group_id', $studentGroupId);
                }
            })
            ->orderBy('start_time')
            ->limit(5)
            ->get()
            ->map(fn (ActivitySchedule $sch): array => [
                'id' => $sch->id,
                'time_label' => $sch->start_time ? substr((string) $sch->start_time, 0, 5) : '—',
                'title' => $sch->title ?: ($sch->modulePracticum?->title ?? 'Praktikum Terjadwal'),
                'device_code' => $sch->device?->code,
            ])
            ->values()
            ->all();

        // 4. Trainer Kit Status (assigned to today's/upcoming schedule or active school kit)
        $activeKit = null;
        $assignedDeviceId = ActivitySchedule::query()
            ->where('school_id', $schoolId)
            ->whereNotNull('device_id')
            ->whereDate('activity_date', '>=', $todayStr)
            ->where(function ($q) use ($siswa, $classroomId, $studentGroupId) {
                $q->whereHas('participants', fn ($pq) => $pq->where('user_id', $siswa->id));
                if ($classroomId) {
                    $q->orWhere('classroom_id', $classroomId);
                }
                if ($studentGroupId) {
                    $q->orWhere('student_group_id', $studentGroupId);
                }
            })
            ->orderBy('activity_date')
            ->orderBy('start_time')
            ->value('device_id');

        /** @var Device|null $targetDevice */
        $targetDevice = $assignedDeviceId
            ? ($devices->firstWhere('id', $assignedDeviceId) ?? $devices->first())
            : $devices->first();

        if ($targetDevice) {
            $isOnline = $this->availabilityResolver->isOnline($targetDevice, $nowWib);
            $recentReadings = TelemetryReading::query()
                ->where('device_id', $targetDevice->id)
                ->latest('recorded_at')
                ->limit(8)
                ->get(['humidity', 'temperature', 'ph', 'ec', 'provenance', 'recorded_at']);

            $latestReading = $recentReadings->first();
            $sparkline = $recentReadings->reverse()->values()->map(fn (TelemetryReading $r): array => [
                'x' => $r->recorded_at?->copy()->timezone('Asia/Jakarta')->format('H:i') ?? '',
                'y' => $r->humidity !== null ? round((float) $r->humidity, 1) : null,
            ])->filter(fn (array $pt) => $pt['y'] !== null)->values()->all();

            $activeKit = [
                'code' => $targetDevice->code,
                'name' => $targetDevice->name,
                'is_online' => $isOnline,
                'status_label' => $isOnline ? 'Online' : 'Offline',
                'provenance' => $latestReading?->provenance,
                'humidity' => $latestReading?->humidity !== null ? round((float) $latestReading->humidity, 1) : null,
                'temperature' => $latestReading?->temperature !== null ? round((float) $latestReading->temperature, 1) : null,
                'ph' => $latestReading?->ph !== null ? round((float) $latestReading->ph, 1) : null,
                'ec' => $latestReading?->ec !== null ? round((float) $latestReading->ec, 0) : null,
                'recorded_at_label' => $latestReading?->recorded_at
                    ? $latestReading->recorded_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M, H:i').' WIB'
                    : null,
                'sparkline' => $sparkline,
            ];
        }

        // 5. Recent tasks: only modules whose practicum schedule is ongoing/finished OR already has a report
        $nowTimeStr = $nowWib->format('H:i:s');
        $scheduledModuleIds = ActivitySchedule::query()
            ->where('school_id', $schoolId)
            ->whereNotNull('module_practicum_id')
            ->where(function ($q) use ($todayStr, $nowTimeStr) {
                $q->whereDate('activity_date', '<', $todayStr)
                    ->orWhere(function ($todayQ) use ($todayStr, $nowTimeStr) {
                        $todayQ->whereDate('activity_date', '=', $todayStr)
                            ->where(function ($timeQ) use ($nowTimeStr) {
                                $timeQ->whereNull('start_time')
                                    ->orWhere('start_time', '<=', $nowTimeStr);
                            });
                    });
            })
            ->where(function ($q) use ($siswa, $classroomId, $studentGroupId) {
                $q->whereHas('participants', fn ($pq) => $pq->where('user_id', $siswa->id));
                if ($classroomId) {
                    $q->orWhere('classroom_id', $classroomId);
                }
                if ($studentGroupId) {
                    $q->orWhere('student_group_id', $studentGroupId);
                }
            })
            ->pluck('module_practicum_id')
            ->unique()
            ->all();

        $recentTasks = collect($moduleCards)
            ->filter(fn (array $m) => in_array($m['id'], $scheduledModuleIds, true) || $reportsByModule->has($m['id']))
            ->sortBy(fn (array $m) => match ($m['status_key']) {
                'revision' => 0,
                'not_started' => 1,
                'draft' => 2,
                'submitted' => 3,
                default => 4,
            })
            ->take(5)
            ->values()
            ->all();

        // 6. Latest graded achievement
        /** @var StudentReport|null $latestGraded */
        $latestGraded = $reports->first(fn (StudentReport $r) => $r->status === 'graded' && $r->final_grade !== null);
        $latestAchievement = null;
        if ($latestGraded) {
            $gradedModule = $modules->firstWhere('id', $latestGraded->module_id);
            $latestAchievement = [
                'module_title' => $gradedModule?->title ?? 'Praktikum',
                'score' => round((float) $latestGraded->final_grade, 1),
                'competency_status' => $latestGraded->competency_status,
                'feedback' => $latestGraded->teacher_feedback,
                'graded_at_label' => $latestGraded->updated_at
                    ? $latestGraded->updated_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M Y')
                    : '—',
                'report_url' => route('reports.show', $latestGraded->id),
            ];
        }

        return [
            'school_name' => $siswa->school?->name,
            'classroom_label' => $classroomLabel,
            'department_label' => $departmentLabel,
            'group_label' => $profile?->studentGroup?->name,
            'today_label' => $nowWib->translatedFormat('l, d M Y'),
            'progress' => [
                'percent' => $progressPercent,
                'completed_modules' => $completedModulesCount,
                'total_modules' => $totalModulesCount,
                'submitted_reports' => $submittedReportsCount,
                'average_score' => $averageScore,
                'attendance_percent' => $attendancePercent,
            ],
            'next_module' => $nextModule,
            'module_cards' => array_slice($moduleCards, 0, 6),
            'today_schedules' => $todaySchedules,
            'active_kit' => $activeKit,
            'recent_tasks' => $recentTasks,
            'latest_achievement' => $latestAchievement,
        ];
    }
}
