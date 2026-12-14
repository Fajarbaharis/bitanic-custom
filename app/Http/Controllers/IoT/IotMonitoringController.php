<?php

namespace App\Http\Controllers\IoT;

use App\Actions\Agronomy\SetActiveSensorSlotAction;
use App\Http\Controllers\Controller;
use App\Models\ActivitySchedule;
use App\Models\Device;
use App\Models\School;
use App\Models\TelemetryReading;
use App\Models\User;
use App\Services\Academic\ScheduleContextResolver;
use App\Services\Agronomy\AgronomicThresholdResolver;
use App\Services\Hardware\DeviceAvailabilityResolver;
use App\Services\PlantConditionEvaluator;
use App\Services\System\PlatformSimulationService;
use App\Services\Tenancy\SchoolContextResolver;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class IotMonitoringController extends Controller
{
    /**
     * Display the real-time vocational IoT workstation (7-in-1 Modbus & Relay Controls).
     */
    public function index(
        Request $request,
        DeviceAvailabilityResolver $resolver,
        AgronomicThresholdResolver $thresholdResolver,
        SchoolContextResolver $contextResolver,
        PlantConditionEvaluator $plantEvaluator,
        ScheduleContextResolver $scheduleResolver,
        PlatformSimulationService $simulationService
    ): View {
        $isSimulationMode = $simulationService->isEnabled();
        $deviceId = $request->query('device_id');
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);
        $targetSchoolId = $context->targetSchoolId;
        $isSuperuser = $context->isSuperuser;
        $schoolId = $user?->effectiveSchoolId();

        $isGuru = (bool) ($user && $user->isGuru());
        $isSiswa = (bool) ($user && $user->isSiswa());
        $allowedDeviceIds = [];
        $isGuruBlockedBySchedule = false;
        $guruBlockedDeviceCode = null;
        $isSiswaBlockedBySchedule = false;
        $siswaBlockedDeviceCode = null;

        $query = Device::query()
            ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId));

        if ($isGuru) {
            $teacherActiveSchedules = $scheduleResolver->findActiveSchedulesForTeacher($user);
            $allowedDeviceIds = $teacherActiveSchedules->pluck('device_id')
                ->filter()
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($deviceId) {
                $requestedDevice = (clone $query)
                    ->where(fn ($q) => $q->where('id', $deviceId)->orWhere('code', $deviceId))
                    ->first();

                if (! $requestedDevice || ! in_array((int) $requestedDevice->id, $allowedDeviceIds, true)) {
                    $isGuruBlockedBySchedule = true;
                    $guruBlockedDeviceCode = $requestedDevice?->code;
                }
            } elseif ($allowedDeviceIds === []) {
                $isGuruBlockedBySchedule = true;
            }

            $query->whereIn('id', $isGuruBlockedBySchedule ? [-1] : $allowedDeviceIds);
        } elseif ($isSiswa) {
            $nowWib = $scheduleResolver->nowWib();
            $studentActiveQuery = ActivitySchedule::whereDate('activity_date', $nowWib->toDateString())
                ->whereNotNull('device_id')
                ->where('start_time', '<=', $nowWib->format('H:i:s'))
                ->where('end_time', '>=', $nowWib->format('H:i:s'));
            $scheduleResolver->scopeQueryForStudent($studentActiveQuery, $user);

            $allowedDeviceIds = $studentActiveQuery->pluck('device_id')
                ->filter()
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($deviceId) {
                $requestedDevice = (clone $query)
                    ->where(fn ($q) => $q->where('id', $deviceId)->orWhere('code', $deviceId))
                    ->first();

                if (! $requestedDevice || ! in_array((int) $requestedDevice->id, $allowedDeviceIds, true)) {
                    $isSiswaBlockedBySchedule = true;
                    $siswaBlockedDeviceCode = $requestedDevice?->code;
                }
            } elseif ($allowedDeviceIds === []) {
                $isSiswaBlockedBySchedule = true;
            }

            $query->whereIn('id', $isSiswaBlockedBySchedule ? [-1] : $allowedDeviceIds);
        }

        $allRawDevices = (clone $query)->orderBy('code')->get();
        $allDevices = $resolver->applyToCollection($allRawDevices);
        $activeSchedulesByDeviceId = $scheduleResolver->findActiveMapForDevices(
            $allDevices->pluck('id'),
            $targetSchoolId
        );

        $studentRecommendedSchedule = null;
        if ($isSiswa && ! $isSiswaBlockedBySchedule) {
            $studentRecommendedSchedule = $scheduleResolver->findActiveNowForStudent($user);
        }

        if ($deviceId) {
            $activeDevice = (clone $query)->where(function ($q) use ($deviceId) {
                $q->where('id', $deviceId)->orWhere('code', $deviceId);
            })->first();
        } elseif ($studentRecommendedSchedule?->device_id) {
            $activeDevice = (clone $query)->where('id', $studentRecommendedSchedule->device_id)->first()
                ?? (clone $query)->where('is_active', true)->first();
        } else {
            $activeDevice = (clone $query)->where('is_active', true)->first();
        }

        // Fallback: first active device, or first device, or null if no devices exist (unless schedule-blocked)
        if (! $activeDevice && ! $isGuruBlockedBySchedule && ! $isSiswaBlockedBySchedule) {
            $activeDevice = (clone $query)->where('is_active', true)->first() ?? (clone $query)->first();
        }

        $activeDeviceSchedule = $activeDevice
            ? ($activeSchedulesByDeviceId->get($activeDevice->id)
                ?? $scheduleResolver->findActiveNowForDevice($activeDevice->id, $activeDevice->school_id))
            : null;
        $sessionWindow = $this->resolveMonitoringSessionWindow($user, $activeDeviceSchedule, $scheduleResolver);

        $requestedSlotRaw = $request->query('media_slot');
        $requestedSlot = in_array((string) $requestedSlotRaw, ['1', '2', '3'], true) ? (int) $requestedSlotRaw : null;
        $selectedMediaSlot = $requestedSlot ?? $activeDeviceSchedule?->media_slot ?? $activeDevice?->active_media_slot;

        if ($activeDevice) {
            if ($isSimulationMode) {
                $simulationService->tickAllActiveDevices();
            }

            $activeDevice = $resolver->applyToDevice($activeDevice);
            $isDeviceOnline = (bool) $activeDevice->is_online;

            $slotHasTaggedReadings = $selectedMediaSlot !== null
                && $this->scopeReadingsToSessionWindow(
                    TelemetryReading::where('device_id', $activeDevice->id)->where('media_slot', $selectedMediaSlot),
                    $sessionWindow
                )->exists();

            $readingScope = $this->scopeReadingsToSessionWindow(
                TelemetryReading::where('device_id', $activeDevice->id)
                    ->when($selectedMediaSlot !== null, fn ($q) => $q->where('media_slot', $selectedMediaSlot)),
                $sessionWindow
            );

            $latest = (clone $readingScope)->latest('recorded_at')->first();
            $recentReadings = (clone $readingScope)
                ->latest('recorded_at')
                ->take(8)
                ->get();
            $trends = $this->computeTelemetryTrends($latest, $recentReadings->skip(1)->first());
        } else {
            $isDeviceOnline = false;
            $slotHasTaggedReadings = false;
            $latest = null;
            $recentReadings = collect();
            $trends = [];
        }

        $freshTimeout = $activeDevice ? $resolver->getTimeoutSeconds($activeDevice) : 900;
        $isTelemetryFresh = $latest && $latest->recorded_at
            && $latest->recorded_at->greaterThanOrEqualTo(now()->subSeconds($freshTimeout));

        $isLive = (bool) ($isDeviceOnline && $isTelemetryFresh && $latest?->isHardware());
        $isSimulatedLive = (bool) ($isSimulationMode && $latest?->isSimulation());
        $canEvaluateCondition = $isLive || $isSimulatedLive;
        $hasTelemetry = $latest !== null;

        $t = [
            'nitrogen' => $latest?->nitrogen !== null ? (float) $latest->nitrogen : null,
            'phosphorus' => $latest?->phosphorus !== null ? (float) $latest->phosphorus : null,
            'potassium' => $latest?->potassium !== null ? (float) $latest->potassium : null,
            'ph' => $latest?->ph !== null ? (float) $latest->ph : null,
            'ec' => $latest?->ec !== null ? (float) $latest->ec : null,
            'temperature' => $latest?->temperature !== null ? (float) $latest->temperature : null,
            'humidity' => $latest?->humidity !== null ? (float) $latest->humidity : null,
            'flow_rate' => $latest?->flow_rate !== null ? (float) $latest->flow_rate : null,
            'recorded_at' => $latest?->recorded_at?->diffForHumans() ?? 'Belum Ada Transmisi Data',
            'has_telemetry' => $hasTelemetry,
            'is_live' => $isLive,
            'is_simulated_live' => $isSimulatedLive,
            'is_fresh' => $isTelemetryFresh,
            'is_online' => $isDeviceOnline,
            'provenance' => $latest?->provenance,
            'provenance_label' => $latest?->provenance ? match ($latest->provenance) {
                'hardware' => 'Hardware',
                'simulation' => 'Simulasi',
                'fixture' => 'Fixture / Data Uji',
                default => 'Tidak Diketahui',
            } : null,
        ];

        $mediaContext = $activeDevice
            ? $plantEvaluator->resolveForDevice($activeDevice, $latest, $activeDeviceSchedule, $selectedMediaSlot)
            : ['media' => null, 'total_plots' => 0, 'evaluations' => [], 'resolution_mode' => null];

        $mediaSlotContexts = $activeDevice
            ? $plantEvaluator->resolveSlotContextsForDevice($activeDevice, $activeDeviceSchedule)
            : [];

        $effectiveMediaSlot = $selectedMediaSlot ?? $mediaContext['media']?->media_slot;

        // Resolve authoritative contextual thresholds (CropType > SoilType > SchoolSetting > Defaults)
        $thresholdSchoolId = $activeDevice?->school_id ?? ($isSuperuser ? $targetSchoolId : ($schoolId ?? School::query()->where('status', 'active')->orderBy('id')->value('id')));
        $thresholds = $thresholdResolver->resolveForContext($thresholdSchoolId, $mediaContext['media']);
        $thresholdSource = $thresholdResolver->describeContextSource($thresholdSchoolId, $mediaContext['media']);
        $evaluations = $thresholdResolver->evaluateAll($t, $thresholds);

        // Dynamic anomaly alerts are evaluated only when live hardware telemetry OR active simulation mode runs.
        $alerts = [];
        if ($canEvaluateCondition) {
            if ($t['ph'] !== null && $t['ph'] < ($thresholds['ph']['critical_low'] ?? 5.5)) {
                $alerts[] = [
                    'id' => 'alert-ph',
                    'severity' => 'critical',
                    'title' => 'Kemasaman Tanah Masam Ekstrem',
                    'value' => number_format($t['ph'], 2).' pH',
                    'threshold' => 'Ideal: '.$thresholds['ph']['ideal_min'].' – '.$thresholds['ph']['ideal_max'].' pH',
                    'message' => 'Tingkat kemasaman tanah berada di bawah batas toleransi hortikultura, menghambat penyerapan unsur fosfor.',
                    'agronomic_action' => 'Aplikasi kapur pertanian / dolomit dengan dosis 50 gr/m² dan hentikan pupuk berbasis amonium.',
                ];
            }
            if ($t['humidity'] !== null && $t['humidity'] < ($thresholds['moisture']['critical_low'] ?? 30.0)) {
                $alerts[] = [
                    'id' => 'alert-moisture',
                    'severity' => 'critical',
                    'title' => 'Kelembapan Tanah Rendah (Titik Layu)',
                    'value' => number_format($t['humidity'], 1).'%',
                    'threshold' => 'Ideal: '.$thresholds['moisture']['ideal_min'].' – '.$thresholds['moisture']['ideal_max'].'%',
                    'message' => 'Tanah mendekati titik layu permanen. Tanaman berisiko dehidrasi seluler dalam beberapa jam.',
                    'agronomic_action' => 'Aktifkan pompa irigasi tetes segera selama 15 menit pada bedengan uji.',
                ];
            }
            if ($t['ec'] !== null && $t['ec'] > ($thresholds['ec']['ideal_max'] ?? 2200)) {
                $alerts[] = [
                    'id' => 'alert-ec',
                    'severity' => 'warning',
                    'title' => 'Salinitas Nutrisi Tanah Tinggi',
                    'value' => number_format($t['ec'], 0).' µS/cm',
                    'threshold' => 'Ideal: '.$thresholds['ec']['ideal_min'].' – '.$thresholds['ec']['ideal_max'].' µS/cm',
                    'message' => 'Konsentrasi garam larut pupuk berlebih, berisiko menyebabkan plasmolisis perakaran.',
                    'agronomic_action' => 'Lakukan pembilasan air murni (leaching) tanpa penambahan pekatan pupuk.',
                ];
            }
        }

        // Soil Health Index (null if neither hardware live nor active simulation)
        $healthScore = $thresholdResolver->calculateHealthScore($t, $thresholds, $canEvaluateCondition);

        // Summary counts for strip inspection
        $normalCount = 0;
        $warningCount = 0;
        if ($hasTelemetry) {
            foreach ($evaluations as $key => $eval) {
                $readingVal = match ($key) {
                    'ph' => $t['ph'],
                    'moisture' => $t['humidity'],
                    'ec' => $t['ec'],
                    'temperature' => $t['temperature'],
                    'nitrogen' => $t['nitrogen'],
                    'phosphorus' => $t['phosphorus'],
                    'potassium' => $t['potassium'],
                    default => null,
                };
                if ($readingVal !== null) {
                    $eval['is_optimal'] ? $normalCount++ : $warningCount++;
                }
            }
        }

        $relaysState = (array) ($activeDevice?->relays_state ?? []);
        $activeActuatorsCount = count(array_filter($relaysState, fn ($v) => (bool) $v));

        $requestedRange = (string) $request->query('range', 'live');
        $canSelectChartRange = $sessionWindow === null;
        $chartRange = ($canSelectChartRange && in_array($requestedRange, ['live', '1h', '6h', '24h'], true))
            ? $requestedRange
            : 'live';

        $chartData = $this->buildChartDataForRange($activeDevice, $selectedMediaSlot, $sessionWindow, $chartRange);

        $sparklineReadings = $activeDevice
            ? $this->scopeReadingsToSessionWindow(
                TelemetryReading::where('device_id', $activeDevice->id)
                    ->when($selectedMediaSlot !== null, fn ($q) => $q->where('media_slot', $selectedMediaSlot))
                    ->when(! $sessionWindow, fn ($q) => $q->where('recorded_at', '>=', now()->subHours(6))),
                $sessionWindow
            )
                ->orderBy('recorded_at')
                ->get(['recorded_at', 'ph', 'humidity', 'ec', 'temperature', 'nitrogen', 'phosphorus', 'potassium'])
            : collect();
        $cardSparklines = $this->buildCardSparklines($sparklineReadings);
        $sparklineScopeLabel = ($sessionWindow && $activeDeviceSchedule?->start_time)
            ? 'Sesi '.substr((string) $activeDeviceSchedule->start_time, 0, 5).'–'.substr((string) ($activeDeviceSchedule->end_time ?? ''), 0, 5).' WIB'
            : '6 jam terakhir';

        return view('pages.iot.monitoring', [
            'activeDevice' => $activeDevice,
            'devices' => $allDevices,
            'telemetry' => $t,
            'alerts' => $alerts,
            'criticalAlertsCount' => count(array_filter($alerts, fn ($a) => $a['severity'] === 'critical')),
            'healthScore' => $healthScore,
            'recentReadings' => $recentReadings,
            'trends' => $trends,
            'cardSparklines' => $cardSparklines,
            'sparklineScopeLabel' => $sparklineScopeLabel,
            'normalParamsCount' => $normalCount,
            'warningParamsCount' => $warningCount,
            'activeActuatorsCount' => $activeActuatorsCount,
            'chartData' => $chartData,
            'thresholds' => $thresholds,
            'thresholdSource' => $thresholdSource,
            'evaluations' => $evaluations,
            'activeMedia' => $mediaContext['media'],
            'deviceMediasCount' => $mediaContext['total_plots'],
            'mediaEvaluations' => $mediaContext['evaluations'],
            'mediaResolutionMode' => $mediaContext['resolution_mode'] ?? null,
            'selectedMediaSlot' => $effectiveMediaSlot,
            'requestedMediaSlot' => $requestedSlot,
            'slotHasTaggedReadings' => $slotHasTaggedReadings,
            'mediaSlotContexts' => $mediaSlotContexts,
            'relaysState' => $relaysState,
            'isLive' => $isLive,
            'isSimulationMode' => $isSimulationMode,
            'isSimulatedLive' => $isSimulatedLive,
            'hasTelemetry' => $hasTelemetry,
            'selectedSchoolId' => $context->selectedSchoolId,
            'activeDeviceSchedule' => $activeDeviceSchedule,
            'activeSchedulesByDeviceId' => $activeSchedulesByDeviceId,
            'studentRecommendedSchedule' => $studentRecommendedSchedule,
            'isGuruBlockedBySchedule' => $isGuruBlockedBySchedule,
            'guruBlockedDeviceCode' => $guruBlockedDeviceCode,
            'isSiswaBlockedBySchedule' => $isSiswaBlockedBySchedule,
            'siswaBlockedDeviceCode' => $siswaBlockedDeviceCode,
            'chartRange' => $chartRange,
            'canSelectChartRange' => $canSelectChartRange,
        ]);
    }

    /**
     * Synchronize the selected drawer slot (Laci 1..3) on /iot-monitoring with devices.active_media_slot.
     */
    public function switchActiveSlot(
        Request $request,
        SetActiveSensorSlotAction $action,
        SchoolContextResolver $contextResolver
    ): RedirectResponse {
        $user = $request->user();
        if (! $user) {
            abort(403);
        }

        if (! in_array($user->role, ['superuser', 'admin', 'admin_sekolah', 'super_admin_sekolah'], true)) {
            abort(403, 'Perubahan laci aktif sensor fisik hanya dapat dilakukan melalui Mode Kiosk (PIN) atau Admin.');
        }

        $context = $contextResolver->resolve($request, $user);
        $targetSchoolId = $context->targetSchoolId ?? $user->effectiveSchoolId();

        if (! $targetSchoolId) {
            abort(403, 'Konteks sekolah aktif tidak ditemukan.');
        }

        $validated = $request->validate([
            'device_id' => [
                'required',
                'integer',
                Rule::exists('devices', 'id')->where('school_id', $targetSchoolId)->where('is_active', true),
            ],
            'media_slot' => ['required', 'integer', 'in:1,2,3'],
        ], [
            'device_id.required' => 'Perangkat Trainer Kit wajib ditentukan.',
            'device_id.exists' => 'Perangkat tidak ditemukan atau bukan milik sekolah Anda.',
            'media_slot.required' => 'Laci media tanam wajib dipilih.',
            'media_slot.in' => 'Slot laci media harus berupa Laci 1, Laci 2, atau Laci 3.',
        ]);

        $deviceId = (int) $validated['device_id'];
        $mediaSlot = (int) $validated['media_slot'];

        $device = $action->execute((int) $targetSchoolId, $deviceId, $mediaSlot);

        return redirect()
            ->route('iot.index', array_filter([
                'device_id' => $device->id,
                'media_slot' => $mediaSlot,
                'school_id' => $user->isSuperuser() ? $targetSchoolId : null,
            ]))
            ->with('success', "Probe sensor {$device->code} kini diarahkan ke Laci {$mediaSlot}.");
    }

    /**
     * Lightweight JSON polling endpoint for live /iot-monitoring auto-refresh.
     */
    public function liveTelemetry(
        Request $request,
        DeviceAvailabilityResolver $resolver,
        AgronomicThresholdResolver $thresholdResolver,
        SchoolContextResolver $contextResolver,
        PlantConditionEvaluator $plantEvaluator,
        ScheduleContextResolver $scheduleResolver,
        PlatformSimulationService $simulationService
    ): JsonResponse {
        $isSimulationMode = $simulationService->isEnabled();
        $deviceId = $request->query('device_id');
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);
        $targetSchoolId = $context->targetSchoolId;

        $query = Device::query()
            ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId));

        if ($user && $user->isGuru()) {
            $allowedDeviceIds = $scheduleResolver->findActiveSchedulesForTeacher($user)
                ->pluck('device_id')
                ->filter()
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($deviceId) {
                $requestedDevice = (clone $query)
                    ->where(fn ($q) => $q->where('id', $deviceId)->orWhere('code', $deviceId))
                    ->first();

                if (! $requestedDevice || ! in_array((int) $requestedDevice->id, $allowedDeviceIds, true)) {
                    return response()->json([
                        'message' => 'Akses pemantauan alat hanya tersedia saat jadwal praktikum kelas Anda sedang berlangsung.',
                    ], 403);
                }
            }

            if ($allowedDeviceIds === []) {
                return response()->json([
                    'has_device' => false,
                    'blocked_by_schedule' => true,
                    'is_simulation_mode' => $isSimulationMode,
                ]);
            }

            $query->whereIn('id', $allowedDeviceIds);
        } elseif ($user && $user->isSiswa()) {
            $nowWib = $scheduleResolver->nowWib();
            $studentActiveQuery = ActivitySchedule::whereDate('activity_date', $nowWib->toDateString())
                ->whereNotNull('device_id')
                ->where('start_time', '<=', $nowWib->format('H:i:s'))
                ->where('end_time', '>=', $nowWib->format('H:i:s'));
            $scheduleResolver->scopeQueryForStudent($studentActiveQuery, $user);

            $allowedDeviceIds = $studentActiveQuery->pluck('device_id')
                ->filter()
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->values()
                ->all();

            if ($deviceId) {
                $requestedDevice = (clone $query)
                    ->where(fn ($q) => $q->where('id', $deviceId)->orWhere('code', $deviceId))
                    ->first();

                if (! $requestedDevice || ! in_array((int) $requestedDevice->id, $allowedDeviceIds, true)) {
                    return response()->json([
                        'message' => 'Akses pemantauan alat hanya tersedia saat jadwal praktikum kelas atau kelompok Anda sedang berlangsung.',
                    ], 403);
                }
            }

            if ($allowedDeviceIds === []) {
                return response()->json([
                    'has_device' => false,
                    'blocked_by_schedule' => true,
                    'is_simulation_mode' => $isSimulationMode,
                ]);
            }

            $query->whereIn('id', $allowedDeviceIds);
        }

        $activeDevice = $deviceId
            ? (clone $query)->where(fn ($q) => $q->where('id', $deviceId)->orWhere('code', $deviceId))->first()
            : (clone $query)->where('is_active', true)->first() ?? (clone $query)->first();

        if (! $activeDevice) {
            return response()->json(['has_device' => false, 'is_simulation_mode' => $isSimulationMode]);
        }

        if ($isSimulationMode) {
            $simulationService->tickAllActiveDevices();
        }

        $activeDevice = $resolver->applyToDevice($activeDevice);
        $activeSchedule = $scheduleResolver->findActiveNowForDevice($activeDevice->id, $activeDevice->school_id);
        $sessionWindow = $this->resolveMonitoringSessionWindow($user, $activeSchedule, $scheduleResolver);
        $requestedSlotRaw = $request->query('media_slot');
        $requestedSlot = in_array((string) $requestedSlotRaw, ['1', '2', '3'], true) ? (int) $requestedSlotRaw : null;
        $selectedMediaSlot = $requestedSlot ?? $activeSchedule?->media_slot ?? $activeDevice->active_media_slot;

        $recentPair = $this->scopeReadingsToSessionWindow(
            TelemetryReading::where('device_id', $activeDevice->id)
                ->when($selectedMediaSlot !== null, fn ($q) => $q->where('media_slot', $selectedMediaSlot)),
            $sessionWindow
        )
            ->latest('recorded_at')
            ->take(2)
            ->get();
        $latest = $recentPair->first();
        $trends = $this->computeTelemetryTrends($latest, $recentPair->skip(1)->first());

        $freshTimeout = $resolver->getTimeoutSeconds($activeDevice);
        $isFresh = $latest && $latest->recorded_at
            && $latest->recorded_at->greaterThanOrEqualTo(now()->subSeconds($freshTimeout));
        $isLive = (bool) ($activeDevice->is_online && $isFresh && $latest?->isHardware());
        $isSimulatedLive = (bool) ($isSimulationMode && $latest?->isSimulation());

        $t = [
            'nitrogen' => $latest?->nitrogen !== null ? (float) $latest->nitrogen : null,
            'phosphorus' => $latest?->phosphorus !== null ? (float) $latest->phosphorus : null,
            'potassium' => $latest?->potassium !== null ? (float) $latest->potassium : null,
            'ph' => $latest?->ph !== null ? (float) $latest->ph : null,
            'ec' => $latest?->ec !== null ? (float) $latest->ec : null,
            'temperature' => $latest?->temperature !== null ? (float) $latest->temperature : null,
            'humidity' => $latest?->humidity !== null ? (float) $latest->humidity : null,
            'flow_rate' => $latest?->flow_rate !== null ? (float) $latest->flow_rate : null,
        ];

        $mediaContext = $plantEvaluator->resolveForDevice($activeDevice, $latest, $activeSchedule, $selectedMediaSlot);
        $thresholds = $thresholdResolver->resolveForContext($activeDevice->school_id, $mediaContext['media']);
        $evaluations = $thresholdResolver->evaluateAll($t, $thresholds);
        $healthScore = $thresholdResolver->calculateHealthScore($t, $thresholds, $isLive || $isSimulatedLive);

        $normalCount = 0;
        $warningCount = 0;
        if ($latest !== null) {
            foreach ($evaluations as $key => $eval) {
                $readingVal = match ($key) {
                    'ph' => $t['ph'],
                    'moisture' => $t['humidity'],
                    'ec' => $t['ec'],
                    'temperature' => $t['temperature'],
                    'nitrogen' => $t['nitrogen'],
                    'phosphorus' => $t['phosphorus'],
                    'potassium' => $t['potassium'],
                    default => null,
                };
                if ($readingVal !== null) {
                    $eval['is_optimal'] ? $normalCount++ : $warningCount++;
                }
            }
        }

        $provenanceLabel = $latest?->provenance ? match ($latest->provenance) {
            'hardware' => 'Hardware',
            'simulation' => 'Simulasi',
            'fixture' => 'Fixture / Data Uji',
            default => 'Tidak Diketahui',
        } : null;

        $healthLabel = $healthScore !== null
            ? (($isSimulatedLive ? 'Simulasi · ' : '').($healthScore >= 80 ? 'Kondisi Baik' : 'Perlu Penyesuaian'))
            : 'Menunggu Telemetri Alat';

        return response()->json([
            'has_device' => true,
            'device_id' => $activeDevice->id,
            'device_code' => $activeDevice->code,
            'device_name' => $activeDevice->name,
            'is_online' => (bool) $activeDevice->is_online,
            'is_live' => $isLive,
            'is_simulation_mode' => $isSimulationMode,
            'is_simulated_live' => $isSimulatedLive,
            'has_telemetry' => $latest !== null,
            'provenance' => $latest?->provenance,
            'provenance_label' => $provenanceLabel,
            'recorded_at' => $latest?->recorded_at?->diffForHumans() ?? 'Belum Ada Transmisi Data',
            'recorded_at_short' => $latest?->recorded_at?->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s') ?? '—',
            'recorded_at_iso' => $latest?->recorded_at?->toIso8601String(),
            'health_score' => $healthScore,
            'health_label' => $healthLabel,
            'normal_count' => $normalCount,
            'warning_count' => $warningCount,
            'telemetry' => $t,
            'trends' => $trends,
            'evaluations' => [
                'ph' => $evaluations['ph'] ?? null,
                'humidity' => $evaluations['moisture'] ?? null,
                'ec' => $evaluations['ec'] ?? null,
                'temperature' => $evaluations['temperature'] ?? null,
                'nitrogen' => $evaluations['nitrogen'] ?? null,
                'phosphorus' => $evaluations['phosphorus'] ?? null,
                'potassium' => $evaluations['potassium'] ?? null,
            ],
            'relays_state' => (array) ($activeDevice->relays_state ?? []),
        ]);
    }

    /**
     * API to toggle trainer kit actuator relays.
     * Allowed as a simulated actuator toggle ONLY while Global Simulation Mode is active.
     * In real hardware mode, physical actuation remains locked until ESP32 hardware ACK is wired.
     */
    public function toggleRelay(Request $request, PlatformSimulationService $simulationService): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => 'nullable',
            'relay_key' => 'required|string|in:waterPump,irrigationPump,fertigationValve,mistingFan',
            'state' => 'required|boolean',
        ]);

        $user = $request->user();
        $device = ! empty($validated['device_id']) ? Device::find($validated['device_id']) : null;

        if (! empty($validated['device_id']) && ! $device) {
            return response()->json([
                'success' => false,
                'message' => 'Unit Trainer Kit tidak ditemukan.',
            ], 404);
        }

        if ($device && $user && ! $user->isSuperuser() && (int) $device->school_id !== (int) $user->effectiveSchoolId()) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak: unit ini milik sekolah lain.',
            ], 403);
        }

        if ($simulationService->isEnabled() && $device) {
            $relaysState = (array) ($device->relays_state ?? []);
            $relaysState[$validated['relay_key']] = (bool) $validated['state'];
            $device->update(['relays_state' => $relaysState]);

            return response()->json([
                'success' => true,
                'is_simulation' => true,
                'hardware_ack' => false,
                'relay_key' => $validated['relay_key'],
                'state' => (bool) $validated['state'],
                'relays_state' => $relaysState,
                'message' => 'Simulasi aktif: aktuator '.$validated['relay_key'].' '.($validated['state'] ? 'dinyalakan' : 'dimatikan').' (tanpa menggerakkan alat fisik).',
            ]);
        }

        $currentState = $device ? ($device->relays_state[$validated['relay_key']] ?? false) : false;

        // Hardware MQTT/Modbus downlink ACK is not wired yet; keep physical mutation blocked in Real Mode.
        return response()->json([
            'success' => false,
            'is_simulation' => true,
            'hardware_ack' => false,
            'relay_key' => $validated['relay_key'],
            'state' => $currentState,
            'message' => 'Alat fisik belum terhubung untuk kendali langsung (menunggu konfirmasi ACK ESP32).',
        ], 503);
    }

    /**
     * Compute parameter delta and direction between latest and previous telemetry readings.
     *
     * @return array<string, array{direction: 'up'|'down'|'flat', label: string, delta: float}|null>
     */
    private function computeTelemetryTrends(?TelemetryReading $latest, ?TelemetryReading $previous): array
    {
        if (! $latest || ! $previous) {
            return [];
        }

        $specs = [
            'ph' => ['decimals' => 1, 'threshold' => 0.05, 'suffix' => ''],
            'humidity' => ['decimals' => 1, 'threshold' => 0.1, 'suffix' => '%'],
            'ec' => ['decimals' => 0, 'threshold' => 1.0, 'suffix' => ''],
            'temperature' => ['decimals' => 1, 'threshold' => 0.1, 'suffix' => '°C'],
            'nitrogen' => ['decimals' => 1, 'threshold' => 0.5, 'suffix' => ''],
            'phosphorus' => ['decimals' => 1, 'threshold' => 0.5, 'suffix' => ''],
            'potassium' => ['decimals' => 1, 'threshold' => 0.5, 'suffix' => ''],
        ];

        $trends = [];
        foreach ($specs as $field => $spec) {
            $curr = $latest->{$field};
            $prev = $previous->{$field};

            if ($curr === null || $prev === null) {
                $trends[$field] = null;

                continue;
            }

            $delta = (float) $curr - (float) $prev;
            if (abs($delta) < $spec['threshold']) {
                $trends[$field] = [
                    'direction' => 'flat',
                    'label' => '• Stabil',
                    'delta' => 0.0,
                ];
            } elseif ($delta > 0) {
                $trends[$field] = [
                    'direction' => 'up',
                    'label' => '▲ +'.number_format($delta, $spec['decimals']).$spec['suffix'],
                    'delta' => round($delta, $spec['decimals']),
                ];
            } else {
                $trends[$field] = [
                    'direction' => 'down',
                    'label' => '▼ -'.number_format(abs($delta), $spec['decimals']).$spec['suffix'],
                    'delta' => round($delta, $spec['decimals']),
                ];
            }
        }

        return $trends;
    }

    /**
     * Downsample 6-hour telemetry readings into compact sparkline series for each sensor card.
     *
     * @param  Collection<int, TelemetryReading>  $readings
     * @return array<string, array{points: array<int, array{t: string, v: float}>, min: float|null, avg: float|null, max: float|null, count: int}>
     */
    private function buildCardSparklines(Collection $readings, int $maxPoints = 24): array
    {
        $fields = [
            'ph' => 2,
            'humidity' => 1,
            'ec' => 0,
            'temperature' => 1,
            'nitrogen' => 1,
            'phosphorus' => 1,
            'potassium' => 1,
        ];

        $result = [];
        foreach ($fields as $field => $decimals) {
            $valid = $readings
                ->filter(fn ($r) => $r->{$field} !== null && $r->recorded_at !== null)
                ->values();

            $total = $valid->count();
            if ($total === 0) {
                $result[$field] = ['points' => [], 'min' => null, 'avg' => null, 'max' => null, 'count' => 0];

                continue;
            }

            $values = $valid->map(fn ($r) => (float) $r->{$field});
            $min = round((float) $values->min(), $decimals);
            $max = round((float) $values->max(), $decimals);
            $avg = round((float) $values->avg(), $decimals);

            $sampled = collect();
            if ($total <= $maxPoints) {
                $sampled = $valid;
            } else {
                $step = ($total - 1) / ($maxPoints - 1);
                for ($i = 0; $i < $maxPoints; $i++) {
                    $idx = (int) round($i * $step);
                    $sampled->push($valid->get($idx));
                }
            }

            $points = $sampled->map(fn ($r) => [
                't' => $r->recorded_at->timezone('Asia/Jakarta')->format('H:i'),
                'v' => round((float) $r->{$field}, $decimals),
            ])->values()->all();

            $result[$field] = [
                'points' => $points,
                'min' => $min,
                'avg' => $avg,
                'max' => $max,
                'count' => $total,
            ];
        }

        return $result;
    }

    /**
     * Restrict telemetry visibility to the active schedule session window for guru and siswa roles.
     * Superusers and school admins retain full continuous device telemetry visibility.
     *
     * @return array{start: Carbon, end: Carbon}|null
     */
    private function resolveMonitoringSessionWindow(
        ?User $user,
        ?ActivitySchedule $schedule,
        ScheduleContextResolver $scheduleResolver
    ): ?array {
        if (! $user || (! $user->isGuru() && ! $user->isSiswa()) || ! $schedule) {
            return null;
        }

        return $scheduleResolver->resolveSessionWindowUtc($schedule);
    }

    /**
     * Apply session window bounds to a TelemetryReading query when applicable.
     *
     * @param  array{start: Carbon, end: Carbon}|null  $sessionWindow
     */
    private function scopeReadingsToSessionWindow(Builder $query, ?array $sessionWindow): Builder
    {
        if (! $sessionWindow) {
            return $query;
        }

        return $query
            ->where('recorded_at', '>=', $sessionWindow['start'])
            ->where('recorded_at', '<=', $sessionWindow['end']);
    }

    /**
     * Downsample a chronological collection of readings into up to $targetPoints averaged buckets.
     *
     * @param  Collection<int, TelemetryReading>  $readings
     * @return Collection<int, object>
     */
    private function downsampleReadingsToBuckets(Collection $readings, int $targetPoints = 30): Collection
    {
        $total = $readings->count();
        if ($total <= $targetPoints) {
            return $readings;
        }

        $numericFields = ['ph', 'humidity', 'ec', 'nitrogen', 'phosphorus', 'potassium', 'temperature', 'flow_rate'];
        $buckets = collect();
        $step = $total / $targetPoints;

        for ($i = 0; $i < $targetPoints; $i++) {
            $start = (int) floor($i * $step);
            $end = (int) floor(($i + 1) * $step);
            if ($end <= $start) {
                $end = $start + 1;
            }
            $slice = $readings->slice($start, $end - $start)->values();
            if ($slice->isEmpty()) {
                continue;
            }

            $midReading = $slice->get((int) floor($slice->count() / 2));
            $row = (object) [
                'recorded_at' => $midReading?->recorded_at,
            ];

            foreach ($numericFields as $field) {
                $vals = $slice->pluck($field)->filter(fn ($v) => $v !== null)->map(fn ($v) => (float) $v);
                $row->{$field} = $vals->isNotEmpty() ? round($vals->avg(), 2) : null;
            }

            $buckets->push($row);
        }

        return $buckets;
    }

    /**
     * Lightweight JSON endpoint for switching chart time ranges (live/1h/6h/24h) without full-page reload.
     */
    public function chartRange(
        Request $request,
        SchoolContextResolver $contextResolver,
        ScheduleContextResolver $scheduleResolver
    ): JsonResponse {
        $user = $request->user();
        $context = $contextResolver->resolve($request, $user);
        $targetSchoolId = $context->targetSchoolId;
        $deviceId = $request->query('device_id');

        $query = Device::query()
            ->when($targetSchoolId, fn ($q) => $q->where('school_id', $targetSchoolId));

        if ($user && ($user->isGuru() || $user->isSiswa())) {
            return response()->json(['message' => 'Akses rentang historis tidak tersedia untuk sesi praktikum.'], 403);
        }

        $activeDevice = $deviceId
            ? (clone $query)->where(fn ($q) => $q->where('id', $deviceId)->orWhere('code', $deviceId))->first()
            : (clone $query)->where('is_active', true)->first() ?? (clone $query)->first();

        if (! $activeDevice) {
            return response()->json([
                'range' => 'live',
                'chart_data' => $this->buildChartDataForRange(null, null, null, 'live'),
            ]);
        }

        $activeSchedule = $scheduleResolver->findActiveNowForDevice($activeDevice->id, $activeDevice->school_id);
        $requestedSlotRaw = $request->query('media_slot');
        $requestedSlot = in_array((string) $requestedSlotRaw, ['1', '2', '3'], true) ? (int) $requestedSlotRaw : null;
        $selectedMediaSlot = $requestedSlot ?? $activeSchedule?->media_slot ?? $activeDevice->active_media_slot;

        $requestedRange = (string) $request->query('range', 'live');
        $chartRange = in_array($requestedRange, ['live', '1h', '6h', '24h'], true) ? $requestedRange : 'live';

        return response()->json([
            'range' => $chartRange,
            'chart_data' => $this->buildChartDataForRange($activeDevice, $selectedMediaSlot, null, $chartRange),
        ]);
    }

    /**
     * Build 30-point ApexCharts series payload for the requested range.
     *
     * @param  array{start: Carbon, end: Carbon}|null  $sessionWindow
     * @return array<string, array{values: array<int, array{x: string|null, y: float|null}>}>
     */
    private function buildChartDataForRange(
        ?Device $activeDevice,
        ?int $selectedMediaSlot,
        ?array $sessionWindow,
        string $chartRange
    ): array {
        if ($activeDevice) {
            if ($chartRange === 'live' || $sessionWindow !== null) {
                $chartReadings = $this->scopeReadingsToSessionWindow(
                    TelemetryReading::where('device_id', $activeDevice->id)
                        ->when($selectedMediaSlot !== null, fn ($q) => $q->where('media_slot', $selectedMediaSlot)),
                    $sessionWindow
                )
                    ->latest('recorded_at')
                    ->take(30)
                    ->get()
                    ->reverse()
                    ->values();
            } else {
                $rangeHours = match ($chartRange) {
                    '1h' => 1,
                    '6h' => 6,
                    default => 24,
                };
                $rawRangeReadings = TelemetryReading::where('device_id', $activeDevice->id)
                    ->when($selectedMediaSlot !== null, fn ($q) => $q->where('media_slot', $selectedMediaSlot))
                    ->where('recorded_at', '>=', now()->subHours($rangeHours))
                    ->orderBy('recorded_at')
                    ->get(['recorded_at', 'ph', 'humidity', 'ec', 'nitrogen', 'phosphorus', 'potassium', 'temperature', 'flow_rate']);

                $chartReadings = $this->downsampleReadingsToBuckets($rawRangeReadings, 30);
            }
        } else {
            $chartReadings = collect();
        }

        return [
            'ph' => [
                'values' => $chartReadings->map(fn ($r) => ['x' => $r->recorded_at?->toIso8601String(), 'y' => $r->ph !== null ? (float) $r->ph : null])->all(),
            ],
            'moisture' => [
                'values' => $chartReadings->map(fn ($r) => ['x' => $r->recorded_at?->toIso8601String(), 'y' => $r->humidity !== null ? (float) $r->humidity : null])->all(),
            ],
            'humidity' => [
                'values' => $chartReadings->map(fn ($r) => ['x' => $r->recorded_at?->toIso8601String(), 'y' => $r->humidity !== null ? (float) $r->humidity : null])->all(),
            ],
            'ec' => [
                'values' => $chartReadings->map(fn ($r) => ['x' => $r->recorded_at?->toIso8601String(), 'y' => $r->ec !== null ? (float) $r->ec : null])->all(),
            ],
            'nitrogen' => [
                'values' => $chartReadings->map(fn ($r) => ['x' => $r->recorded_at?->toIso8601String(), 'y' => $r->nitrogen !== null ? (float) $r->nitrogen : null])->all(),
            ],
            'phosphorus' => [
                'values' => $chartReadings->map(fn ($r) => ['x' => $r->recorded_at?->toIso8601String(), 'y' => $r->phosphorus !== null ? (float) $r->phosphorus : null])->all(),
            ],
            'potassium' => [
                'values' => $chartReadings->map(fn ($r) => ['x' => $r->recorded_at?->toIso8601String(), 'y' => $r->potassium !== null ? (float) $r->potassium : null])->all(),
            ],
            'temperature' => [
                'values' => $chartReadings->map(fn ($r) => ['x' => $r->recorded_at?->toIso8601String(), 'y' => $r->temperature !== null ? (float) $r->temperature : null])->all(),
            ],
            'flow_rate' => [
                'values' => $chartReadings->map(fn ($r) => ['x' => $r->recorded_at?->toIso8601String(), 'y' => $r->flow_rate !== null ? (float) $r->flow_rate : null])->all(),
            ],
        ];
    }
}
