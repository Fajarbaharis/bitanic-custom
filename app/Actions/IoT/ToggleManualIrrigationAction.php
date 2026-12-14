<?php

namespace App\Actions\IoT;

use App\Models\Device;
use App\Models\IrrigationLog;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class ToggleManualIrrigationAction
{
    public const DEFAULT_FAILSAFE_SECONDS = 1800;

    /**
     * Trigger manual web watering command (start or stop) on one or more drawer slots (1..3).
     * Enforces physical table switch interlock, idempotency, and safety auto-cutoff timer.
     *
     * @param  array<int, int>  $slots
     * @return array{
     *     allowed_slots: array<int, int>,
     *     blocked_slots: array<int, array{slot: int, mode: string}>,
     *     already_running_slots: array<int, int>,
     *     already_stopped_slots: array<int, int>,
     *     action: string,
     *     duration_seconds: int
     * }
     */
    public function execute(
        Device $device,
        array $slots,
        string $action,
        ?User $user = null,
        ?int $durationSeconds = null
    ): array {
        $cleanSlots = array_values(array_unique(array_filter(
            array_map('intval', $slots),
            fn (int $s) => in_array($s, [1, 2, 3], true)
        )));

        $effectiveDuration = $durationSeconds !== null
            ? max(5, min(self::DEFAULT_FAILSAFE_SECONDS, $durationSeconds))
            : self::DEFAULT_FAILSAFE_SECONDS;

        $allowed = [];
        $blocked = [];
        $alreadyRunning = [];
        $alreadyStopped = [];

        DB::transaction(function () use (
            $device,
            $cleanSlots,
            $action,
            $user,
            $durationSeconds,
            $effectiveDuration,
            &$allowed,
            &$blocked,
            &$alreadyRunning,
            &$alreadyStopped
        ): void {
            $now = now();

            foreach ($cleanSlots as $slot) {
                $switchMode = $device->getDrawerSwitchMode($slot);

                if ($switchMode !== 'auto') {
                    $blocked[] = ['slot' => $slot, 'mode' => $switchMode];

                    IrrigationLog::create([
                        'school_id' => $device->school_id,
                        'device_id' => $device->id,
                        'media_slot' => $slot,
                        'trigger_source' => 'manual_web',
                        'action' => 'blocked',
                        'duration_seconds' => null,
                        'status' => 'blocked_manual',
                        'notes' => $switchMode === 'manual'
                            ? "Ditolak: saklar Media {$slot} di meja sedang dalam mode MANUAL fisik."
                            : "Ditolak: saklar Media {$slot} di meja sedang dalam posisi OFF.",
                        'triggered_by' => $user?->id,
                        'started_at' => $now,
                        'ended_at' => $now,
                    ]);

                    continue;
                }

                $this->closeExpiredManualSession($device, $slot, $now);

                $openManual = IrrigationLog::query()
                    ->where('device_id', $device->id)
                    ->where('media_slot', $slot)
                    ->where('trigger_source', 'manual_web')
                    ->where('action', 'start')
                    ->whereNull('ended_at')
                    ->latest('started_at')
                    ->first();

                $activeSchedule = IrrigationLog::query()
                    ->where('device_id', $device->id)
                    ->where('media_slot', $slot)
                    ->where('trigger_source', 'schedule')
                    ->where('action', 'start')
                    ->where('started_at', '<=', $now)
                    ->whereNotNull('ended_at')
                    ->where('ended_at', '>', $now)
                    ->latest('started_at')
                    ->first();

                if ($action === 'start') {
                    if ($openManual || $activeSchedule) {
                        $alreadyRunning[] = $slot;

                        continue;
                    }

                    $allowed[] = $slot;
                    $timerLabel = $durationSeconds !== null
                        ? "timer {$effectiveDuration} detik"
                        : 'batas aman 30 menit';

                    IrrigationLog::create([
                        'school_id' => $device->school_id,
                        'device_id' => $device->id,
                        'media_slot' => $slot,
                        'trigger_source' => 'manual_web',
                        'action' => 'start',
                        'duration_seconds' => null,
                        'status' => 'simulated',
                        'notes' => "Perintah HIDUPKAN Media {$slot} ({$timerLabel}) dicatat — Mode Simulasi / Menunggu ACK Kit.",
                        'triggered_by' => $user?->id,
                        'started_at' => $now,
                        'planned_end_at' => $now->copy()->addSeconds($effectiveDuration),
                    ]);
                } else {
                    if (! $openManual && ! $activeSchedule) {
                        $alreadyStopped[] = $slot;

                        continue;
                    }

                    $allowed[] = $slot;
                    $duration = null;

                    if ($openManual) {
                        $duration = max(1, (int) $openManual->started_at->diffInSeconds($now));
                        $openManual->update([
                            'ended_at' => $now,
                            'duration_seconds' => $duration,
                        ]);
                    } elseif ($activeSchedule) {
                        $duration = max(1, (int) $activeSchedule->started_at->diffInSeconds($now));
                        $activeSchedule->update([
                            'ended_at' => $now,
                            'duration_seconds' => $duration,
                        ]);
                    }

                    IrrigationLog::create([
                        'school_id' => $device->school_id,
                        'device_id' => $device->id,
                        'media_slot' => $slot,
                        'trigger_source' => 'manual_web',
                        'action' => 'stop',
                        'duration_seconds' => $duration,
                        'status' => 'simulated',
                        'notes' => "Perintah MATIKAN Media {$slot} dicatat — Mode Simulasi / Menunggu ACK Kit.",
                        'triggered_by' => $user?->id,
                        'started_at' => $now,
                        'ended_at' => $now,
                    ]);
                }
            }
        });

        return [
            'allowed_slots' => $allowed,
            'blocked_slots' => $blocked,
            'already_running_slots' => $alreadyRunning,
            'already_stopped_slots' => $alreadyStopped,
            'action' => $action,
            'duration_seconds' => $effectiveDuration,
        ];
    }

    private function closeExpiredManualSession(Device $device, int $slot, CarbonInterface $now): void
    {
        $expiredLogs = IrrigationLog::query()
            ->where('device_id', $device->id)
            ->where('media_slot', $slot)
            ->where('trigger_source', 'manual_web')
            ->where('action', 'start')
            ->whereNull('ended_at')
            ->whereNotNull('planned_end_at')
            ->where('planned_end_at', '<=', $now)
            ->get();

        foreach ($expiredLogs as $expired) {
            $endTime = $expired->planned_end_at;
            $duration = max(1, (int) $expired->started_at->diffInSeconds($endTime));
            $expired->update([
                'ended_at' => $endTime,
                'duration_seconds' => $duration,
            ]);
        }
    }
}
