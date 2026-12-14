<?php

namespace App\Http\Controllers\IoT;

use App\Actions\Telemetry\ExportTelemetryCsvAction;
use App\Actions\Telemetry\SimulateBatchTelemetryAction;
use App\Http\Controllers\Controller;
use App\Models\ActivitySchedule;
use App\Models\Device;
use App\Models\School;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Services\Academic\ScheduleContextResolver;
use App\Services\Agronomy\AgronomicThresholdResolver;
use App\Services\Agronomy\AnomalyAlertEvaluator;
use App\Services\Hardware\DeviceAvailabilityResolver;
use App\Services\System\PlatformSimulationService;
use App\Services\Tenancy\SchoolContextResolver;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TelemetryHistoryController extends Controller
{
    /**
     * Display paginated telemetry logs with filters, verified alerts, and honest summaries.
     */
    public function index(
        Request $request,
        AnomalyAlertEvaluator $evaluator,
        AgronomicThresholdResolver $thresholdResolver,
        DeviceAvailabilityResolver $availabilityResolver,
        SchoolContextResolver $contextResolver,
        ScheduleContextResolver $scheduleResolver
    ): View {
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);

        $targetSchoolId = $context->targetSchoolId;
        $selectedSchoolId = $context->selectedSchoolId;
        $schools = $context->schools;
        $isSuperuser = $context->isSuperuser;

        $scheduleScope = $this->resolveUserScheduleWindows($user, $scheduleResolver);

        $devices = Device::query()
            ->when($targetSchoolId, fn ($query) => $query->where('school_id', $targetSchoolId))
            ->when($scheduleScope['isRestricted'], fn ($query) => $query->whereIn('id', empty($scheduleScope['allowedDeviceIds']) ? [-1] : $scheduleScope['allowedDeviceIds']))
            ->orderBy('code')
            ->get();

        $validationError = $this->validateFilterInputs($request);

        $validSelectedDevice = null;
        if ($request->filled('device_id')) {
            $deviceId = $request->query('device_id');
            $validSelectedDevice = $devices->first(fn ($d) => (string) $d->id === (string) $deviceId || $d->code === (string) $deviceId);
        }

        $query = $this->buildFilteredQuery($request, $devices, $thresholdResolver, $validationError)
            ->when($targetSchoolId, fn ($query) => $query->whereHas('device', fn ($deviceQuery) => $deviceQuery->where('school_id', $targetSchoolId)));

        $this->applyRoleScheduleScope($query, $scheduleScope);

        // Active Actionable Alert Semantics:
        // Distinguish active emergencies on fresh hardware readings from historical deviations.
        $activeAlerts = collect();
        $alertDevice = null;
        $isFreshAlert = false;

        $hasDateFilter = $request->filled('start_date') || $request->filled('end_date');

        if (! $hasDateFilter && $validationError === null) {
            $candidateReading = null;

            if ($validSelectedDevice) {
                // Selected station: strictly hardware provenance, latest recorded reading within user scope
                $candidateQuery = TelemetryReading::where('device_id', $validSelectedDevice->id)
                    ->where('provenance', 'hardware')
                    ->whereNotNull('recorded_at')
                    ->latest('recorded_at');
                $this->applyRoleScheduleScope($candidateQuery, $scheduleScope);
                $candidateReading = $candidateQuery->first();
            } else {
                // All stations: strictly hardware provenance among authorized devices
                $deviceIds = $devices->pluck('id')->all();
                if (! empty($deviceIds)) {
                    $candidateQuery = TelemetryReading::whereIn('device_id', $deviceIds)
                        ->where('provenance', 'hardware')
                        ->whereNotNull('recorded_at')
                        ->latest('recorded_at');
                    $this->applyRoleScheduleScope($candidateQuery, $scheduleScope);
                    $candidateReading = $candidateQuery->first();
                }
            }

            if ($candidateReading && $candidateReading->recorded_at && $candidateReading->device) {
                $targetDevice = $candidateReading->device;
                $timeout = $availabilityResolver->getTimeoutSeconds($targetDevice);

                // Freshness check: must be within device availability heartbeat window
                if ($candidateReading->recorded_at->greaterThanOrEqualTo(now()->subSeconds($timeout))) {
                    $deviceSchoolId = $targetDevice->school_id;
                    $alerts = $evaluator->evaluate($candidateReading, $deviceSchoolId);

                    if ($alerts->isNotEmpty()) {
                        $isFreshAlert = true;
                        $activeAlerts = $alerts;
                        $alertDevice = $targetDevice;
                    }
                }
            }
        }

        // Contextual metrics
        $totalLogsCount = (clone $query)->count();
        $totalDevicesCount = $devices->count();
        $onlineDevicesCount = $devices->filter(fn ($d) => $availabilityResolver->isOnline($d))->count();
        $schoolTotalQuery = TelemetryReading::whereIn('device_id', $devices->pluck('id'));
        $this->applyRoleScheduleScope($schoolTotalQuery, $scheduleScope);
        $schoolTotalReadings = $schoolTotalQuery->count();

        $filteredStats = null;
        if ($totalLogsCount > 0) {
            $agg = (clone $query)
                ->reorder()
                ->selectRaw('
                    AVG(ph) as avg_ph, MIN(ph) as min_ph, MAX(ph) as max_ph,
                    AVG(ec) as avg_ec, MIN(ec) as min_ec, MAX(ec) as max_ec,
                    AVG(humidity) as avg_humidity, MIN(humidity) as min_humidity, MAX(humidity) as max_humidity,
                    AVG(temperature) as avg_temp, MIN(temperature) as min_temp, MAX(temperature) as max_temp
                ')
                ->first();

            if ($agg) {
                $filteredStats = [
                    'ph' => ['avg' => $agg->avg_ph, 'min' => $agg->min_ph, 'max' => $agg->max_ph],
                    'ec' => ['avg' => $agg->avg_ec, 'min' => $agg->min_ec, 'max' => $agg->max_ec],
                    'humidity' => ['avg' => $agg->avg_humidity, 'min' => $agg->min_humidity, 'max' => $agg->max_humidity],
                    'temperature' => ['avg' => $agg->avg_temp, 'min' => $agg->min_temp, 'max' => $agg->max_temp],
                ];
            }
        }

        // Selected period label with safe parsing guard
        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $startTime = is_string($request->query('start_time')) && $request->query('start_time') !== ''
            ? substr($request->query('start_time'), 0, 5)
            : null;
        $endTime = is_string($request->query('end_time')) && $request->query('end_time') !== ''
            ? substr($request->query('end_time'), 0, 5)
            : null;
        $selectedRange = $request->query('range', 'all');
        if (! in_array($selectedRange, ['all', '24h', '7d', '30d'], true)) {
            $selectedRange = 'all';
        }
        $periodLabel = 'Semua Riwayat Waktu';

        if ($validationError === null) {
            if ($request->filled('start_date') && $request->filled('end_date')) {
                $startFormatted = Carbon::createFromFormat('Y-m-d', $startDate, 'Asia/Jakarta')->format('d/m/Y');
                $endFormatted = Carbon::createFromFormat('Y-m-d', $endDate, 'Asia/Jakarta')->format('d/m/Y');

                if ($startDate === $endDate && ($startTime || $endTime)) {
                    $timeWindow = ($startTime ?? '00:00').'–'.($endTime ?? '23:59');
                    $periodLabel = "{$startFormatted} · {$timeWindow} (WIB)";
                } else {
                    $startPart = $startFormatted.($startTime ? " {$startTime}" : '');
                    $endPart = $endFormatted.($endTime ? " {$endTime}" : '');
                    $periodLabel = "{$startPart} – {$endPart} (WIB)";
                }
            } elseif ($request->filled('start_date')) {
                $periodLabel = 'Sejak '.Carbon::createFromFormat('Y-m-d', $startDate, 'Asia/Jakarta')->format('d/m/Y')
                    .($startTime ? " {$startTime}" : '').' (WIB)';
            } elseif ($request->filled('end_date')) {
                $periodLabel = 'Sampai '.Carbon::createFromFormat('Y-m-d', $endDate, 'Asia/Jakarta')->format('d/m/Y')
                    .($endTime ? " {$endTime}" : '').' (WIB)';
            } elseif ($selectedRange === '24h') {
                $periodLabel = '24 Jam Terakhir (WIB)';
            } elseif ($selectedRange === '7d') {
                $periodLabel = '7 Hari Terakhir (WIB)';
            } elseif ($selectedRange === '30d') {
                $periodLabel = '30 Hari Terakhir (WIB)';
            }
        } else {
            $periodLabel = 'Filter Tanggal Tidak Valid';
        }

        $readings = $query->paginate($this->resolvePerPage($request, 10))->withQueryString();
        $thresholds = $thresholdResolver->resolveForSchool($targetSchoolId);
        $simulationEnabled = app(PlatformSimulationService::class)->isEnabled();
        $canInspectRaw = $user !== null && ($user->isAdmin() || $user->isSuperuser());
        $canSimulate = $simulationEnabled && $canInspectRaw;

        return view('pages.telemetry.history', [
            'readings' => $readings,
            'devices' => $devices,
            'schools' => $schools,
            'selectedSchoolId' => $targetSchoolId,
            'isSuperuser' => $isSuperuser,
            'alertEvaluator' => $evaluator,
            'thresholdResolver' => $thresholdResolver,
            'thresholds' => $thresholds,
            'filteredStats' => $filteredStats,
            'canSimulate' => $canSimulate,
            'canInspectRaw' => $canInspectRaw,
            'simulationEnabled' => $simulationEnabled,
            'activeAlerts' => $activeAlerts,
            'alertDevice' => $alertDevice,
            'isFreshAlert' => $isFreshAlert,
            'totalLogsCount' => $totalLogsCount,
            'totalDevicesCount' => $totalDevicesCount,
            'onlineDevicesCount' => $onlineDevicesCount,
            'schoolTotalReadings' => $schoolTotalReadings,
            'periodLabel' => $periodLabel,
            'selectedRange' => $selectedRange,
            'selectedDevice' => $request->query('device_id'),
            'startDate' => $startDate,
            'endDate' => $endDate,
            'startTime' => $startTime,
            'endTime' => $endTime,
            'selectedStatus' => $request->query('status', 'all'),
            'selectedProvenance' => $request->query('provenance', 'all'),
            'validationError' => $validationError,
        ]);
    }

    /**
     * Generate realistic simulation telemetry readings from the UI without modifying device heartbeat.
     */
    public function simulate(
        Request $request,
        SchoolContextResolver $contextResolver,
        SimulateBatchTelemetryAction $action,
        PlatformSimulationService $simulationService
    ): RedirectResponse {
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);

        if (! $simulationService->isEnabled()) {
            return redirect()
                ->route('telemetry.history', array_filter([
                    'school_id' => $context->isSuperuser ? $context->selectedSchoolId : null,
                    'device_id' => $request->input('device_id') ?: null,
                ]))
                ->with('error', 'Mode Simulasi Global sedang nonaktif. Aktifkan terlebih dahulu oleh Superuser di menu Pengaturan.');
        }

        $targetSchoolId = $context->targetSchoolId;

        $devicesQuery = Device::query()
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId));

        if ($request->filled('device_id')) {
            $requestedDeviceId = $request->input('device_id');
            $device = Device::where('id', $requestedDeviceId)->orWhere('code', $requestedDeviceId)->first();

            if (! $device) {
                abort(404, 'Unit Trainer Kit tidak ditemukan.');
            }

            if ($targetSchoolId !== null && (int) $device->school_id !== (int) $targetSchoolId) {
                abort(403, 'Akses ditolak: Anda tidak berwenang mensimulasikan perangkat milik sekolah lain.');
            }

            $targetDevices = collect([$device]);
        } else {
            $targetDevices = (clone $devicesQuery)->where('is_active', true)->get();
            if ($targetDevices->isEmpty()) {
                $targetDevices = $devicesQuery->get();
            }
        }

        if ($targetDevices->isEmpty()) {
            return redirect()
                ->route('telemetry.history', array_filter(['school_id' => $context->isSuperuser ? $context->selectedSchoolId : null]))
                ->with('error', 'Belum ada unit Trainer Kit terdaftar untuk dijalankan simulasi.');
        }

        $createdCount = $action->execute($targetDevices, 10);

        return redirect()
            ->route('telemetry.history', array_filter([
                'school_id' => $context->isSuperuser ? $context->selectedSchoolId : null,
                'device_id' => $request->input('device_id') ?: null,
            ]))
            ->with('success', "{$createdCount} rekaman telemetri berhasil disimulasikan (Asal Data: Simulasi).");
    }

    /**
     * Export filtered telemetry history into clean CSV file.
     */
    public function exportCsv(
        Request $request,
        ExportTelemetryCsvAction $action,
        AgronomicThresholdResolver $thresholdResolver,
        SchoolContextResolver $contextResolver,
        ScheduleContextResolver $scheduleResolver
    ): StreamedResponse {
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);

        $targetSchoolId = $context->targetSchoolId;
        $selectedSchoolId = $context->selectedSchoolId;
        $isSuperuser = $context->isSuperuser;

        $validationError = $this->validateFilterInputs($request);
        if ($validationError) {
            abort(422, $validationError);
        }

        $scheduleScope = $this->resolveUserScheduleWindows($user, $scheduleResolver);

        $devices = Device::query()
            ->when($targetSchoolId, fn ($query) => $query->where('school_id', $targetSchoolId))
            ->when($scheduleScope['isRestricted'], fn ($query) => $query->whereIn('id', empty($scheduleScope['allowedDeviceIds']) ? [-1] : $scheduleScope['allowedDeviceIds']))
            ->orderBy('code')
            ->get();

        $query = $this->buildFilteredQuery($request, $devices, $thresholdResolver, $validationError)
            ->when($targetSchoolId, fn ($query) => $query->whereHas('device', fn ($deviceQuery) => $deviceQuery->where('school_id', $targetSchoolId)));

        $this->applyRoleScheduleScope($query, $scheduleScope);

        $filename = 'bitanic-telemetry-'.now()->setTimezone('Asia/Jakarta')->format('Ymd_His').'.csv';

        return $action->execute($query, $filename, $targetSchoolId);
    }

    /**
     * Resolve allowed schedule time windows for Guru and Siswa roles.
     *
     * @return array{isRestricted: bool, allowedDeviceIds: array<int>, windows: array<int, array{device_id: int, start: Carbon, end: Carbon}>}
     */
    protected function resolveUserScheduleWindows(?User $user, ScheduleContextResolver $scheduleResolver): array
    {
        if (! $user || (! $user->isGuru() && ! $user->isSiswa())) {
            return [
                'isRestricted' => false,
                'allowedDeviceIds' => [],
                'windows' => [],
            ];
        }

        if ($user->isGuru()) {
            $schedules = ActivitySchedule::query()
                ->when($user->school_id, fn (Builder $q) => $q->where('school_id', $user->school_id))
                ->whereNotNull('device_id')
                ->whereHas('classroom', fn (Builder $q) => $q->where('homeroom_teacher_id', $user->id))
                ->get();
        } else {
            $schedules = $scheduleResolver
                ->scopeQueryForStudent(ActivitySchedule::query(), $user)
                ->whereNotNull('device_id')
                ->get();
        }

        $windows = [];
        $allowedDeviceIds = [];

        foreach ($schedules as $schedule) {
            $bounds = $scheduleResolver->resolveSessionWindowUtc($schedule);
            if ($bounds === null || ! $schedule->device_id) {
                continue;
            }
            $deviceId = (int) $schedule->device_id;
            $allowedDeviceIds[] = $deviceId;
            $windows[] = [
                'device_id' => $deviceId,
                'start' => $bounds['start'],
                'end' => $bounds['end'],
            ];
        }

        return [
            'isRestricted' => true,
            'allowedDeviceIds' => array_values(array_unique($allowedDeviceIds)),
            'windows' => $windows,
        ];
    }

    /**
     * Apply fail-closed schedule time window scoping onto a TelemetryReading query.
     *
     * @param  array{isRestricted: bool, allowedDeviceIds: array<int>, windows: array<int, array{device_id: int, start: Carbon, end: Carbon}>}  $scheduleScope
     */
    protected function applyRoleScheduleScope(Builder $query, array $scheduleScope): void
    {
        if (! $scheduleScope['isRestricted']) {
            return;
        }

        $windows = $scheduleScope['windows'];
        if (empty($windows)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $schedQuery) use ($windows): void {
            foreach ($windows as $w) {
                $schedQuery->orWhere(function (Builder $sub) use ($w): void {
                    $sub->where('device_id', $w['device_id'])
                        ->where('recorded_at', '>=', $w['start'])
                        ->where('recorded_at', '<=', $w['end']);
                });
            }
        });
    }

    /**
     * Validate incoming HTTP filter inputs strictly before any parsing.
     */
    protected function validateFilterInputs(Request $request): ?string
    {
        $validator = Validator::make($request->query(), [
            'device_id' => ['nullable', 'string', 'max:50'],
            'start_date' => ['nullable', 'string', 'max:15'],
            'end_date' => ['nullable', 'string', 'max:15'],
            'start_time' => ['nullable', 'string', 'max:10'],
            'end_time' => ['nullable', 'string', 'max:10'],
            'status' => ['nullable', 'in:all,normal,anomaly'],
            'provenance' => ['nullable', 'in:all,hardware,simulation,fixture'],
            'range' => ['nullable', 'in:all,24h,7d,30d'],
            'school_id' => ['nullable', 'integer'],
        ], [
            'status.in' => 'Pilihan status kondisi tidak valid.',
            'provenance.in' => 'Pilihan asal data tidak valid.',
            'range.in' => 'Pilihan rentang cepat tidak valid.',
        ]);

        if ($validator->fails()) {
            return $validator->errors()->first();
        }

        $startDate = $request->query('start_date');
        $endDate = $request->query('end_date');
        $startTime = $request->query('start_time');
        $endTime = $request->query('end_time');

        if ($startDate !== null && $startDate !== '') {
            if (! $this->isValidCalendarDate($startDate)) {
                return 'Format tanggal mulai tidak valid (harus YYYY-MM-DD dengan tanggal kalender yang benar).';
            }
        }

        if ($endDate !== null && $endDate !== '') {
            if (! $this->isValidCalendarDate($endDate)) {
                return 'Format tanggal akhir tidak valid (harus YYYY-MM-DD dengan tanggal kalender yang benar).';
            }
        }

        if ($startTime !== null && $startTime !== '') {
            if (! $this->isValidTimeString($startTime)) {
                return 'Format jam mulai tidak valid (harus HH:MM).';
            }
            if ($startDate === null || $startDate === '') {
                return 'Filter jam mulai harus disertai Dari Tanggal (WIB).';
            }
        }

        if ($endTime !== null && $endTime !== '') {
            if (! $this->isValidTimeString($endTime)) {
                return 'Format jam akhir tidak valid (harus HH:MM).';
            }
            if ($endDate === null || $endDate === '') {
                return 'Filter jam akhir harus disertai Sampai Tanggal (WIB).';
            }
        }

        if ($startDate !== null && $startDate !== '' && $endDate !== null && $endDate !== '') {
            if ($startDate > $endDate) {
                return 'Tanggal mulai tidak boleh melebihi tanggal akhir.';
            }

            if ($startDate === $endDate && $startTime !== null && $startTime !== '' && $endTime !== null && $endTime !== '') {
                if ($this->normalizeTimeString($startTime) > $this->normalizeTimeString($endTime, true)) {
                    return 'Jam mulai tidak boleh melebihi jam akhir pada tanggal yang sama.';
                }
            }
        }

        return null;
    }

    /**
     * Validate that a string matches YYYY-MM-DD and represents a real calendar date.
     */
    protected function isValidCalendarDate(mixed $date): bool
    {
        if (! is_string($date) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/', $date)) {
            return false;
        }

        [$year, $month, $day] = explode('-', $date);

        return checkdate((int) $month, (int) $day, (int) $year);
    }

    /**
     * Validate that a string matches HH:MM or HH:MM:SS in 24-hour format.
     */
    protected function isValidTimeString(mixed $time): bool
    {
        return is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time) === 1;
    }

    protected function normalizeTimeString(string $time, bool $endBoundary = false): string
    {
        if (strlen($time) === 8) {
            return $time;
        }

        return $endBoundary ? "{$time}:59" : "{$time}:00";
    }

    /**
     * Build base query with incoming HTTP filters, multi-school canonical thresholds, and fail-closed security.
     *
     * @param  Collection<int, Device>  $devices
     * @return Builder<TelemetryReading>
     */
    protected function buildFilteredQuery(
        Request $request,
        Collection $devices,
        AgronomicThresholdResolver $thresholdResolver,
        ?string $validationError = null
    ): Builder {
        $query = TelemetryReading::with('device')
            ->orderByDesc('recorded_at')
            ->orderByDesc('id');

        if ($validationError !== null) {
            // Fail closed on invalid inputs (do not return unexpected or broadened data)
            return $query->whereRaw('1 = 0');
        }

        // 1. Device filter with fail-closed IDOR check
        if ($request->filled('device_id')) {
            $deviceId = $request->query('device_id');
            $validDevice = $devices->first(fn ($d) => (string) $d->id === (string) $deviceId || $d->code === (string) $deviceId);
            if ($validDevice) {
                $query->where('device_id', $validDevice->id);
            } else {
                // Cross-school IDOR attempt: requested device does not belong to authorized school
                return $query->whereRaw('1 = 0');
            }
        }

        // 2. Date & optional time filtering with Asia/Jakarta (WIB) conversion to UTC
        if ($request->filled('start_date')) {
            try {
                $startTime = $request->filled('start_time')
                    ? $this->normalizeTimeString((string) $request->query('start_time'))
                    : '00:00:00';
                $startUtc = Carbon::createFromFormat('Y-m-d H:i:s', $request->query('start_date').' '.$startTime, 'Asia/Jakarta')->setTimezone('UTC');
                $query->where('recorded_at', '>=', $startUtc);
            } catch (\Throwable) {
                return $query->whereRaw('1 = 0');
            }
        }

        if ($request->filled('end_date')) {
            try {
                $endTime = $request->filled('end_time')
                    ? $this->normalizeTimeString((string) $request->query('end_time'), true)
                    : '23:59:59';
                $endUtc = Carbon::createFromFormat('Y-m-d H:i:s', $request->query('end_date').' '.$endTime, 'Asia/Jakarta')->setTimezone('UTC');
                $query->where('recorded_at', '<=', $endUtc);
            } catch (\Throwable) {
                return $query->whereRaw('1 = 0');
            }
        }

        // 2b. Quick time range preset when explicit dates are not provided
        if (! $request->filled('start_date') && ! $request->filled('end_date')) {
            $range = $request->query('range', 'all');
            if ($range === '24h') {
                $query->where('recorded_at', '>=', now()->subHours(24));
            } elseif ($range === '7d') {
                $query->where('recorded_at', '>=', now()->subDays(7));
            } elseif ($range === '30d') {
                $query->where('recorded_at', '>=', now()->subDays(30));
            }
        }

        // 3. Provenance filter
        $provenance = $request->query('provenance', 'all');
        if (in_array($provenance, ['hardware', 'simulation', 'fixture'], true)) {
            $query->where('provenance', $provenance);
        }

        // 4. Condition status filter matching canonical threshold resolver per device owning school
        $status = $request->query('status', 'all');
        if (in_array($status, ['anomaly', 'normal'], true)) {
            $schoolGroups = $devices->groupBy(fn ($d) => $d->school_id ?? 0);

            if ($schoolGroups->isEmpty()) {
                return $query->whereRaw('1 = 0');
            }

            $query->where(function (Builder $statusQuery) use ($schoolGroups, $thresholdResolver, $status) {
                foreach ($schoolGroups as $schoolId => $schoolDevices) {
                    $deviceIds = $schoolDevices->pluck('id')->all();
                    if (empty($deviceIds)) {
                        continue;
                    }

                    $thresholds = $thresholdResolver->resolveForSchool($schoolId ?: null);

                    $statusQuery->orWhere(function (Builder $sub) use ($deviceIds, $thresholds, $status) {
                        $sub->whereIn('device_id', $deviceIds);
                        if ($status === 'anomaly') {
                            $this->applyAnomalySqlCondition($sub, $thresholds);
                        } else {
                            $this->applyNormalSqlCondition($sub, $thresholds);
                        }
                    });
                }
            });
        }

        return $query;
    }

    /**
     * Apply anomaly condition matching canonical AnomalyAlertEvaluator thresholds.
     *
     * @param  array<string, array<string, mixed>>  $thresholds
     */
    protected function applyAnomalySqlCondition(Builder $query, array $thresholds): void
    {
        $query->where(function (Builder $q) use ($thresholds) {
            $q->where(function ($sub) {
                $sub->whereNotNull('threshold_flags')
                    ->where('threshold_flags', '!=', '[]')
                    ->where('threshold_flags', '!=', '{}');
            })
                ->orWhere(fn ($sub) => $sub->whereNotNull('ph')->where(fn ($s) => $s->where('ph', '<', (float) ($thresholds['ph']['ideal_min'] ?? 6.0))->orWhere('ph', '>', (float) ($thresholds['ph']['ideal_max'] ?? 7.2))))
                ->orWhere(fn ($sub) => $sub->whereNotNull('ec')->where(fn ($s) => $s->where('ec', '<', (float) ($thresholds['ec']['ideal_min'] ?? 1000.0))->orWhere('ec', '>', (float) ($thresholds['ec']['ideal_max'] ?? 2200.0))))
                ->orWhere(fn ($sub) => $sub->whereNotNull('humidity')->where(fn ($s) => $s->where('humidity', '<', (float) ($thresholds['moisture']['ideal_min'] ?? 45.0))->orWhere('humidity', '>', (float) ($thresholds['moisture']['ideal_max'] ?? 65.0))))
                ->orWhere(fn ($sub) => $sub->whereNotNull('temperature')->where(fn ($s) => $s->where('temperature', '<', (float) ($thresholds['temperature']['ideal_min'] ?? 22.0))->orWhere('temperature', '>', (float) ($thresholds['temperature']['ideal_max'] ?? 29.0))))
                ->orWhere(fn ($sub) => $sub->whereNotNull('nitrogen')->where(fn ($s) => $s->where('nitrogen', '<', (float) ($thresholds['nitrogen']['ideal_min'] ?? 40.0))->orWhere('nitrogen', '>', (float) ($thresholds['nitrogen']['ideal_max'] ?? 120.0))))
                ->orWhere(fn ($sub) => $sub->whereNotNull('phosphorus')->where(fn ($s) => $s->where('phosphorus', '<', (float) ($thresholds['phosphorus']['ideal_min'] ?? 25.0))->orWhere('phosphorus', '>', (float) ($thresholds['phosphorus']['ideal_max'] ?? 60.0))))
                ->orWhere(fn ($sub) => $sub->whereNotNull('potassium')->where(fn ($s) => $s->where('potassium', '<', (float) ($thresholds['potassium']['ideal_min'] ?? 100.0))->orWhere('potassium', '>', (float) ($thresholds['potassium']['ideal_max'] ?? 200.0))));
        });
    }

    /**
     * Apply normal condition matching canonical AnomalyAlertEvaluator thresholds.
     *
     * @param  array<string, array<string, mixed>>  $thresholds
     */
    protected function applyNormalSqlCondition(Builder $query, array $thresholds): void
    {
        $query->where(function (Builder $q) use ($thresholds) {
            // 1. Must not have stored anomaly threshold flags
            $q->where(function ($sub) {
                $sub->whereNull('threshold_flags')
                    ->orWhere('threshold_flags', '[]')
                    ->orWhere('threshold_flags', '{}');
            });

            // 2. Must have at least one measured parameter (not empty/all-null)
            $q->where(function ($sub) {
                $sub->whereNotNull('ph')
                    ->orWhereNotNull('ec')
                    ->orWhereNotNull('humidity')
                    ->orWhereNotNull('temperature')
                    ->orWhereNotNull('nitrogen')
                    ->orWhereNotNull('phosphorus')
                    ->orWhereNotNull('potassium');
            });

            // 3. All non-null parameters must fall within ideal range
            $q->where(fn ($sub) => $sub->whereNull('ph')->orWhereBetween('ph', [(float) ($thresholds['ph']['ideal_min'] ?? 6.0), (float) ($thresholds['ph']['ideal_max'] ?? 7.2)]))
                ->where(fn ($sub) => $sub->whereNull('ec')->orWhereBetween('ec', [(float) ($thresholds['ec']['ideal_min'] ?? 1000.0), (float) ($thresholds['ec']['ideal_max'] ?? 2200.0)]))
                ->where(fn ($sub) => $sub->whereNull('humidity')->orWhereBetween('humidity', [(float) ($thresholds['moisture']['ideal_min'] ?? 45.0), (float) ($thresholds['moisture']['ideal_max'] ?? 65.0)]))
                ->where(fn ($sub) => $sub->whereNull('temperature')->orWhereBetween('temperature', [(float) ($thresholds['temperature']['ideal_min'] ?? 22.0), (float) ($thresholds['temperature']['ideal_max'] ?? 29.0)]))
                ->where(fn ($sub) => $sub->whereNull('nitrogen')->orWhereBetween('nitrogen', [(float) ($thresholds['nitrogen']['ideal_min'] ?? 40.0), (float) ($thresholds['nitrogen']['ideal_max'] ?? 120.0)]))
                ->where(fn ($sub) => $sub->whereNull('phosphorus')->orWhereBetween('phosphorus', [(float) ($thresholds['phosphorus']['ideal_min'] ?? 25.0), (float) ($thresholds['phosphorus']['ideal_max'] ?? 60.0)]))
                ->where(fn ($sub) => $sub->whereNull('potassium')->orWhereBetween('potassium', [(float) ($thresholds['potassium']['ideal_min'] ?? 100.0), (float) ($thresholds['potassium']['ideal_max'] ?? 200.0)]));
        });
    }
}
