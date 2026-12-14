<?php

namespace App\Http\Controllers;

use App\Models\ActivitySchedule;
use App\Models\Device;
use App\Models\School;
use App\Models\StudentReport;
use App\Models\UserProfile;
use App\Services\Academic\GuruDashboardService;
use App\Services\Academic\ScheduleContextResolver;
use App\Services\Academic\SchoolAdminDashboardService;
use App\Services\Academic\SiswaDashboardService;
use App\Services\Academic\SuperuserDashboardService;
use App\Services\Agronomy\AgronomicThresholdResolver;
use App\Services\Hardware\DeviceAvailabilityResolver;
use App\Services\License\SchoolLicenseResolver;
use App\Services\Tenancy\SchoolContextResolver;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Display the vocational LMS lab overview dashboard.
     */
    public function index(
        Request $request,
        DeviceAvailabilityResolver $availability,
        AgronomicThresholdResolver $thresholdResolver,
        SchoolContextResolver $contextResolver,
        SchoolLicenseResolver $licenseResolver,
        ScheduleContextResolver $scheduleResolver,
        SchoolAdminDashboardService $schoolAdminService,
        SuperuserDashboardService $superuserDashboardService,
        GuruDashboardService $guruDashboardService,
        SiswaDashboardService $siswaDashboardService
    ): View {
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);

        $targetSchoolId = $context->targetSchoolId;
        $selectedSchoolId = $context->selectedSchoolId;
        $schools = $context->schools;
        $isSuperuser = $context->isSuperuser;

        // 1. Hardware fleet overview scoped to school
        $deviceQuery = Device::with(['latestReading', 'school'])
            ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->orderBy('code');

        $devices = $availability->applyToCollection($deviceQuery->get());
        $onlineKitsCount = $devices->filter(fn (Device $device) => $device->is_online)->count();
        $totalKitsCount = $devices->count();

        foreach ($devices as $device) {
            $device->telemetry_empty = ! $device->latestReading;
            $device->telemetry_provenance_label = $device->latestReading?->provenance
                ? match ($device->latestReading->provenance) {
                    'hardware' => 'Hardware',
                    'simulation' => 'Simulasi',
                    'fixture' => 'Fixture / Data Uji',
                    default => 'Sumber Tidak Diketahui',
                }
            : null;
        }

        // 2. Practicum schedule for today & upcoming (Asia/Jakarta WIB, role-scoped)
        $nowWib = $scheduleResolver->nowWib();
        $todayWibStr = $nowWib->toDateString();

        $upcomingSchedules = $scheduleResolver->getUpcomingSchedulesForUser($user, $targetSchoolId, 6, $nowWib);
        $todaySchedulesList = $scheduleResolver->getTodaySchedulesForUser($user, $targetSchoolId, $nowWib);

        $todaySchedule = $todaySchedulesList->first(fn (ActivitySchedule $s) => $s->getAttribute('session_status') === 'running')
            ?? $todaySchedulesList->first(fn (ActivitySchedule $s) => $s->getAttribute('session_status') === 'upcoming')
            ?? $todaySchedulesList->first()
            ?? $upcomingSchedules->first();

        $isScheduleToday = $todaySchedule?->activity_date
            ? $todaySchedule->activity_date->toDateString() === $todayWibStr
            : false;

        // Lab-wide hourly device occupancy matrix (06:00-17:00 WIB) across the school's Trainer Kits
        $todayLabSchedules = ActivitySchedule::with(['classroom:id,name', 'studentGroup:id,name'])
            ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->whereDate('activity_date', $todayWibStr)
            ->orderBy('start_time')
            ->get(['id', 'device_id', 'classroom_id', 'student_group_id', 'title', 'start_time', 'end_time']);

        $todaySchedulesCount = $todayLabSchedules->count();

        $hourlyAllocations = [];
        foreach ($todayLabSchedules as $sched) {
            if (! $sched->device_id || ! $sched->start_time || ! $sched->end_time) {
                continue;
            }
            $startHour = (int) substr($sched->start_time, 0, 2);
            $endHour = (int) substr($sched->end_time, 0, 2);
            $endMinute = (int) substr($sched->end_time, 3, 2);
            $lastHour = $endMinute > 0 ? $endHour : max($startHour, $endHour - 1);

            $contextSuffix = $sched->classroom?->name
                ? ' — '.$sched->classroom->name.($sched->studentGroup ? ' ('.$sched->studentGroup->name.')' : '')
                : '';

            for ($h = $startHour; $h <= $lastHour; $h++) {
                if ($h >= 6 && $h <= 17) {
                    $hourlyAllocations[$sched->device_id][$h] = [
                        'title' => $sched->title.$contextSuffix,
                        'schedule_id' => $sched->id,
                    ];
                }
            }
        }

        // 3. Student reports count scoped by role
        $isSiswa = (bool) $user?->isSiswa();
        $pendingReportsCount = 0;
        $studentOwnReportsCount = 0;
        $studentReportsNeedingRevisionCount = 0;

        if ($isSiswa) {
            $studentOwnReportsCount = StudentReport::where('user_id', $user->id)
                ->whereIn('status', ['submitted', 'graded', 'revision'])
                ->count();
            $studentReportsNeedingRevisionCount = StudentReport::where('user_id', $user->id)
                ->where('status', 'revision')
                ->count();
        } else {
            $pendingReportsCount = StudentReport::where('status', 'submitted')
                ->when($targetSchoolId, fn ($q) => $q->whereHas('user', fn ($u) => $u->where('school_id', $targetSchoolId)))
                ->count();
        }

        // 4. Evaluate system-wide anomalies (gated to live/fresh telemetry only)
        $thresholds = $thresholdResolver->resolveForSchool($targetSchoolId);
        $phCritLow = (float) ($thresholds['ph']['critical_low'] ?? 5.5);
        $moistureCritLow = (float) ($thresholds['moisture']['critical_low'] ?? 30.0);
        $ecMax = (float) ($thresholds['ec']['ideal_max'] ?? 2200.0);

        $anomalies = [];
        $affectedStationCodes = [];
        $hasFreshHardwareTelemetry = false;

        foreach ($devices as $dev) {
            $latest = $dev->latestReading;
            if (! $latest) {
                continue;
            }

            $freshTimeout = $availability->getTimeoutSeconds($dev);
            $isFresh = $latest->recorded_at && $latest->recorded_at->greaterThanOrEqualTo(now()->subSeconds($freshTimeout));
            $isOnline = (bool) $dev->is_online;
            $isHardware = (bool) $latest->isHardware();

            // Only alert on live/fresh hardware telemetry to avoid false alarms from stale history or fixtures
            if (! $isOnline || ! $isFresh || ! $isHardware) {
                continue;
            }

            $hasFreshHardwareTelemetry = true;

            if ($latest->ph !== null && (float) $latest->ph < $phCritLow) {
                $anomalies[] = [
                    'device' => $dev->code,
                    'bench' => $dev->bench_location ?? $dev->name,
                    'parameter' => 'pH Tanah',
                    'value' => number_format((float) $latest->ph, 2),
                    'severity' => 'critical',
                    'message' => 'Kemasaman masam ekstrem (< '.$phCritLow.'). Risiko keracunan Al/Fe.',
                    'action' => 'Aplikasi dolomit/kapur pertanian 50g/m².',
                    'recorded_at' => $latest->recorded_at,
                    'provenance' => $latest->provenance,
                ];
                $affectedStationCodes[$dev->code] = true;
            }
            if ($latest->humidity !== null && (float) $latest->humidity < $moistureCritLow) {
                $anomalies[] = [
                    'device' => $dev->code,
                    'bench' => $dev->bench_location ?? $dev->name,
                    'parameter' => 'Kadar Lengas',
                    'value' => number_format((float) $latest->humidity, 1).'%',
                    'severity' => 'critical',
                    'message' => 'Tanah mendekati titik layu permanen (< '.$moistureCritLow.'%).',
                    'action' => 'Aktifkan pompa irigasi tetes.',
                    'recorded_at' => $latest->recorded_at,
                    'provenance' => $latest->provenance,
                ];
                $affectedStationCodes[$dev->code] = true;
            }
            if ($latest->ec !== null && (float) $latest->ec > $ecMax) {
                $anomalies[] = [
                    'device' => $dev->code,
                    'bench' => $dev->bench_location ?? $dev->name,
                    'parameter' => 'EC Salinitas',
                    'value' => number_format((float) $latest->ec, 0).' µS/cm',
                    'severity' => 'warning',
                    'message' => 'Salinitas garam pupuk tinggi (> '.$ecMax.' µS/cm).',
                    'action' => 'Lakukan pembilasan air murni (leaching).',
                    'recorded_at' => $latest->recorded_at,
                    'provenance' => $latest->provenance,
                ];
                $affectedStationCodes[$dev->code] = true;
            }
        }
        $affectedStationsCount = count($affectedStationCodes);

        // 5. PRD FR-002 Student Attendance Percentage (role-scoped for privacy)
        if ($isSiswa) {
            $studentAttendance = $user->profile?->attendance_percent !== null
                ? round((float) $user->profile->attendance_percent, 1)
                : null;
            $attendanceDisplayPercent = $studentAttendance;
        } else {
            $avgAttendance = UserProfile::query()
                ->whereHas('user', function ($q) use ($targetSchoolId) {
                    $q->where('role', 'siswa');
                    if ($targetSchoolId) {
                        $q->where('school_id', $targetSchoolId);
                    }
                })
                ->whereNotNull('attendance_percent')
                ->avg('attendance_percent');

            $attendanceDisplayPercent = $avgAttendance !== null ? round((float) $avgAttendance, 1) : null;
        }

        $averageAttendance = $attendanceDisplayPercent;

        $superuserData = null;
        if ($isSuperuser && ! $selectedSchoolId) {
            $superuserData = $superuserDashboardService->build($devices, $anomalies);
        }

        $schoolAdminData = null;
        if ($user && ($user->isAdmin() || ($isSuperuser && $selectedSchoolId)) && $targetSchoolId) {
            $schoolAdminData = $schoolAdminService->build((int) $targetSchoolId, $devices, count($anomalies));
        }

        $guruData = null;
        if ($user && $user->isGuru() && $user->effectiveSchoolId()) {
            $guruData = $guruDashboardService->build($user, $devices, $anomalies, $nowWib);
        }

        $siswaData = null;
        if ($user && $user->isSiswa() && $user->effectiveSchoolId()) {
            $siswaData = $siswaDashboardService->build($user, $devices, $nowWib);
        }

        return view('pages.dashboard.dashboard', [
            'user' => $user,
            'devices' => $devices,
            'activeDevice' => $devices->first(),
            'onlineKitsCount' => $onlineKitsCount,
            'totalKitsCount' => $totalKitsCount,
            'todaySchedule' => $todaySchedule,
            'isScheduleToday' => $isScheduleToday,
            'todaySchedulesCount' => $todaySchedulesCount,
            'todaySchedulesList' => $todaySchedulesList,
            'hourlyAllocations' => $hourlyAllocations,
            'upcomingSchedules' => $upcomingSchedules,
            'pendingReportsCount' => $pendingReportsCount,
            'studentOwnReportsCount' => $studentOwnReportsCount,
            'studentReportsNeedingRevisionCount' => $studentReportsNeedingRevisionCount,
            'anomalies' => $anomalies,
            'affectedStationsCount' => $affectedStationsCount,
            'criticalAlertsCount' => count($anomalies),
            'hasFreshHardwareTelemetry' => $hasFreshHardwareTelemetry,
            'averageAttendance' => $averageAttendance,
            'attendanceDisplayPercent' => $attendanceDisplayPercent,
            'isSuperuser' => $isSuperuser,
            'schools' => $schools,
            'selectedSchoolId' => $selectedSchoolId,
            'superuserData' => $superuserData,
            'schoolAdminData' => $schoolAdminData,
            'guruData' => $guruData,
            'siswaData' => $siswaData,
        ]);
    }
}
