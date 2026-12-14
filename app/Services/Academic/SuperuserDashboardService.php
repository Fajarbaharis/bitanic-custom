<?php

namespace App\Services\Academic;

use App\Models\ActivitySchedule;
use App\Models\AuditLog;
use App\Models\Classroom;
use App\Models\Device;
use App\Models\School;
use App\Models\StudentReport;
use App\Models\TelemetryReading;
use App\Models\TrainerKitInventory;
use App\Models\User;
use App\Services\License\SchoolLicenseResolver;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SuperuserDashboardService
{
    public function __construct(
        private readonly SchoolLicenseResolver $licenseResolver
    ) {}

    /**
     * Build comprehensive platform-wide operational, licensing, inventory, telemetry,
     * and audit metrics for the Superuser Dashboard (5-zone layout, no maps).
     *
     * @param  Collection<int, Device>  $devices
     * @param  array<int, array<string, mixed>>  $anomalies
     * @return array<string, mixed>
     */
    public function build(Collection $devices, array $anomalies = []): array
    {
        $nowWib = Carbon::now('Asia/Jakarta');
        $todayWib = $nowWib->copy()->startOfDay();
        $sevenDaysAgoWib = $todayWib->copy()->subDays(6);

        \Illuminate\Database\Eloquent\Collection::make($devices->all())
            ->loadMissing(['school:id,name', 'trainerKitInventory:id,device_id,serial_number,status,warranty_expiration_date', 'latestReading']);

        // 1. Schools & License Resolution
        $allSchools = School::with([
            'license.terms',
            'provinceRelation:code,name',
            'regencyRelation:code,name',
        ])->withCount(['devices', 'classrooms'])->orderBy('name')->get();

        $schoolUsers = User::query()
            ->whereIn('role', ['guru', 'siswa', 'admin', 'admin_sekolah'])
            ->whereNotNull('school_id')
            ->get(['id', 'school_id', 'role', 'name', 'is_active']);

        $usersBySchool = $schoolUsers->groupBy('school_id');
        $devicesBySchool = $devices->groupBy('school_id');

        $activeLicenses = 0;
        $pendingLicenses = 0;
        $expiringSoonLicenses = 0;
        $expiredLicenses = 0;
        $uninitializedLicenses = 0;
        $schoolsWithoutAdmin = 0;

        $licenseAttentionList = [];
        $schoolSummaries = $allSchools->map(function (School $school) use (
            $todayWib,
            $usersBySchool,
            $devicesBySchool,
            &$activeLicenses,
            &$pendingLicenses,
            &$expiringSoonLicenses,
            &$expiredLicenses,
            &$uninitializedLicenses,
            &$schoolsWithoutAdmin,
            &$licenseAttentionList
        ): array {
            $license = $school->license;
            $resolution = $license ? $this->licenseResolver->resolve($license, $todayWib) : null;
            $status = $resolution['status'] ?? 'uninitialized';
            $daysRemaining = $resolution['days_remaining'] ?? null;

            $statusLabel = match ($status) {
                'active' => 'Aktif',
                'pending' => 'Menunggu',
                'expired' => 'Kedaluwarsa',
                default => 'Belum Diinisialisasi',
            };

            match ($status) {
                'active' => $activeLicenses++,
                'pending' => $pendingLicenses++,
                'expired' => $expiredLicenses++,
                default => $uninitializedLicenses++,
            };

            $isExpiringSoon = $status === 'active' && $daysRemaining !== null && $daysRemaining <= 30;
            if ($isExpiringSoon) {
                $expiringSoonLicenses++;
            }

            /** @var Collection<int, User> $sUsers */
            $sUsers = $usersBySchool->get($school->id, collect());
            $teachersCount = $sUsers->where('role', 'guru')->where('is_active', true)->count();
            $studentsCount = $sUsers->where('role', 'siswa')->where('is_active', true)->count();
            $admins = $sUsers->whereIn('role', ['admin', 'admin_sekolah'])->where('is_active', true);

            if ($school->status === 'active' && $admins->isEmpty()) {
                $schoolsWithoutAdmin++;
            }

            /** @var Collection<int, Device> $sDevices */
            $sDevices = $devicesBySchool->get($school->id, collect());
            $onlineDevicesCount = $sDevices->filter(fn (Device $d) => (bool) ($d->is_online ?? false))->count();

            $provinceName = $school->provinceRelation?->name ?? ($school->province ?: 'Lainnya');
            $cityName = $school->regencyRelation?->name ?? ($school->city ?: '—');

            $row = [
                'id' => $school->id,
                'name' => $school->name,
                'npsn' => $school->npsn ?: '—',
                'status' => $school->status,
                'province' => $provinceName,
                'city' => $cityName,
                'admin_name' => $admins->first()?->name ?? 'Belum ada admin',
                'has_admin' => $admins->isNotEmpty(),
                'teachers_count' => $teachersCount,
                'students_count' => $studentsCount,
                'classrooms_count' => (int) $school->classrooms_count,
                'devices_total' => $sDevices->count(),
                'devices_online' => $onlineDevicesCount,
                'license_status' => $status,
                'license_status_label' => $statusLabel,
                'license_number' => $license?->license_number ?? '—',
                'days_remaining' => $daysRemaining,
                'is_expiring_soon' => $isExpiringSoon,
                'workspace_url' => route('master.schools.show', $school->id),
                'dashboard_url' => url('/?school_id='.$school->id),
            ];

            if (in_array($status, ['expired', 'uninitialized', 'pending'], true) || $isExpiringSoon) {
                $licenseAttentionList[] = $row;
            }

            return $row;
        })->values();

        // Top 5 Provinces (Replaces geographic map)
        $totalSchoolsCount = $allSchools->count();
        $topProvinces = $schoolSummaries
            ->groupBy('province')
            ->map(function (Collection $group, string $province) use ($totalSchoolsCount): array {
                $count = $group->count();

                return [
                    'name' => $province,
                    'count' => $count,
                    'pct' => $totalSchoolsCount > 0 ? round(($count / $totalSchoolsCount) * 100, 1) : 0,
                ];
            })
            ->sortByDesc('count')
            ->values()
            ->take(5)
            ->all();

        // 2. Ecosystem & User Totals
        $activeSchoolsCount = $allSchools->where('status', 'active')->count();
        $totalTeachers = User::where('role', 'guru')->where('is_active', true)->count();
        $totalStudents = User::where('role', 'siswa')->where('is_active', true)->count();
        $totalSchoolAdmins = User::whereIn('role', ['admin', 'admin_sekolah'])->where('is_active', true)->count();
        $totalClassrooms = Classroom::count();

        // 3. Inventory & Fleet Health
        $inventories = TrainerKitInventory::all(['id', 'status', 'device_id', 'school_id', 'warranty_expiration_date']);
        $inventoryRegistered = $inventories->where('status', TrainerKitInventory::STATUS_REGISTERED)->count();
        $inventorySoldOrAssigned = $inventories->whereIn('status', [
            TrainerKitInventory::STATUS_SOLD,
            TrainerKitInventory::STATUS_ASSIGNED,
        ])->count();
        $inventoryActivated = $inventories->where('status', TrainerKitInventory::STATUS_ACTIVATED)->count();
        $inventoryMaintenance = $inventories->where('status', TrainerKitInventory::STATUS_MAINTENANCE)->count();

        $devicesOnlineCount = $devices->filter(fn (Device $d) => (bool) ($d->is_online ?? false))->count();
        $devicesOfflineCount = max(0, $devices->count() - $devicesOnlineCount);

        $hardware24hDevicesCount = TelemetryReading::query()
            ->where('provenance', 'hardware')
            ->where('recorded_at', '>=', $nowWib->copy()->subHours(24)->utc())
            ->distinct('device_id')
            ->count('device_id');

        // 6 Priority Fleet Chips for Zone 1 (offline/anomaly first, then latest seen)
        $fleetCards = $devices
            ->sortBy(function (Device $d): array {
                $isOnline = (bool) ($d->is_online ?? false);
                $ts = $d->latestReading?->recorded_at?->timestamp ?? 0;

                return [$isOnline ? 1 : 0, -$ts];
            })
            ->take(6)
            ->map(fn (Device $d): array => [
                'id' => $d->id,
                'code' => $d->code,
                'name' => $d->name,
                'school_name' => $d->school?->name ?? 'Belum terikat sekolah',
                'is_online' => (bool) ($d->is_online ?? false),
                'last_seen_human' => $d->latestReading?->recorded_at
                    ? $d->latestReading->recorded_at->diffForHumans()
                    : 'Belum ada transmisi',
                'provenance' => $d->latestReading?->provenance,
            ])
            ->values()
            ->all();

        // Full Fleet Table for Zone 4
        $fleetTable = $devices->map(function (Device $d): array {
            $latest = $d->latestReading;
            $inv = $d->trainerKitInventory;

            return [
                'id' => $d->id,
                'code' => $d->code,
                'name' => $d->name,
                'school_name' => $d->school?->name ?? 'Belum terikat sekolah',
                'school_id' => $d->school_id,
                'is_online' => (bool) ($d->is_online ?? false),
                'last_seen_human' => $latest?->recorded_at
                    ? $latest->recorded_at->diffForHumans()
                    : 'Belum ada transmisi',
                'provenance' => $latest?->provenance,
                'serial_number' => $inv?->serial_number ?? '—',
                'inventory_status' => $inv?->status ?? 'unlinked',
                'warranty_date' => $inv?->warranty_expiration_date?->format('d/m/Y') ?? '—',
            ];
        })->values()->all();

        // 4. Priority Triage Action Alerts (Zone 1 Right)
        $actionAlerts = $this->buildActionAlerts(
            $expiredLicenses,
            $expiringSoonLicenses,
            $uninitializedLicenses,
            $devicesOfflineCount,
            $devices->count(),
            $inventorySoldOrAssigned,
            $schoolsWithoutAdmin,
            count($anomalies)
        );

        // 5. Charts (Zone 3)
        $telemetry7dChart = $this->buildTelemetry7dChart($sevenDaysAgoWib);
        $licenseDonutChart = [
            'has_data' => $totalSchoolsCount > 0,
            'labels' => ['Aktif', 'Menunggu', 'Kedaluwarsa', 'Belum Diinisialisasi'],
            'counts' => [$activeLicenses, $pendingLicenses, $expiredLicenses, $uninitializedLicenses],
            'top_provinces' => $topProvinces,
        ];
        $schoolActivity7dChart = $this->buildSchoolActivity7dChart($allSchools, $sevenDaysAgoWib);
        $inventoryStatusChart = [
            'has_data' => $devices->isNotEmpty() || $inventories->isNotEmpty(),
            'labels' => ['Online', 'Offline', 'Stok / Terdaftar', 'Siap Aktivasi', 'Maintenance'],
            'counts' => [
                $devicesOnlineCount,
                $devicesOfflineCount,
                $inventoryRegistered,
                $inventorySoldOrAssigned,
                $inventoryMaintenance,
            ],
        ];

        // 6. Global Audit Trail (Zone 5 Right)
        $recentAuditLogs = AuditLog::query()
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

        return [
            'kpi' => [
                'total_schools' => $totalSchoolsCount,
                'active_schools' => $activeSchoolsCount,
                'inactive_schools' => max(0, $totalSchoolsCount - $activeSchoolsCount),
                'total_teachers' => $totalTeachers,
                'total_students' => $totalStudents,
                'total_school_admins' => $totalSchoolAdmins,
                'total_classrooms' => $totalClassrooms,
                'active_licenses' => $activeLicenses,
                'pending_licenses' => $pendingLicenses,
                'expiring_soon_licenses' => $expiringSoonLicenses,
                'expired_licenses' => $expiredLicenses,
                'uninitialized_licenses' => $uninitializedLicenses,
                'total_inventories' => $inventories->count(),
                'inventory_registered' => $inventoryRegistered,
                'inventory_sold_or_assigned' => $inventorySoldOrAssigned,
                'inventory_activated' => $inventoryActivated,
                'inventory_maintenance' => $inventoryMaintenance,
                'hardware_24h_devices' => $hardware24hDevicesCount,
            ],
            'fleet_cards' => $fleetCards,
            'fleet_table' => $fleetTable,
            'action_alerts' => $actionAlerts,
            'telemetry_7d_chart' => $telemetry7dChart,
            'license_donut_chart' => $licenseDonutChart,
            'school_activity_7d_chart' => $schoolActivity7dChart,
            'inventory_status_chart' => $inventoryStatusChart,
            'license_attention_list' => array_slice($licenseAttentionList, 0, 8),
            'school_summaries' => $schoolSummaries->all(),
            'recent_audit_logs' => $recentAuditLogs,
        ];
    }

    /**
     * Build 7-day hardware vs simulation telemetry volume chart (WIB daily).
     *
     * @return array<string, mixed>
     */
    private function buildTelemetry7dChart(Carbon $sevenDaysAgoWib): array
    {
        $readings = TelemetryReading::query()
            ->where('recorded_at', '>=', $sevenDaysAgoWib->copy()->utc())
            ->get(['provenance', 'recorded_at']);

        $days = collect(range(0, 6))->map(fn (int $offset) => $sevenDaysAgoWib->copy()->addDays($offset));
        $grouped = $readings->groupBy(
            fn (TelemetryReading $r) => $r->recorded_at->copy()->timezone('Asia/Jakarta')->toDateString()
        );

        $categories = [];
        $hardwareCounts = [];
        $simulationCounts = [];

        foreach ($days as $day) {
            $key = $day->toDateString();
            $categories[] = $day->locale('id')->translatedFormat('D, d M');
            /** @var Collection<int, TelemetryReading> $dayItems */
            $dayItems = $grouped->get($key, collect());
            $hardwareCounts[] = $dayItems->where('provenance', 'hardware')->count();
            $simulationCounts[] = $dayItems->where('provenance', 'simulation')->count();
        }

        return [
            'has_data' => $readings->isNotEmpty(),
            'categories' => $categories,
            'hardware' => $hardwareCounts,
            'simulation' => $simulationCounts,
        ];
    }

    /**
     * Build 7-day national practicum sessions & LKS submissions chart.
     *
     * @param  Collection<int, School>  $allSchools
     * @return array<string, mixed>
     */
    private function buildSchoolActivity7dChart(Collection $allSchools, Carbon $sevenDaysAgoWib): array
    {
        $schedules = ActivitySchedule::query()
            ->whereDate('activity_date', '>=', $sevenDaysAgoWib->toDateString())
            ->whereDate('activity_date', '<=', $sevenDaysAgoWib->copy()->addDays(6)->toDateString())
            ->get(['id', 'school_id', 'activity_date']);

        $reports = StudentReport::query()
            ->where('updated_at', '>=', $sevenDaysAgoWib->copy()->utc())
            ->whereIn('status', ['submitted', 'graded'])
            ->get(['id', 'updated_at']);

        $days = collect(range(0, 6))->map(fn (int $offset) => $sevenDaysAgoWib->copy()->addDays($offset));
        $schedulesByDate = $schedules->groupBy(fn (ActivitySchedule $s) => $s->activity_date->toDateString());
        $reportsByDate = $reports->groupBy(fn (StudentReport $r) => $r->updated_at->copy()->timezone('Asia/Jakarta')->toDateString());

        $categories = [];
        $scheduleSeries = [];
        $reportSeries = [];

        foreach ($days as $day) {
            $key = $day->toDateString();
            $categories[] = $day->locale('id')->translatedFormat('D');
            $scheduleSeries[] = $schedulesByDate->get($key, collect())->count();
            $reportSeries[] = $reportsByDate->get($key, collect())->count();
        }

        $activeSchools7d = $schedules->pluck('school_id')->filter()->unique()->count();

        return [
            'has_data' => $schedules->isNotEmpty() || $reports->isNotEmpty(),
            'categories' => $categories,
            'schedules' => $scheduleSeries,
            'reports' => $reportSeries,
            'active_schools_7d' => $activeSchools7d,
            'total_schools' => $allSchools->count(),
        ];
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function buildActionAlerts(
        int $expiredLicenses,
        int $expiringSoonLicenses,
        int $uninitializedLicenses,
        int $offlineCount,
        int $totalDevices,
        int $pendingActivationCount,
        int $schoolsWithoutAdmin,
        int $anomaliesCount
    ): array {
        $alerts = [];

        if ($expiredLicenses > 0) {
            $alerts[] = [
                'severity' => 'danger',
                'title' => $expiredLicenses.' sekolah berlisensi kedaluwarsa',
                'detail' => 'Akses guru dan siswa terblokir hingga lisensi diperpanjang.',
                'cta' => 'Perpanjang',
                'url' => route('master.licenses.index'),
            ];
        }

        if ($uninitializedLicenses > 0) {
            $alerts[] = [
                'severity' => 'warning',
                'title' => $uninitializedLicenses.' sekolah belum memiliki lisensi',
                'detail' => 'Perlu inisialisasi paket lisensi LMS agar sekolah dapat beroperasi.',
                'cta' => 'Inisialisasi',
                'url' => route('master.licenses.index'),
            ];
        }

        if ($expiringSoonLicenses > 0) {
            $alerts[] = [
                'severity' => 'warning',
                'title' => $expiringSoonLicenses.' lisensi berakhir dalam ≤ 30 hari',
                'detail' => 'Siapkan perpanjangan termin agar operasional lab tidak terganggu.',
                'cta' => 'Cek Lisensi',
                'url' => route('master.licenses.index'),
            ];
        }

        if ($anomaliesCount > 0) {
            $alerts[] = [
                'severity' => 'danger',
                'title' => $anomaliesCount.' anomali sensor hardware aktif',
                'detail' => 'Parameter tanah melewati ambang batas pada telemetri terbaru.',
                'cta' => 'Pantau',
                'url' => url('/telemetry/history'),
            ];
        }

        if ($totalDevices > 0 && $offlineCount > 0) {
            $alerts[] = [
                'severity' => $offlineCount === $totalDevices ? 'danger' : 'warning',
                'title' => $offlineCount.' dari '.$totalDevices.' Trainer Kit sedang offline',
                'detail' => 'Belum mengirim heartbeat dalam batas timeout koneksi.',
                'cta' => 'Cek Armada',
                'url' => route('master.trainer-kits.index'),
            ];
        }

        if ($pendingActivationCount > 0) {
            $alerts[] = [
                'severity' => 'info',
                'title' => $pendingActivationCount.' unit inventori menunggu aktivasi',
                'detail' => 'Unit berstatus terjual/ditugaskan namun belum diaktivasi di sekolah.',
                'cta' => 'Aktivasi',
                'url' => route('master.trainer-kits.index'),
            ];
        }

        if ($schoolsWithoutAdmin > 0) {
            $alerts[] = [
                'severity' => 'info',
                'title' => $schoolsWithoutAdmin.' sekolah aktif belum punya Admin Sekolah',
                'detail' => 'Tambahkan akun Admin Sekolah agar manajemen rombel mandiri berjalan.',
                'cta' => 'Kelola',
                'url' => route('master.schools.index'),
            ];
        }

        return $alerts;
    }
}
