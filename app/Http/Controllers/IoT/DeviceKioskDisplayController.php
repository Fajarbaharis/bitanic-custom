<?php

namespace App\Http\Controllers\IoT;

use App\Actions\Agronomy\HarvestMediaAction;
use App\Actions\Agronomy\SetActiveSensorSlotAction;
use App\Http\Controllers\Controller;
use App\Models\ActivitySchedule;
use App\Models\CropType;
use App\Models\Device;
use App\Models\Media;
use App\Models\SchoolSetting;
use App\Models\SoilType;
use App\Models\TelemetryReading;
use App\Services\Academic\ScheduleContextResolver;
use App\Services\Agronomy\AgronomicThresholdResolver;
use App\Services\Hardware\DeviceAvailabilityResolver;
use App\Services\PlantConditionEvaluator;
use App\Services\System\PlatformSimulationService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DeviceKioskDisplayController extends Controller
{
    public function show(
        Request $request,
        Device $device,
        DeviceAvailabilityResolver $availabilityResolver,
        ScheduleContextResolver $scheduleResolver,
        PlantConditionEvaluator $evaluator,
        AgronomicThresholdResolver $thresholdResolver,
        PlatformSimulationService $simulationService
    ): View {
        $this->authorizeKioskRequest($request, $device);

        $device->load(['school:id,name']);
        $token = (string) $request->query('token', '');

        if (! $this->isDrawerUnlocked($request, $device)) {
            return view('pages.iot.kiosk-lock', [
                'device' => $device,
                'kioskToken' => $token,
                'pinConfigured' => $this->hasConfiguredKioskPin($device),
                'redirectTarget' => 'monitor',
            ]);
        }

        $intervalSeconds = max(5, min(60, (int) $request->query('interval', 10)));
        $activeSensorSlot = $device->active_media_slot ? (int) $device->active_media_slot : null;
        $window = $this->resolveTelemetryWindow($device, $scheduleResolver);

        $readings = $device->telemetryReadings()
            ->where('recorded_at', '>=', $window['window_start'])
            ->when($window['window_end'] !== null, fn ($q) => $q->where('recorded_at', '<=', $window['window_end']))
            ->when($activeSensorSlot !== null, fn ($q) => $q->where('media_slot', $activeSensorSlot))
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->limit(60)
            ->get()
            ->reverse()
            ->values();

        $latestReading = $readings->last();
        $payload = $this->buildSnapshotPayload(
            $device,
            $latestReading,
            $availabilityResolver,
            $scheduleResolver,
            $evaluator,
            $thresholdResolver,
            $simulationService,
            $window
        );

        return view('pages.iot.kiosk', [
            'device' => $device,
            'kioskToken' => $token,
            'intervalSeconds' => $intervalSeconds,
            'initialPayload' => $payload,
            'initialReadings' => $readings->map(fn (TelemetryReading $r) => $this->formatReadingPoint($r))->values()->all(),
        ]);
    }

    public function telemetry(
        Request $request,
        Device $device,
        DeviceAvailabilityResolver $availabilityResolver,
        ScheduleContextResolver $scheduleResolver,
        PlantConditionEvaluator $evaluator,
        AgronomicThresholdResolver $thresholdResolver,
        PlatformSimulationService $simulationService
    ): JsonResponse {
        $this->authorizeKioskRequest($request, $device);

        if (! $this->isDrawerUnlocked($request, $device)) {
            return response()->json([
                'message' => 'Sesi Kiosk terkunci. Masukkan PIN terlebih dahulu.',
            ], 403);
        }

        $device->loadMissing('school:id,name');
        $afterId = max(0, (int) $request->query('after_id', 0));
        $activeSensorSlot = $device->active_media_slot ? (int) $device->active_media_slot : null;
        $clientSlot = $request->filled('client_slot') ? (int) $request->query('client_slot') : null;
        $slotChanged = $clientSlot !== null && $clientSlot !== $activeSensorSlot;

        $window = $this->resolveTelemetryWindow($device, $scheduleResolver);
        $currentScheduleId = $window['active_schedule_id'];
        $hasClientScheduleParam = $request->has('client_schedule_id');
        $clientScheduleId = $request->filled('client_schedule_id') ? (int) $request->query('client_schedule_id') : null;
        $scheduleChanged = $hasClientScheduleParam && $clientScheduleId !== $currentScheduleId;
        $contextReset = $slotChanged || $scheduleChanged;

        /** @var TelemetryReading|null $latestReading */
        $latestReading = $device->telemetryReadings()
            ->where('recorded_at', '>=', $window['window_start'])
            ->when($window['window_end'] !== null, fn ($q) => $q->where('recorded_at', '<=', $window['window_end']))
            ->when($activeSensorSlot !== null, fn ($q) => $q->where('media_slot', $activeSensorSlot))
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();

        $isOnline = $availabilityResolver->isOnline($device);
        $isSimulationMode = $simulationService->isEnabled();
        $lastSeenHuman = $latestReading?->recorded_at
            ? $latestReading->recorded_at->diffForHumans()
            : ($device->last_seen_at ? $device->last_seen_at->diffForHumans() : 'Belum ada transmisi');

        if (! $contextReset && $afterId > 0 && (! $latestReading || (int) $latestReading->id <= $afterId)) {
            return response()->json([
                'has_new' => false,
                'slot_changed' => false,
                'schedule_changed' => false,
                'active_schedule_id' => $currentScheduleId,
                'session_label' => $window['session_label'],
                'is_online' => $isOnline,
                'is_simulation_mode' => $isSimulationMode,
                'last_seen_human' => $lastSeenHuman,
                'active_media_slot' => $activeSensorSlot,
                'server_time' => now('Asia/Jakarta')->format('H:i:s'),
            ]);
        }

        if (! $contextReset && $afterId > 0) {
            $newReadings = $device->telemetryReadings()
                ->where('recorded_at', '>=', $window['window_start'])
                ->when($window['window_end'] !== null, fn ($q) => $q->where('recorded_at', '<=', $window['window_end']))
                ->when($activeSensorSlot !== null, fn ($q) => $q->where('media_slot', $activeSensorSlot))
                ->where('id', '>', $afterId)
                ->orderBy('recorded_at')
                ->orderBy('id')
                ->limit(60)
                ->get();
        } else {
            $newReadings = $device->telemetryReadings()
                ->where('recorded_at', '>=', $window['window_start'])
                ->when($window['window_end'] !== null, fn ($q) => $q->where('recorded_at', '<=', $window['window_end']))
                ->when($activeSensorSlot !== null, fn ($q) => $q->where('media_slot', $activeSensorSlot))
                ->orderByDesc('recorded_at')
                ->orderByDesc('id')
                ->limit(60)
                ->get()
                ->reverse()
                ->values();
        }

        $payload = $this->buildSnapshotPayload(
            $device,
            $latestReading,
            $availabilityResolver,
            $scheduleResolver,
            $evaluator,
            $thresholdResolver,
            $simulationService,
            $window
        );

        return response()->json([
            'has_new' => true,
            'slot_changed' => $slotChanged,
            'schedule_changed' => $scheduleChanged,
            'active_schedule_id' => $payload['active_schedule_id'],
            'session_label' => $payload['session_label'],
            'is_online' => $payload['is_online'],
            'is_simulation_mode' => $payload['is_simulation_mode'],
            'is_live' => $payload['is_live'],
            'is_simulated_live' => $payload['is_simulated_live'],
            'last_seen_human' => $payload['last_seen_human'],
            'active_media_slot' => $payload['active_media_slot'],
            'server_time' => now('Asia/Jakarta')->format('H:i:s'),
            'latest' => $payload['latest'],
            'slots' => $payload['slots'],
            'thresholds' => $payload['thresholds'],
            'evaluations' => $payload['evaluations'],
            'threshold_source' => $payload['threshold_source'],
            'health_score' => $payload['health_score'],
            'evaluation' => $payload['evaluation'],
            'readings' => $newReadings->map(fn (TelemetryReading $r) => $this->formatReadingPoint($r))->values()->all(),
        ]);
    }

    private function authorizeKioskRequest(Request $request, Device $device): void
    {
        if (! $device->is_active || empty($device->kiosk_token)) {
            abort(403, 'Layar kiosk tidak tersedia atau perangkat sedang nonaktif.');
        }

        $providedToken = (string) $request->query('token', '');
        if ($providedToken === '' || ! hash_equals((string) $device->kiosk_token, $providedToken)) {
            abort(403, 'Token layar kiosk tidak valid.');
        }
    }

    /**
     * Resolve telemetry time window: isolate to active schedule session when running,
     * otherwise focus on device drawers over the last 24 hours.
     *
     * @return array{active_schedule: ?ActivitySchedule, active_schedule_id: ?int, window_start: Carbon, window_end: ?Carbon, session_label: ?string}
     */
    private function resolveTelemetryWindow(Device $device, ScheduleContextResolver $scheduleResolver): array
    {
        $activeSchedule = $scheduleResolver
            ->findActiveMapForDevices(collect([$device->id]), $device->school_id)
            ->get($device->id);

        if ($activeSchedule) {
            $bounds = $scheduleResolver->resolveSessionWindowUtc($activeSchedule);
            if ($bounds !== null) {
                $startShort = substr((string) ($activeSchedule->start_time ?? ''), 0, 5);
                $endShort = substr((string) ($activeSchedule->end_time ?? ''), 0, 5);
                $className = $activeSchedule->classroom?->name;
                $title = $activeSchedule->title ?: ($activeSchedule->modulePracticum?->title ?: 'Sesi Praktikum');
                $timeRange = ($startShort !== '' && $endShort !== '') ? " ({$startShort}–{$endShort} WIB)" : '';
                $sessionLabel = $className
                    ? "{$className} · {$title}{$timeRange}"
                    : "{$title}{$timeRange}";

                return [
                    'active_schedule' => $activeSchedule,
                    'active_schedule_id' => (int) $activeSchedule->id,
                    'window_start' => $bounds['start'],
                    'window_end' => $bounds['end'],
                    'session_label' => $sessionLabel,
                ];
            }
        }

        return [
            'active_schedule' => null,
            'active_schedule_id' => null,
            'window_start' => now()->subHours(24),
            'window_end' => null,
            'session_label' => null,
        ];
    }

    /**
     * @param  array{active_schedule: ?ActivitySchedule, active_schedule_id: ?int, window_start: Carbon, window_end: ?Carbon, session_label: ?string}|null  $window
     * @return array<string, mixed>
     */
    private function buildSnapshotPayload(
        Device $device,
        ?TelemetryReading $latestReading,
        DeviceAvailabilityResolver $availabilityResolver,
        ScheduleContextResolver $scheduleResolver,
        PlantConditionEvaluator $evaluator,
        AgronomicThresholdResolver $thresholdResolver,
        PlatformSimulationService $simulationService,
        ?array $window = null
    ): array {
        $window ??= $this->resolveTelemetryWindow($device, $scheduleResolver);
        $activeSchedule = $window['active_schedule'];

        $activeSensorSlot = $device->active_media_slot ? (int) $device->active_media_slot : null;
        $slots = [];
        $activeProbedMedia = null;

        foreach ([1, 2, 3] as $slotNumber) {
            $resolved = $evaluator->resolveActiveMediaForDevice($device, $activeSchedule, $slotNumber);
            /** @var Media|null $slotMedia */
            $slotMedia = $resolved['media'];
            $isProbed = $activeSensorSlot === $slotNumber;

            if ($isProbed && $slotMedia) {
                $activeProbedMedia = $slotMedia;
            }

            $slots[] = [
                'slot' => $slotNumber,
                'occupied' => (bool) $slotMedia,
                'media_name' => $slotMedia?->name,
                'primary_plant' => $slotMedia?->primary_plant_name ?? ($slotMedia ? 'Uji Substrat (Tanpa Tanaman)' : null),
                'soil_name' => $slotMedia?->soilType?->name,
                'is_sensor_probed' => $isProbed,
            ];
        }

        $isOnline = $availabilityResolver->isOnline($device);
        $isSimulationMode = $simulationService->isEnabled();
        $freshTimeout = $availabilityResolver->getTimeoutSeconds($device);
        $isFresh = $latestReading && $latestReading->recorded_at
            && $latestReading->recorded_at->greaterThanOrEqualTo(now()->subSeconds($freshTimeout));

        $isLive = (bool) ($isOnline && $isFresh && $latestReading?->isHardware());
        $isSimulatedLive = (bool) ($isSimulationMode && $latestReading?->isSimulation());

        $telemetryMap = [
            'ph' => $latestReading?->ph !== null ? (float) $latestReading->ph : null,
            'humidity' => $latestReading?->humidity !== null ? (float) $latestReading->humidity : null,
            'ec' => $latestReading?->ec !== null ? (float) $latestReading->ec : null,
            'temperature' => $latestReading?->temperature !== null ? (float) $latestReading->temperature : null,
            'nitrogen' => $latestReading?->nitrogen !== null ? (float) $latestReading->nitrogen : null,
            'phosphorus' => $latestReading?->phosphorus !== null ? (float) $latestReading->phosphorus : null,
            'potassium' => $latestReading?->potassium !== null ? (float) $latestReading->potassium : null,
        ];

        $thresholds = $thresholdResolver->resolveForContext($device->school_id, $activeProbedMedia);
        $thresholdSource = $thresholdResolver->describeContextSource($device->school_id, $activeProbedMedia);
        $evaluations = $thresholdResolver->evaluateAll($telemetryMap, $thresholds);
        $healthScore = $thresholdResolver->calculateHealthScore($telemetryMap, $thresholds, $isLive || $isSimulatedLive);

        $evaluationSummary = null;
        if ($latestReading) {
            $worstStatus = 'optimal';
            foreach ($evaluations as $eval) {
                $st = $eval['status'] ?? 'optimal';
                if ($st === 'critical') {
                    $worstStatus = 'critical';
                    break;
                }
                if ($st === 'warning') {
                    $worstStatus = 'warning';
                }
            }
            $statusLabel = match ($worstStatus) {
                'critical' => 'Kritis',
                'warning' => 'Perhatian',
                default => 'Optimal',
            };
            $targetName = $activeProbedMedia
                ? ($activeProbedMedia->primary_plant_name ?? ($activeProbedMedia->soilType?->name ?? $activeProbedMedia->name))
                : 'Acuan ATPH 4.0';

            $evaluationSummary = [
                'status' => $worstStatus,
                'label' => $statusLabel,
                'target_name' => $targetName,
                'health_score' => $healthScore,
            ];
        }

        $lastSeenHuman = $latestReading?->recorded_at
            ? $latestReading->recorded_at->diffForHumans()
            : ($device->last_seen_at ? $device->last_seen_at->diffForHumans() : 'Belum ada transmisi');

        return [
            'active_schedule_id' => $window['active_schedule_id'],
            'session_label' => $window['session_label'],
            'is_online' => $isOnline,
            'is_simulation_mode' => $isSimulationMode,
            'is_live' => $isLive,
            'is_simulated_live' => $isSimulatedLive,
            'last_seen_human' => $lastSeenHuman,
            'active_media_slot' => $activeSensorSlot,
            'latest' => $latestReading ? $this->formatReadingPoint($latestReading) : null,
            'slots' => $slots,
            'thresholds' => $thresholds,
            'evaluations' => $evaluations,
            'threshold_source' => $thresholdSource,
            'health_score' => $healthScore,
            'evaluation' => $evaluationSummary,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatReadingPoint(TelemetryReading $reading): array
    {
        return [
            'id' => (int) $reading->id,
            'media_slot' => $reading->media_slot !== null ? (int) $reading->media_slot : null,
            'recorded_at' => $reading->recorded_at?->toIso8601String(),
            'time_label' => $reading->recorded_at?->copy()->setTimezone('Asia/Jakarta')->format('H:i:s') ?? '—',
            'ph' => $reading->ph !== null ? round((float) $reading->ph, 2) : null,
            'moisture' => $reading->humidity !== null ? round((float) $reading->humidity, 1) : null,
            'ec' => $reading->ec !== null ? round((float) $reading->ec, 0) : null,
            'temperature' => $reading->temperature !== null ? round((float) $reading->temperature, 1) : null,
            'n' => $reading->nitrogen !== null ? round((float) $reading->nitrogen, 0) : null,
            'p' => $reading->phosphorus !== null ? round((float) $reading->phosphorus, 0) : null,
            'k' => $reading->potassium !== null ? round((float) $reading->potassium, 0) : null,
            'provenance' => (string) ($reading->provenance ?? 'hardware'),
        ];
    }

    public function drawers(
        Request $request,
        Device $device,
        PlantConditionEvaluator $evaluator,
        ScheduleContextResolver $scheduleResolver,
        DeviceAvailabilityResolver $availabilityResolver,
        PlatformSimulationService $simulationService,
        AgronomicThresholdResolver $thresholdResolver
    ): View {
        $this->authorizeKioskRequest($request, $device);

        $device->loadMissing('school:id,name');
        $token = (string) $request->query('token', '');

        if (! $this->isDrawerUnlocked($request, $device)) {
            return view('pages.iot.kiosk-lock', [
                'device' => $device,
                'kioskToken' => $token,
                'pinConfigured' => $this->hasConfiguredKioskPin($device),
                'redirectTarget' => 'drawers',
            ]);
        }
        $activeSchedule = $scheduleResolver
            ->findActiveMapForDevices(collect([$device->id]), $device->school_id)
            ->get($device->id);

        $activeSensorSlot = $device->active_media_slot ? (int) $device->active_media_slot : null;
        $slots = [];
        $activeProbedMedia = null;

        foreach ([1, 2, 3] as $slotNumber) {
            $resolved = $evaluator->resolveActiveMediaForDevice($device, $activeSchedule, $slotNumber);
            /** @var Media|null $slotMedia */
            $slotMedia = $resolved['media'];
            $isProbed = $activeSensorSlot === $slotNumber;
            if ($isProbed && $slotMedia) {
                $activeProbedMedia = $slotMedia;
            }
            $growth = $slotMedia ? $evaluator->resolveGrowthProgress($slotMedia, $device->school_id) : null;

            $slots[] = [
                'slot' => $slotNumber,
                'media' => $slotMedia,
                'occupied' => (bool) $slotMedia,
                'is_sensor_probed' => $isProbed,
                'growth' => $growth,
            ];
        }

        $cropTypes = CropType::forSchool((int) $device->school_id)
            ->orderBy('name')
            ->get(['id', 'name', 'category']);

        $soilTypes = SoilType::forSchool((int) $device->school_id)
            ->orderBy('name')
            ->get(['id', 'name']);

        $latestReading = $device->telemetryReadings()
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();

        $lastSeenHuman = $latestReading?->recorded_at
            ? $latestReading->recorded_at->diffForHumans()
            : ($device->last_seen_at ? $device->last_seen_at->diffForHumans() : 'Belum ada transmisi');

        $unlockedUntil = (int) $request->session()->get("kiosk_unlocked_until.{$device->id}", 0);
        $unlockedUntilLabel = $unlockedUntil > 0
            ? now('Asia/Jakarta')->setTimestamp($unlockedUntil)->format('H:i').' WIB'
            : '23:59 WIB';

        $window = $this->resolveTelemetryWindow($device, $scheduleResolver);

        return view('pages.iot.kiosk-drawers', [
            'device' => $device,
            'kioskToken' => $token,
            'slots' => $slots,
            'cropTypes' => $cropTypes,
            'soilTypes' => $soilTypes,
            'pinConfigured' => $this->hasConfiguredKioskPin($device),
            'isUnlocked' => $this->isDrawerUnlocked($request, $device),
            'isOnline' => $availabilityResolver->isOnline($device),
            'isSimulationMode' => $simulationService->isEnabled(),
            'lastSeenHuman' => $lastSeenHuman,
            'unlockedUntilLabel' => $unlockedUntilLabel,
            'thresholdSource' => $thresholdResolver->describeContextSource($device->school_id, $activeProbedMedia),
            'activeSensorSlot' => $activeSensorSlot,
            'activeScheduleId' => $window['active_schedule_id'],
            'sessionLabel' => $window['session_label'],
        ]);
    }

    public function unlockDrawers(Request $request, Device $device): RedirectResponse
    {
        $this->authorizeKioskRequest($request, $device);
        $token = (string) $request->query('token', $request->input('token', ''));

        $validated = $request->validate([
            'pin' => ['required', 'digits_between:4,6'],
        ], [
            'pin.required' => 'PIN Kiosk wajib dimasukkan.',
            'pin.digits_between' => 'PIN harus berupa 4 sampai 6 digit angka.',
        ]);

        $setting = SchoolSetting::where('school_id', $device->school_id)->first();
        if (! $setting || empty($setting->kiosk_pin_hash)) {
            return redirect()
                ->route('display.kiosk.drawers', ['device' => $device->code, 'token' => $token])
                ->with('error', 'PIN Kiosk belum diatur oleh Admin Sekolah di menu Pengaturan.');
        }

        if (! Hash::check((string) $validated['pin'], (string) $setting->kiosk_pin_hash)) {
            throw ValidationException::withMessages([
                'pin' => 'PIN Kiosk tidak sesuai. Silakan coba lagi.',
            ]);
        }

        $request->session()->put(
            "kiosk_unlocked_until.{$device->id}",
            now('Asia/Jakarta')->endOfDay()->timestamp
        );

        $redirectRoute = $request->input('redirect_to') === 'drawers'
            ? 'display.kiosk.drawers'
            : 'display.kiosk';

        return redirect()
            ->route($redirectRoute, ['device' => $device->code, 'token' => $token])
            ->with('success', 'Kiosk terbuka untuk sesi hari ini (hingga 23:59 WIB).');
    }

    public function lockDrawers(Request $request, Device $device): RedirectResponse
    {
        $this->authorizeKioskRequest($request, $device);
        $token = (string) $request->query('token', $request->input('token', ''));

        $request->session()->forget("kiosk_unlocked_until.{$device->id}");

        return redirect()
            ->route('display.kiosk', ['device' => $device->code, 'token' => $token])
            ->with('success', 'Layar Kiosk telah dikunci kembali.');
    }

    public function activateSlot(
        Request $request,
        Device $device,
        SetActiveSensorSlotAction $action
    ): RedirectResponse {
        $this->authorizeKioskRequest($request, $device);
        $this->ensureDrawerUnlocked($request, $device);
        $token = (string) $request->query('token', $request->input('token', ''));

        $validated = $request->validate([
            'media_slot' => ['required', 'integer', 'in:1,2,3'],
        ]);

        $slot = (int) $validated['media_slot'];
        $action->execute((int) $device->school_id, (int) $device->id, $slot);

        return redirect()
            ->route('display.kiosk.drawers', ['device' => $device->code, 'token' => $token])
            ->with('success', "Probe sensor {$device->code} diarahkan ke Laci {$slot}.");
    }

    public function assignSlotMedia(
        Request $request,
        Device $device,
        PlantConditionEvaluator $evaluator
    ): RedirectResponse {
        $this->authorizeKioskRequest($request, $device);
        $this->ensureDrawerUnlocked($request, $device);
        $token = (string) $request->query('token', $request->input('token', ''));

        $validated = $request->validate([
            'media_slot' => ['required', 'integer', 'in:1,2,3'],
            'name' => ['required', 'string', 'max:120'],
            'crop_type_id' => ['nullable', 'integer'],
            'soil_type_id' => ['required', 'integer'],
            'planted_at' => ['nullable', 'date'],
        ], [
            'name.required' => 'Nama plot media tanam wajib diisi.',
            'soil_type_id.required' => 'Jenis tanah wajib dipilih.',
        ]);

        $slot = (int) $validated['media_slot'];
        $schoolId = (int) $device->school_id;

        $alreadyOccupied = Media::query()
            ->where('school_id', $schoolId)
            ->where('device_id', $device->id)
            ->where('media_slot', $slot)
            ->active()
            ->exists();

        if ($alreadyOccupied) {
            throw ValidationException::withMessages([
                'media_slot' => "Laci {$slot} masih memiliki plot aktif. Panen/kosongkan laci terlebih dahulu.",
            ]);
        }

        $soilType = SoilType::forSchool($schoolId)->findOrFail((int) $validated['soil_type_id']);
        $cropType = ! empty($validated['crop_type_id'])
            ? CropType::forSchool($schoolId)->with('parent')->findOrFail((int) $validated['crop_type_id'])
            : null;
        $plants = $cropType ? [$cropType->name] : [];

        $latestReading = $device->telemetryReadings()
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();

        DB::transaction(function () use ($schoolId, $device, $slot, $validated, $soilType, $cropType, $plants, $latestReading, $evaluator): void {
            $previewMedia = new Media([
                'school_id' => $schoolId,
                'soil_type_id' => $soilType->id,
                'crop_type_id' => $cropType?->id,
                'plants' => $plants,
            ]);
            $previewMedia->setRelation('soilType', $soilType);
            if ($cropType) {
                $previewMedia->setRelation('cropType', $cropType);
            }
            $conditions = $evaluator->evaluateMedia($previewMedia, $latestReading);

            Media::create([
                'school_id' => $schoolId,
                'name' => $validated['name'],
                'device_id' => $device->id,
                'media_slot' => $slot,
                'status' => 'active',
                'planted_at' => ! empty($validated['planted_at']) ? $validated['planted_at'] : now()->toDateString(),
                'soil_type_id' => $soilType->id,
                'crop_type_id' => $cropType?->id,
                'plants' => $plants,
                'plants_condition' => $conditions,
            ]);

            if ($device->active_media_slot === null) {
                $device->update(['active_media_slot' => $slot]);
            }
        });

        return redirect()
            ->route('display.kiosk.drawers', ['device' => $device->code, 'token' => $token])
            ->with('success', "Media tanam \"{$validated['name']}\" berhasil dipasang di Laci {$slot}.");
    }

    public function harvestSlotMedia(
        Request $request,
        Device $device,
        HarvestMediaAction $action
    ): RedirectResponse {
        $this->authorizeKioskRequest($request, $device);
        $this->ensureDrawerUnlocked($request, $device);
        $token = (string) $request->query('token', $request->input('token', ''));

        $validated = $request->validate([
            'media_id' => ['required', 'integer'],
        ]);

        $media = Media::query()
            ->where('school_id', $device->school_id)
            ->where('device_id', $device->id)
            ->active()
            ->findOrFail((int) $validated['media_id']);

        $action->execute($media);

        return redirect()
            ->route('display.kiosk.drawers', ['device' => $device->code, 'token' => $token])
            ->with('success', "Siklus \"{$media->name}\" diarsipkan. Laci siap ditanami kembali.");
    }

    private function hasConfiguredKioskPin(Device $device): bool
    {
        return SchoolSetting::query()
            ->where('school_id', $device->school_id)
            ->whereNotNull('kiosk_pin_hash')
            ->exists();
    }

    private function isDrawerUnlocked(Request $request, Device $device): bool
    {
        if (! $this->hasConfiguredKioskPin($device)) {
            return false;
        }

        $unlockedUntil = (int) $request->session()->get("kiosk_unlocked_until.{$device->id}", 0);

        return $unlockedUntil > now()->timestamp;
    }

    private function ensureDrawerUnlocked(Request $request, Device $device): void
    {
        if (! $this->isDrawerUnlocked($request, $device)) {
            abort(403, 'Masukkan PIN Kiosk terlebih dahulu untuk mengubah laci atau media tanam.');
        }
    }
}
