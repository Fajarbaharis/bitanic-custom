<?php

namespace App\Http\Controllers\IoT;

use App\Actions\IoT\CreateIrrigationScheduleAction;
use App\Actions\IoT\ToggleManualIrrigationAction;
use App\Actions\IoT\UpdateIrrigationScheduleAction;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\IrrigationLog;
use App\Models\IrrigationSchedule;
use App\Services\IoT\DrawerIrrigationStateResolver;
use App\Services\Tenancy\SchoolContextResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class IrrigationController extends Controller
{
    public function index(
        Request $request,
        SchoolContextResolver $schoolResolver,
        DrawerIrrigationStateResolver $stateResolver
    ): View {
        $this->authorize('viewAny', IrrigationSchedule::class);

        $pageContext = $this->resolvePageContext($request, $schoolResolver);
        $schools = $pageContext['schools'];
        $selectedSchoolId = $pageContext['selectedSchoolId'];
        $isSuperuser = $pageContext['isSuperuser'];
        $devices = $pageContext['devices'];
        $activeDevice = $pageContext['activeDevice'];

        $state = null;
        $schedules = collect();
        $logs = collect();
        $initialPayload = null;
        $filters = $this->extractLogFilters($request);

        if ($activeDevice) {
            $schedules = $this->loadSchedules($activeDevice);
            $state = $stateResolver->resolve($activeDevice, $schedules);
            $logs = $this->buildFilteredLogQuery($activeDevice, $filters)
                ->paginate(12)
                ->withQueryString();
            $initialPayload = $this->buildLivePayload($activeDevice, $filters, $stateResolver);
        }

        $defaultMode = $request->hasAny(['slot', 'trigger', 'log_status', 'page']) ? 'logs' : 'manual';
        $requestedControlMode = (string) $request->query('mode', session('irrigation_mode', $defaultMode));
        $controlMode = in_array($requestedControlMode, ['manual', 'schedule', 'logs'], true)
            ? $requestedControlMode
            : 'manual';

        return view('pages.irrigation.index', compact(
            'schools',
            'selectedSchoolId',
            'isSuperuser',
            'devices',
            'activeDevice',
            'state',
            'schedules',
            'logs',
            'initialPayload',
            'filters',
            'controlMode'
        ));
    }

    public function simulator(
        Request $request,
        SchoolContextResolver $schoolResolver,
        DrawerIrrigationStateResolver $stateResolver
    ): View {
        $this->authorize('viewAny', IrrigationSchedule::class);

        $pageContext = $this->resolvePageContext($request, $schoolResolver);
        $schools = $pageContext['schools'];
        $selectedSchoolId = $pageContext['selectedSchoolId'];
        $isSuperuser = $pageContext['isSuperuser'];
        $devices = $pageContext['devices'];
        $activeDevice = $pageContext['activeDevice'];

        $filters = ['slot' => 'all', 'trigger' => 'all', 'log_status' => 'all'];
        $initialPayload = $activeDevice
            ? $this->buildLivePayload($activeDevice, $filters, $stateResolver)
            : null;

        $kioskUrl = ($activeDevice && ! empty($activeDevice->kiosk_token))
            ? route('display.kiosk', ['device' => $activeDevice->code, 'token' => $activeDevice->kiosk_token])
            : null;

        return view('pages.irrigation.simulator', compact(
            'schools',
            'selectedSchoolId',
            'isSuperuser',
            'devices',
            'activeDevice',
            'initialPayload',
            'kioskUrl'
        ));
    }

    /**
     * @return array{schools: Collection, selectedSchoolId: mixed, isSuperuser: bool, devices: Collection<int, Device>, activeDevice: Device|null}
     */
    private function resolvePageContext(Request $request, SchoolContextResolver $schoolResolver): array
    {
        $context = $schoolResolver->resolve($request, $request->user());
        $targetSchoolId = $context->targetSchoolId;

        $devices = Device::with(['school'])
            ->where('is_active', true)
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->orderBy('code')
            ->get();

        return [
            'schools' => $context->schools,
            'selectedSchoolId' => $context->selectedSchoolId,
            'isSuperuser' => $context->isSuperuser,
            'devices' => $devices,
            'activeDevice' => $this->resolveActiveDevice($request, $devices),
        ];
    }

    public function status(
        Request $request,
        SchoolContextResolver $schoolResolver,
        DrawerIrrigationStateResolver $stateResolver
    ): JsonResponse {
        $this->authorize('viewAny', IrrigationSchedule::class);

        $context = $schoolResolver->resolve($request, $request->user());
        $targetSchoolId = $context->targetSchoolId;

        $devices = Device::with(['school'])
            ->where('is_active', true)
            ->when($targetSchoolId !== null, fn ($q) => $q->where('school_id', $targetSchoolId))
            ->orderBy('code')
            ->get();

        $deviceId = $request->query('device_id');
        if ($deviceId !== null && ! $devices->contains('id', (int) $deviceId)) {
            abort(404);
        }

        $activeDevice = $this->resolveActiveDevice($request, $devices);
        if (! $activeDevice) {
            return response()->json(['device' => null, 'state' => null, 'schedules' => [], 'logs' => []]);
        }

        $filters = $this->extractLogFilters($request);

        return response()->json($this->buildLivePayload($activeDevice, $filters, $stateResolver));
    }

    public function toggleManual(
        Request $request,
        SchoolContextResolver $schoolResolver,
        ToggleManualIrrigationAction $action,
        DrawerIrrigationStateResolver $stateResolver
    ): RedirectResponse|JsonResponse {
        $this->authorize('manage', IrrigationSchedule::class);
        $user = $request->user();
        $context = $schoolResolver->resolve($request, $user);
        $schoolId = $this->resolveActionSchoolId($request, $context->targetSchoolId);

        $validated = $request->validate([
            'device_id' => [
                'required',
                'integer',
                Rule::exists('devices', 'id')->where('school_id', $schoolId)->where('is_active', true),
            ],
            'media_slots' => ['required', 'array', 'min:1'],
            'media_slots.*' => ['required', 'integer', 'in:1,2,3'],
            'action' => ['required', 'string', 'in:start,stop'],
            'duration_seconds' => ['nullable', 'integer', 'min:5', 'max:1800'],
        ], [
            'media_slots.required' => 'Pilih minimal 1 laci media (Media 1, 2, atau 3).',
        ]);

        $device = Device::where('school_id', $schoolId)->where('is_active', true)->findOrFail((int) $validated['device_id']);
        $durationSeconds = isset($validated['duration_seconds']) ? (int) $validated['duration_seconds'] : null;
        $result = $action->execute($device, $validated['media_slots'], $validated['action'], $user, $durationSeconds);

        $allowedText = ! empty($result['allowed_slots'])
            ? 'Media '.implode(', ', $result['allowed_slots'])
            : null;
        $blockedText = ! empty($result['blocked_slots'])
            ? collect($result['blocked_slots'])
                ->map(fn ($b) => "Media {$b['slot']} (mode ".strtoupper($b['mode']).' di meja)')
                ->implode(', ')
            : null;

        $flashType = 'info';
        $message = '';

        if ($allowedText && ! $blockedText) {
            $verb = $result['action'] === 'start' ? 'HIDUPKAN' : 'MATIKAN';
            $flashType = 'success';
            $message = "Perintah {$verb} untuk {$allowedText} dicatat (Mode Simulasi — menunggu ACK kit fisik).";
        } elseif ($allowedText && $blockedText) {
            $flashType = 'warning';
            $message = "{$allowedText} diproses (simulasi), namun {$blockedText} diblokir karena saklar meja tidak pada posisi AUTO.";
        } elseif ($blockedText) {
            $flashType = 'error';
            $message = "Kontrol web ditolak: {$blockedText}. Putar saklar laci di meja Trainer Kit ke posisi AUTO terlebih dahulu.";
        } elseif (! empty($result['already_running_slots'])) {
            $flashType = 'info';
            $slotsStr = implode(', ', $result['already_running_slots']);
            $message = "Media {$slotsStr} sudah dalam kondisi menyiram.";
        } elseif (! empty($result['already_stopped_slots'])) {
            $flashType = 'info';
            $slotsStr = implode(', ', $result['already_stopped_slots']);
            $message = "Media {$slotsStr} sudah dalam kondisi mati (standby).";
        }

        if ($request->expectsJson()) {
            $filters = $this->extractLogFilters($request);

            return response()->json([
                'status' => $flashType,
                'message' => $message,
                'result' => $result,
                'live' => $this->buildLivePayload($device, $filters, $stateResolver),
            ], $flashType === 'error' ? 422 : 200);
        }

        $redirectParams = $this->buildRedirectParams($device->id, $schoolId, $user->isSuperuser(), 'manual');

        return redirect()
            ->route('irrigation.index', $redirectParams)
            ->with('irrigation_mode', 'manual')
            ->with($flashType, $message);
    }

    public function storeSchedule(
        Request $request,
        SchoolContextResolver $schoolResolver,
        CreateIrrigationScheduleAction $action,
        DrawerIrrigationStateResolver $stateResolver
    ): RedirectResponse|JsonResponse {
        $this->authorize('manage', IrrigationSchedule::class);
        $user = $request->user();
        $context = $schoolResolver->resolve($request, $user);
        $schoolId = $this->resolveActionSchoolId($request, $context->targetSchoolId);

        $validated = $this->validateScheduleRequest($request, $schoolId, allowMultiSlots: true);
        $device = Device::where('school_id', $schoolId)->where('is_active', true)->findOrFail((int) $validated['device_id']);

        $slots = ! empty($validated['media_slots'])
            ? array_map('intval', $validated['media_slots'])
            : [(int) $validated['media_slot']];

        if (count($slots) === 1) {
            $validated['media_slot'] = $slots[0];
            $schedule = $action->execute($device, $validated, $user);
            $message = "Jadwal \"{$schedule->name}\" untuk Media {$schedule->media_slot} berhasil ditambahkan.";
        } else {
            $created = $action->executeForSlots($device, $slots, $validated, $user);
            $slotList = $created->pluck('media_slot')->implode(', ');
            $name = $created->first()?->name ?? $validated['name'];
            $message = "Jadwal \"{$name}\" berhasil ditambahkan untuk Media {$slotList}.";
        }

        if ($request->expectsJson()) {
            $filters = $this->extractLogFilters($request);

            return response()->json([
                'status' => 'success',
                'message' => $message,
                'live' => $this->buildLivePayload($device, $filters, $stateResolver),
            ], 201);
        }

        $redirectParams = $this->buildRedirectParams($device->id, $schoolId, $user->isSuperuser(), 'schedule');

        return redirect()
            ->route('irrigation.index', $redirectParams)
            ->with('irrigation_mode', 'schedule')
            ->with('success', $message);
    }

    public function updateSchedule(
        Request $request,
        int $schedule,
        UpdateIrrigationScheduleAction $action,
        DrawerIrrigationStateResolver $stateResolver
    ): RedirectResponse|JsonResponse {
        $scheduleModel = IrrigationSchedule::with('device')->findOrFail($schedule);
        $this->authorize('manage', $scheduleModel);

        $validated = $this->validateScheduleRequest($request, (int) $scheduleModel->school_id, allowMultiSlots: false, requireDeviceId: false);
        $updated = $action->execute($scheduleModel, $validated);
        $message = "Jadwal \"{$updated->name}\" (Media {$updated->media_slot}) berhasil diperbarui.";

        if ($request->expectsJson()) {
            $filters = $this->extractLogFilters($request);

            return response()->json([
                'status' => 'success',
                'message' => $message,
                'live' => $this->buildLivePayload($scheduleModel->device, $filters, $stateResolver),
            ]);
        }

        $redirectParams = $this->buildRedirectParams($updated->device_id, $updated->school_id, $request->user()->isSuperuser(), 'schedule');

        return redirect()
            ->route('irrigation.index', $redirectParams)
            ->with('irrigation_mode', 'schedule')
            ->with('success', $message);
    }

    public function toggleSchedule(
        Request $request,
        int $id,
        DrawerIrrigationStateResolver $stateResolver
    ): RedirectResponse|JsonResponse {
        $schedule = IrrigationSchedule::with('device')->findOrFail($id);
        $this->authorize('manage', $schedule);

        $newActive = ! $schedule->is_active;
        $schedule->is_active = $newActive;
        $schedule->next_run_at = $newActive ? $schedule->computeNextRunAt() : null;
        $schedule->save();

        $message = $newActive ? "Jadwal \"{$schedule->name}\" diaktifkan." : "Jadwal \"{$schedule->name}\" dijeda.";

        if ($request->expectsJson()) {
            $filters = $this->extractLogFilters($request);

            return response()->json([
                'status' => 'success',
                'message' => $message,
                'live' => $this->buildLivePayload($schedule->device, $filters, $stateResolver),
            ]);
        }

        $redirectParams = $this->buildRedirectParams($schedule->device_id, $schedule->school_id, $request->user()->isSuperuser(), 'schedule');

        return redirect()
            ->route('irrigation.index', $redirectParams)
            ->with('irrigation_mode', 'schedule')
            ->with('success', $message);
    }

    public function destroySchedule(
        Request $request,
        int $id,
        DrawerIrrigationStateResolver $stateResolver
    ): RedirectResponse|JsonResponse {
        $schedule = IrrigationSchedule::with('device')->findOrFail($id);
        $this->authorize('manage', $schedule);

        $device = $schedule->device;
        $deviceId = $schedule->device_id;
        $schoolId = $schedule->school_id;
        $name = $schedule->name;
        $schedule->delete();

        $message = "Jadwal \"{$name}\" berhasil dihapus.";

        if ($request->expectsJson()) {
            $filters = $this->extractLogFilters($request);

            return response()->json([
                'status' => 'success',
                'message' => $message,
                'live' => $device ? $this->buildLivePayload($device, $filters, $stateResolver) : null,
            ]);
        }

        $redirectParams = $this->buildRedirectParams($deviceId, $schoolId, $request->user()->isSuperuser(), 'schedule');

        return redirect()
            ->route('irrigation.index', $redirectParams)
            ->with('irrigation_mode', 'schedule')
            ->with('success', $message);
    }

    public function updateSwitchMode(
        Request $request,
        SchoolContextResolver $schoolResolver,
        DrawerIrrigationStateResolver $stateResolver
    ): RedirectResponse|JsonResponse {
        $this->authorize('manage', IrrigationSchedule::class);
        $user = $request->user();
        $context = $schoolResolver->resolve($request, $user);
        $schoolId = $this->resolveActionSchoolId($request, $context->targetSchoolId);

        $validated = $request->validate([
            'device_id' => [
                'required',
                'integer',
                Rule::exists('devices', 'id')->where('school_id', $schoolId)->where('is_active', true),
            ],
            'media_slot' => ['required', 'integer', 'in:1,2,3'],
            'mode' => ['required', 'string', 'in:auto,manual,off'],
        ]);

        $device = Device::where('school_id', $schoolId)->where('is_active', true)->findOrFail((int) $validated['device_id']);
        $modes = (array) ($device->drawer_switch_modes ?? []);
        $modes[(string) $validated['media_slot']] = $validated['mode'];
        $device->update(['drawer_switch_modes' => $modes]);

        $message = "Simulasi posisi saklar Media {$validated['media_slot']} diatur ke ".strtoupper($validated['mode']).'.';

        if ($request->expectsJson()) {
            $filters = $this->extractLogFilters($request);

            return response()->json([
                'status' => 'success',
                'message' => $message,
                'live' => $this->buildLivePayload($device, $filters, $stateResolver),
            ]);
        }

        $redirectParams = $this->buildRedirectParams($device->id, $schoolId, $user->isSuperuser(), 'simulation');

        return redirect()
            ->route('irrigation.index', $redirectParams)
            ->with('irrigation_mode', 'simulation')
            ->with('success', $message);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateScheduleRequest(
        Request $request,
        int $schoolId,
        bool $allowMultiSlots = true,
        bool $requireDeviceId = true
    ): array {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'schedule_type' => ['required', 'string', 'in:one_time,interval,daily_fixed'],
            'duration_seconds' => ['required', 'integer', 'min:3', 'max:3600'],
            'run_at' => ['required_if:schedule_type,one_time', 'nullable', 'date'],
            'interval_hours' => ['required_if:schedule_type,interval', 'nullable', 'integer', 'min:1', 'max:168'],
            'anchor_time' => ['nullable', 'regex:/^\d{2}:\d{2}$/'],
            'daily_times' => ['required_if:schedule_type,daily_fixed', 'nullable', 'array', 'min:1', 'max:8'],
            'daily_times.*' => ['required', 'regex:/^\d{2}:\d{2}$/'],
        ];

        if ($requireDeviceId) {
            $rules['device_id'] = [
                'required',
                'integer',
                Rule::exists('devices', 'id')->where('school_id', $schoolId)->where('is_active', true),
            ];
        }

        if ($allowMultiSlots) {
            $rules['media_slot'] = ['required_without:media_slots', 'nullable', 'integer', 'in:1,2,3'];
            $rules['media_slots'] = ['required_without:media_slot', 'nullable', 'array', 'min:1'];
            $rules['media_slots.*'] = ['integer', 'in:1,2,3'];
        } else {
            $rules['media_slot'] = ['required', 'integer', 'in:1,2,3'];
        }

        return $request->validate($rules, [
            'name.required' => 'Nama jadwal penyiraman wajib diisi.',
            'media_slot.in' => 'Pilih laci target (Media 1, Media 2, atau Media 3).',
            'media_slots.required_without' => 'Pilih minimal 1 laci target (Media 1, 2, atau 3).',
            'duration_seconds.min' => 'Durasi minimal 3 detik.',
            'run_at.required_if' => 'Tanggal & jam wajib diisi untuk jadwal Sekali Saja.',
            'interval_hours.required_if' => 'Interval jam wajib diisi untuk jadwal Berulang.',
            'daily_times.required_if' => 'Pilih minimal 1 jam tetap untuk jadwal Harian Paten.',
        ]);
    }

    /**
     * @param  Collection<int, Device>  $devices
     */
    private function resolveActiveDevice(Request $request, Collection $devices): ?Device
    {
        $requestedDeviceId = $request->query('device_id');
        /** @var Device|null $activeDevice */
        $activeDevice = $requestedDeviceId
            ? $devices->firstWhere('id', (int) $requestedDeviceId)
            : $devices->first();

        if (! $activeDevice && $devices->isNotEmpty()) {
            $activeDevice = $devices->first();
        }

        return $activeDevice;
    }

    /**
     * @return Collection<int, IrrigationSchedule>
     */
    private function loadSchedules(Device $device): Collection
    {
        return IrrigationSchedule::with('creator:id,name')
            ->where('school_id', $device->school_id)
            ->where('device_id', $device->id)
            ->orderByDesc('is_active')
            ->orderBy('media_slot')
            ->orderBy('next_run_at')
            ->get();
    }

    /**
     * @return array{slot: string, trigger: string, log_status: string}
     */
    private function extractLogFilters(Request $request): array
    {
        $slot = (string) $request->query('slot', 'all');
        $trigger = (string) $request->query('trigger', 'all');
        $logStatus = (string) $request->query('log_status', 'all');

        return [
            'slot' => in_array($slot, ['all', '1', '2', '3'], true) ? $slot : 'all',
            'trigger' => in_array($trigger, ['all', 'manual_web', 'schedule'], true) ? $trigger : 'all',
            'log_status' => in_array($logStatus, ['all', 'simulated', 'ack_confirmed', 'blocked_manual'], true) ? $logStatus : 'all',
        ];
    }

    /**
     * @param  array{slot: string, trigger: string, log_status: string}  $filters
     */
    private function buildFilteredLogQuery(Device $device, array $filters)
    {
        return IrrigationLog::with(['triggeredBy:id,name', 'schedule:id,name'])
            ->where('school_id', $device->school_id)
            ->where('device_id', $device->id)
            ->when($filters['slot'] !== 'all', fn ($q) => $q->where('media_slot', (int) $filters['slot']))
            ->when($filters['trigger'] !== 'all', fn ($q) => $q->where('trigger_source', $filters['trigger']))
            ->when($filters['log_status'] !== 'all', fn ($q) => $q->where('status', $filters['log_status']))
            ->latest('started_at');
    }

    /**
     * @param  array{slot: string, trigger: string, log_status: string}  $filters
     * @return array<string, mixed>
     */
    private function buildLivePayload(
        Device $device,
        array $filters,
        DrawerIrrigationStateResolver $stateResolver
    ): array {
        $schedules = $this->loadSchedules($device);
        $state = $stateResolver->resolve($device, $schedules);
        $logs = $this->buildFilteredLogQuery($device, $filters)->limit(12)->get();

        return [
            'state' => $state,
            'schedules' => $schedules->map(function (IrrigationSchedule $sched) use ($state): array {
                $slotMode = $state['slots'][$sched->media_slot]['switch_mode'] ?? 'auto';

                return [
                    'id' => $sched->id,
                    'media_slot' => $sched->media_slot,
                    'name' => $sched->name,
                    'schedule_type' => $sched->schedule_type,
                    'schedule_summary' => $sched->schedule_summary,
                    'duration_seconds' => $sched->duration_seconds,
                    'run_at_input' => $sched->run_at
                        ? $sched->run_at->copy()->timezone('Asia/Jakarta')->format('Y-m-d\TH:i')
                        : '',
                    'interval_hours' => $sched->interval_hours ?? 10,
                    'anchor_time' => $sched->anchor_time ?? '07:00',
                    'daily_times' => array_values((array) ($sched->daily_times ?? ['07:00', '17:00'])),
                    'is_active' => (bool) $sched->is_active,
                    'next_run_label' => $sched->next_run_at
                        ? $sched->next_run_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y, H:i').' WIB'
                        : '—',
                    'is_blocked_by_switch' => $slotMode !== 'auto',
                    'switch_mode' => $slotMode,
                ];
            })->values()->all(),
            'logs' => $logs->map(function (IrrigationLog $log): array {
                $jakartaStart = $log->started_at?->copy()->timezone('Asia/Jakarta');
                $isRunning = $log->action === 'start'
                    && $log->ended_at === null
                    && ($log->planned_end_at === null || $log->planned_end_at->isFuture());

                return [
                    'id' => $log->id,
                    'started_at_label' => $jakartaStart ? $jakartaStart->format('d/m/Y, H:i:s') : '—',
                    'time_label' => $jakartaStart ? $jakartaStart->format('H:i:s').' WIB' : '—',
                    'date_label' => $jakartaStart ? $jakartaStart->format('d/m/Y') : '',
                    'media_slot' => $log->media_slot,
                    'trigger_source' => $log->trigger_source,
                    'action' => $log->action,
                    'is_running' => $isRunning,
                    'actor_label' => $log->triggeredBy
                        ? $log->triggeredBy->name
                        : ($log->schedule ? $log->schedule->name : null),
                    'duration_seconds' => $log->duration_seconds,
                    'status' => $log->status,
                    'notes' => $log->notes ?? '—',
                ];
            })->values()->all(),
        ];
    }

    /**
     * @return array<string, int|string>
     */
    private function buildRedirectParams(int $deviceId, int $schoolId, bool $isSuperuser, string $mode): array
    {
        return array_filter([
            'device_id' => $deviceId,
            'school_id' => $isSuperuser ? $schoolId : null,
            'mode' => $mode,
        ], fn ($v) => $v !== null);
    }

    private function resolveActionSchoolId(Request $request, ?int $targetSchoolId): int
    {
        $user = $request->user();

        if ($user->isSuperuser() && $request->filled('school_id')) {
            return (int) $request->input('school_id');
        }

        return (int) ($targetSchoolId ?? $user->effectiveSchoolId());
    }
}
