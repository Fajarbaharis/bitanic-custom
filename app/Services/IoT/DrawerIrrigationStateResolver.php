<?php

namespace App\Services\IoT;

use App\Models\Device;
use App\Models\IrrigationLog;
use App\Models\IrrigationSchedule;
use App\Models\Media;
use App\Models\TelemetryReading;
use App\Services\Hardware\DeviceAvailabilityResolver;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class DrawerIrrigationStateResolver
{
    public function __construct(
        private readonly DeviceAvailabilityResolver $availabilityResolver
    ) {}

    /**
     * Resolve unified state for a Trainer Kit device, its 3 drawers, and today's KPI summary.
     *
     * @param  Collection<int, IrrigationSchedule>|null  $preloadedSchedules
     * @return array{
     *     device: array<string, mixed>,
     *     kpi: array<string, mixed>,
     *     slots: array<int, array<string, mixed>>,
     *     blocked_slots: array<int, array{slot: int, mode: string}>,
     *     server_now_iso: string
     * }
     */
    public function resolve(Device $device, ?Collection $preloadedSchedules = null, ?CarbonInterface $now = null): array
    {
        $now = ($now ?? now())->copy();
        $jakartaNow = $now->copy()->timezone('Asia/Jakarta');
        $todayStartUtc = $jakartaNow->copy()->startOfDay()->utc();

        $isOnline = $this->availabilityResolver->isOnline($device, $now);
        $computedStatus = $this->availabilityResolver->status($device, $now);
        $timeoutSeconds = $this->availabilityResolver->getTimeoutSeconds($device);

        $activeMediasBySlot = Media::active()
            ->with('cropType:id,name')
            ->where('school_id', $device->school_id)
            ->where('device_id', $device->id)
            ->whereIn('media_slot', [1, 2, 3])
            ->get()
            ->keyBy('media_slot');

        $hardwareTelemetryBySlot = TelemetryReading::query()
            ->where('device_id', $device->id)
            ->where('provenance', 'hardware')
            ->whereIn('media_slot', [1, 2, 3])
            ->latest('recorded_at')
            ->get()
            ->unique('media_slot')
            ->keyBy('media_slot');

        $openManualLogs = IrrigationLog::query()
            ->where('device_id', $device->id)
            ->where('trigger_source', 'manual_web')
            ->where('action', 'start')
            ->whereNull('ended_at')
            ->latest('started_at')
            ->get()
            ->unique('media_slot')
            ->keyBy('media_slot');

        $activeScheduleLogs = IrrigationLog::with('schedule:id,name')
            ->where('device_id', $device->id)
            ->where('trigger_source', 'schedule')
            ->where('action', 'start')
            ->where('started_at', '<=', $now)
            ->whereNotNull('ended_at')
            ->where('ended_at', '>', $now)
            ->latest('started_at')
            ->get()
            ->unique('media_slot')
            ->keyBy('media_slot');

        $schedules = $preloadedSchedules ?? IrrigationSchedule::with('creator:id,name')
            ->where('school_id', $device->school_id)
            ->where('device_id', $device->id)
            ->orderByDesc('is_active')
            ->orderBy('media_slot')
            ->orderBy('next_run_at')
            ->get();

        $todayStartLogs = IrrigationLog::query()
            ->where('school_id', $device->school_id)
            ->where('device_id', $device->id)
            ->where('action', 'start')
            ->where('started_at', '>=', $todayStartUtc)
            ->get(['id', 'media_slot', 'trigger_source', 'duration_seconds', 'started_at', 'planned_end_at', 'ended_at']);

        $todayWateringSeconds = 0;
        foreach ($todayStartLogs as $log) {
            if ($log->duration_seconds !== null) {
                $todayWateringSeconds += (int) $log->duration_seconds;
            } elseif ($log->trigger_source === 'manual_web' && $log->ended_at === null) {
                $effectiveEnd = ($log->planned_end_at && $log->planned_end_at->lessThan($now))
                    ? $log->planned_end_at
                    : $now;
                $todayWateringSeconds += max(0, (int) $log->started_at->diffInSeconds($effectiveEnd));
            }
        }

        $slotLabels = [1 => 'Laci Kiri', 2 => 'Laci Tengah', 3 => 'Laci Kanan'];
        $slots = [];
        $blockedSlots = [];
        $autoReadyCount = 0;
        $activeWateringCount = 0;

        foreach ([1, 2, 3] as $slotNum) {
            $switchMode = $device->getDrawerSwitchMode($slotNum);
            if ($switchMode === 'auto') {
                $autoReadyCount++;
            } else {
                $blockedSlots[] = ['slot' => $slotNum, 'mode' => $switchMode];
            }

            /** @var Media|null $media */
            $media = $activeMediasBySlot->get($slotNum);
            /** @var TelemetryReading|null $reading */
            $reading = $hardwareTelemetryBySlot->get($slotNum);

            $telemetryPayload = null;
            if ($reading) {
                $isFresh = $reading->recorded_at
                    ? $reading->recorded_at->greaterThanOrEqualTo($now->copy()->subSeconds($timeoutSeconds))
                    : false;
                $telemetryPayload = [
                    'humidity' => $reading->humidity !== null ? (float) $reading->humidity : null,
                    'temperature' => $reading->temperature !== null ? (float) $reading->temperature : null,
                    'provenance' => $reading->provenance,
                    'is_fresh' => $isFresh,
                    'recorded_at_label' => $reading->recorded_at
                        ? $reading->recorded_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M, H:i').' WIB'
                        : null,
                ];
            }

            $activeSession = null;
            if ($switchMode === 'auto') {
                /** @var IrrigationLog|null $manualLog */
                $manualLog = $openManualLogs->get($slotNum);
                $manualStillValid = $manualLog && (
                    $manualLog->planned_end_at === null || $manualLog->planned_end_at->greaterThan($now)
                );

                if ($manualStillValid) {
                    $endsAt = $manualLog->planned_end_at;
                    $remaining = $endsAt ? max(0, (int) $now->diffInSeconds($endsAt, false)) : null;
                    $plannedDuration = $endsAt ? max(1, (int) $manualLog->started_at->diffInSeconds($endsAt)) : null;

                    $activeSession = [
                        'log_id' => $manualLog->id,
                        'source' => 'manual_web',
                        'schedule_name' => null,
                        'started_at_iso' => $manualLog->started_at->toIso8601String(),
                        'ends_at_iso' => $endsAt?->toIso8601String(),
                        'duration_seconds' => $plannedDuration,
                        'remaining_seconds' => $remaining,
                        'status' => $manualLog->status,
                    ];
                } else {
                    /** @var IrrigationLog|null $schedLog */
                    $schedLog = $activeScheduleLogs->get($slotNum);
                    if ($schedLog) {
                        $remaining = max(0, (int) $now->diffInSeconds($schedLog->ended_at, false));
                        $activeSession = [
                            'log_id' => $schedLog->id,
                            'source' => 'schedule',
                            'schedule_name' => $schedLog->schedule?->name ?? 'Jadwal Otomatis',
                            'started_at_iso' => $schedLog->started_at->toIso8601String(),
                            'ends_at_iso' => $schedLog->ended_at->toIso8601String(),
                            'duration_seconds' => (int) ($schedLog->duration_seconds ?? 0),
                            'remaining_seconds' => $remaining,
                            'status' => $schedLog->status,
                        ];
                    }
                }
            }

            if ($activeSession !== null) {
                $activeWateringCount++;
            }

            $valveState = match (true) {
                $switchMode === 'off' => 'locked_off',
                $switchMode === 'manual' => 'locked_manual',
                $activeSession !== null && $activeSession['source'] === 'manual_web' => 'watering_manual',
                $activeSession !== null && $activeSession['source'] === 'schedule' => 'watering_schedule',
                default => 'standby',
            };

            /** @var IrrigationSchedule|null $nextSlotSchedule */
            $nextSlotSchedule = $schedules
                ->where('media_slot', $slotNum)
                ->where('is_active', true)
                ->filter(fn (IrrigationSchedule $s) => $s->next_run_at !== null)
                ->sortBy('next_run_at')
                ->first();

            $slots[$slotNum] = [
                'slot' => $slotNum,
                'position_label' => $slotLabels[$slotNum],
                'switch_mode' => $switchMode,
                'valve_state' => $valveState,
                'is_watering' => $activeSession !== null,
                'active_session' => $activeSession,
                'media' => $media ? [
                    'id' => $media->id,
                    'name' => $media->name,
                    'plant_name' => $media->primary_plant_name,
                    'hst' => $media->hst,
                ] : null,
                'telemetry' => $telemetryPayload,
                'next_schedule' => $nextSlotSchedule ? [
                    'id' => $nextSlotSchedule->id,
                    'name' => $nextSlotSchedule->name,
                    'duration_seconds' => $nextSlotSchedule->duration_seconds,
                    'next_run_at_iso' => $nextSlotSchedule->next_run_at->toIso8601String(),
                    'next_run_label' => $nextSlotSchedule->next_run_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y, H:i').' WIB',
                    'is_blocked_by_switch' => $switchMode !== 'auto',
                ] : null,
            ];
        }

        $activeSchedules = $schedules->where('is_active', true);
        /** @var IrrigationSchedule|null $nextGlobalSchedule */
        $nextGlobalSchedule = $activeSchedules
            ->filter(fn (IrrigationSchedule $s) => $s->next_run_at !== null)
            ->sortBy('next_run_at')
            ->first();

        return [
            'device' => [
                'id' => $device->id,
                'code' => $device->code,
                'name' => $device->name,
                'is_online' => $isOnline,
                'computed_status' => $computedStatus,
                'last_seen_label' => $device->last_seen_at
                    ? $device->last_seen_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y, H:i').' WIB'
                    : 'Belum ada transmisi',
            ],
            'kpi' => [
                'auto_ready_count' => $autoReadyCount,
                'active_watering_count' => $activeWateringCount,
                'active_schedules_count' => $activeSchedules->count(),
                'next_global_schedule' => $nextGlobalSchedule ? [
                    'name' => $nextGlobalSchedule->name,
                    'media_slot' => $nextGlobalSchedule->media_slot,
                    'next_run_label' => $nextGlobalSchedule->next_run_at->copy()->timezone('Asia/Jakarta')->format('d/m/Y, H:i').' WIB',
                ] : null,
                'today_watering_seconds' => $todayWateringSeconds,
                'today_sessions_count' => $todayStartLogs->count(),
            ],
            'flow' => $this->resolveFlowState($device, $activeWateringCount > 0, $timeoutSeconds, $now),
            'slots' => $slots,
            'blocked_slots' => $blockedSlots,
            'server_now_iso' => $now->toIso8601String(),
        ];
    }

    /**
     * Resolve device-level irrigation/fertigation flow rate with contextual watering status.
     *
     * @return array{
     *     value: float|null,
     *     unit: string,
     *     ideal_min: float,
     *     ideal_max: float,
     *     provenance: string|null,
     *     is_fresh: bool,
     *     recorded_at_label: string|null,
     *     is_watering_active: bool,
     *     status: string,
     *     label: string,
     *     hint: string
     * }
     */
    private function resolveFlowState(
        Device $device,
        bool $isWateringActive,
        int $timeoutSeconds,
        CarbonInterface $now
    ): array {
        $reading = TelemetryReading::query()
            ->where('device_id', $device->id)
            ->where('provenance', 'hardware')
            ->whereNotNull('flow_rate')
            ->latest('recorded_at')
            ->first()
            ?? TelemetryReading::query()
                ->where('device_id', $device->id)
                ->whereNotNull('flow_rate')
                ->latest('recorded_at')
                ->first();

        $value = $reading?->flow_rate !== null ? (float) $reading->flow_rate : null;
        $isFresh = $reading?->recorded_at
            ? $reading->recorded_at->greaterThanOrEqualTo($now->copy()->subSeconds($timeoutSeconds))
            : false;

        [$status, $label, $hint] = match (true) {
            $value === null => [
                'neutral',
                'Menunggu Sensor',
                'Belum ada pembacaan debit aliran dari perangkat.',
            ],
            ! $isWateringActive && $value <= 0 => [
                'neutral',
                'Standby / Katup Tertutup',
                'Tidak ada penyiraman aktif saat ini (kondisi normal).',
            ],
            ! $isWateringActive && $value > 0 => [
                'warning',
                'Aliran Terdeteksi Saat Standby',
                'Terbaca aliran saat seluruh katup sistem mati. Periksa saklar manual meja atau katup.',
            ],
            $isWateringActive && $value <= 0 => [
                'warning',
                'Aliran Nol Saat Aktif',
                'Penyiraman aktif tetapi debit 0.0 L/min. Periksa pompa, tangki air, atau sumbatan pipa.',
            ],
            $isWateringActive && $value < 1.0 => [
                'warning',
                'Aliran Lemah',
                'Debit di bawah rentang ideal (1–15 L/min). Periksa tekanan pompa atau filter.',
            ],
            $isWateringActive && $value > 15.0 => [
                'warning',
                'Aliran Deras',
                'Debit melebihi rentang ideal (1–15 L/min). Berisiko merusak nozzle tetes.',
            ],
            default => [
                'optimal',
                'Mengalir Normal',
                'Distribusi air/pupuk cair berjalan dalam rentang ideal (1–15 L/min).',
            ],
        };

        return [
            'value' => $value,
            'unit' => 'L/min',
            'ideal_min' => 1.0,
            'ideal_max' => 15.0,
            'provenance' => $reading?->provenance,
            'is_fresh' => $isFresh,
            'recorded_at_label' => $reading?->recorded_at
                ? $reading->recorded_at->copy()->timezone('Asia/Jakarta')->translatedFormat('d M, H:i:s').' WIB'
                : null,
            'is_watering_active' => $isWateringActive,
            'status' => $status,
            'label' => $label,
            'hint' => $hint,
        ];
    }
}
